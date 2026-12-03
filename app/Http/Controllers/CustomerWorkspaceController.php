<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Consumable;
use App\Models\Order;
use App\Services\CustomerOrderService;
use App\Services\DeliveryAddressLookup;
use App\Services\StaffOrderService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerWorkspaceController extends Controller
{
    private const ORDER_STATUSES = ['Pending', 'Processing', 'Ready', 'Out for Delivery', 'Delivered', 'Completed', 'Cancelled'];

    private const PAYMENT_STATUSES = ['Unpaid', 'Partial', 'Paid'];

    public function __construct(private readonly StaffOrderService $orderWorkflow) {}

    public function storefront(CustomerOrderService $service)
    {
        $featuredProducts = Product::sellable()->where('stock', '>', 0)
            ->orderBy('name')
            ->orderBy('id')
            ->limit(5)
            ->get()
            ->map(fn (Product $product): array => $service->product($product));

        return view('customer.home', [
            'featuredProducts' => $featuredProducts,
            'departments' => $service->categories(),
            'guestStorefront' => auth('customer')->guest(),
        ]);
    }

    public function home(CustomerOrderService $service)
    {
        $this->orderWorkflow->expireStockReservations();

        return $this->storefront($service);
    }

    public function order(Request $request, CustomerOrderService $service)
    {
        $this->orderWorkflow->expireStockReservations();

        return $this->orderView($service, $service->snapshot($service->cart($request->user('customer'))));
    }

    public function browse(Request $request, CustomerOrderService $service)
    {
        if ($request->user('customer')) {
            return redirect()->route('customer.order', $request->only(['search', 'category', 'page', 'in_stock', 'sort']));
        }

        return $this->orderView($service, null);
    }

    private function orderView(CustomerOrderService $service, ?array $cart)
    {
        return view('customer.order', [
            'products' => collect($service->catalog(
                Product::orderBy('name')->orderBy('id')->get(),
                Consumable::with('sellingUnits')->where('is_active', true)->orderBy('name')->orderBy('id')->get()
            )),
            'customerCart' => $cart ?? ['items' => []],
            'guestStorefront' => $cart === null,
        ]);
    }

    public function cart(Request $request, CustomerOrderService $service)
    {
        $this->orderWorkflow->expireStockReservations();

        return view('customer.cart', ['customerCart' => $service->snapshot($service->cart($request->user('customer')))]);
    }

    public function updateCart(Request $request, CustomerOrderService $service)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'items' => ['present', 'array', 'list', 'max:100'],
            'items.*.item_type' => ['nullable', Rule::in(['product', 'consumable'])],
            'items.*.item_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.sale_unit' => ['nullable', 'string', 'alpha_dash', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000', 'decimal:0,3'],
            'items.*.custom_measurements' => ['nullable', 'array', 'max:10'],
            'items.*.custom_measurements.*' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
        ]);

        $this->orderWorkflow->expireStockReservations();

        return response()->json($service->updateCart($request->user('customer'), $data));
    }

    public function checkout(Request $request, CustomerOrderService $service)
    {
        $this->orderWorkflow->expireStockReservations();
        $customer = $request->user('customer');

        return view('customer.checkout', [
            'customerCart' => $service->snapshot($service->cart($customer)),
            'customer' => $customer,
            'paymentMethods' => Order::PAYMENT_METHODS,
            'minimumDate' => today()->addDay()->toDateString(),
        ]);
    }

    public function addressSuggestions(Request $request, DeliveryAddressLookup $lookup)
    {
        $data = $request->validate(['query' => ['required', 'string', 'min:3', 'max:200']]);

        try {
            return response()->json(['addresses' => $lookup->suggest($data['query'])]);
        } catch (ConnectionException|RequestException) {
            return response()->json(['message' => 'Address lookup is unavailable right now.'], 503);
        }
    }

    public function orders(Request $request)
    {
        $filters = $this->orderFilters($request);

        return view('customer.orders', [
            'orders' => $this->orderHistory($request, $filters),
            'filters' => $filters,
            'orderStatuses' => self::ORDER_STATUSES,
            'paymentStatuses' => self::PAYMENT_STATUSES,
        ]);
    }

    public function orderStatus(Request $request, string $number)
    {
        $order = $this->findOnlineOrder($request, $number)->load('items');

        return view('customer.order-status', compact('order'));
    }

    public function orderUpdates(Request $request, ?string $number = null)
    {
        if ($number === null) {
            $filters = $this->orderFilters($request);
            $history = view('customer.partials.order-history', [
                'orders' => $this->orderHistory($request, $filters),
                'filters' => $filters,
            ]);

            return response()->json(['html' => $history->render(), 'serverTime' => now()->getTimestampMs()]);
        }

        $order = $this->findOnlineOrder($request, $number);

        return response()->json([
            'html' => view('customer.partials.order-summary', compact('order'))->render(),
            'tracking' => view('customer.partials.order-tracking', compact('order'))->render(),
            'items' => $request->has('items_version') && $request->integer('items_version') !== $order->version
                ? view('customer.partials.order-items', ['order' => $order->load('items')])->render()
                : null,
            'version' => $order->version,
            'paymentDialog' => $request->boolean('include_payment_dialog') && $order->hasOnlinePaymentBalance()
                ? view('customer.partials.online-payment-dialog', compact('order'))->render()
                : null,
            'serverTime' => now()->getTimestampMs(),
        ]);
    }

    public function cancelOrder(Request $request, string $number)
    {
        $order = $this->onlineOrders($request)->withNumber($number)->firstOrFail();
        $this->orderWorkflow->cancelCustomerOrder($order);

        return redirect()->route('customer.checkout.order-status', ['number' => $order->display_number]);
    }

    public function confirmDeliveryReceipt(Request $request, string $number)
    {
        $order = $this->onlineOrders($request)->withNumber($number)->firstOrFail();
        $this->orderWorkflow->confirmCustomerDeliveryReceipt($order);

        return redirect()->route('customer.checkout.order-status', ['number' => $order->display_number]);
    }

    public function submitPaymentReference(Request $request, string $number)
    {
        $order = $this->onlineOrders($request)->withNumber($number)->firstOrFail();
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100', 'regex:/\A[A-Za-z0-9][A-Za-z0-9 .\/\-]*\z/'],
            'screenshot' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $path = $request->file('screenshot')?->store('order-payment-screenshots', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['screenshot' => 'The screenshot could not be saved. Please try again.']);
        }

        $screenshotSaved = false;
        try {
            $screenshotSaved = $this->orderWorkflow->submitCustomerPaymentReference($order, $data['reference'], $path);
        } finally {
            if ($path && ! $screenshotSaved) {
                Storage::disk('local')->delete($path);
            }
        }

        $canAttachScreenshot = $order->refresh()->canAttachPaymentReferenceScreenshot();
        $redirect = route('customer.checkout.order-status', ['number' => $order->display_number, 'reference_received' => 1]);

        return $request->expectsJson()
            ? response()->json([
                'message' => 'Payment reference submitted. Staff will verify your payment.',
                'canAttachScreenshot' => $canAttachScreenshot,
                'redirect' => $redirect,
            ])
            : redirect()->to($redirect);
    }

    private function onlineOrders(Request $request): Builder
    {
        return Order::placedOnline()->where('customer_id', $request->user('customer')->id);
    }

    private function findOnlineOrder(Request $request, string $number): Order
    {
        $order = $this->onlineOrders($request)->withNumber($number)
            ->with('payments:id,order_id,method')->firstOrFail();

        if ($order->paymentReferenceHasExpired()) {
            $this->orderWorkflow->expirePaymentReferenceIfDue($order);
            $order->refresh();
        }

        return $order;
    }

    private function orderFilters(Request $request): array
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:64'],
            'status' => ['nullable', 'string', Rule::in(self::ORDER_STATUSES)],
            'payment_status' => ['nullable', 'string', Rule::in(self::PAYMENT_STATUSES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
        ]);

        return array_filter($filters, fn ($value) => $value !== null);
    }

    private function orderHistory(Request $request, array $filters): LengthAwarePaginator
    {
        $orders = $this->onlineOrders($request);
        $this->orderWorkflow->expireDuePaymentReferences(clone $orders);

        if (isset($filters['search'])) {
            $orders->searchNumber($filters['search']);
        }

        match ($filters['status'] ?? null) {
            'Delivered' => $orders->awaitingDeliveryCompletion(),
            'Out for Delivery' => $orders->where('status', 'Out for Delivery')->whereNull('customer_received_at'),
            null => null,
            default => $orders->where('status', $filters['status']),
        };

        if (isset($filters['payment_status'])) {
            $orders->where('payment_status', $filters['payment_status']);
        }
        if (isset($filters['from'])) {
            $orders->whereDate('placed_at', '>=', $filters['from']);
        }
        if (isset($filters['to'])) {
            $orders->whereDate('placed_at', '<=', $filters['to']);
        }

        return $orders->latest('id')->paginate(10)
            ->withPath(route('customer.checkout.orders'))->appends($filters);
    }

    public function placeOrder(Request $request, CustomerOrderService $service)
    {
        $times = [];
        for ($minutes = 8 * 60; $minutes <= 17 * 60; $minutes += 15) {
            $times[] = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }
        $data = $request->validate([
            'request_key' => ['required', 'uuid'], 'version' => ['required', 'integer', 'min:1'],
            'fulfillment' => ['required', Rule::in(['pickup', 'delivery'])],
            'payment_method' => ['required', Rule::in(Order::PAYMENT_METHODS)],
            'privacy_acknowledged' => ['accepted'],
            'name' => ['required', 'string', 'max:255'], 'phone' => ['required', 'string', 'max:40'],
            'address' => ['nullable', 'required_if:fulfillment,delivery', 'string', 'min:8', 'max:2000'],
            'delivery_landmark' => ['nullable', 'string', 'max:1000'],
            'date' => ['required', 'date_format:Y-m-d', 'after:today'],
            'time' => ['exclude_if:fulfillment,delivery', 'required', Rule::in($times)],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*.item_type' => ['nullable', Rule::in(['product', 'consumable'])],
            'items.*.item_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1'],
            'items.*.sale_unit' => ['nullable', 'string', 'alpha_dash', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:1000000', 'decimal:0,3'],
            'items.*.expected_price' => ['required', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
            'items.*.custom_measurements' => ['nullable', 'array', 'max:10'],
            'items.*.custom_measurements.*' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
        ], ['privacy_acknowledged.accepted' => 'Acknowledge the privacy notice before placing your order.']);
        $order = $service->checkout($request->user('customer'), $data, $this->orderWorkflow);

        $statusParameters = ['number' => $order->display_number];
        if ($order->hasOnlinePaymentBalance()) {
            $statusParameters['payment'] = 1;
        }

        return response()->json(['number' => $order->display_number, 'total' => $order->total_amount,
            'redirect' => route('customer.checkout.order-status', $statusParameters)]);
    }
}

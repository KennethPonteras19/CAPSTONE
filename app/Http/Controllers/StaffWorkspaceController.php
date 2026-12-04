<?php

namespace App\Http\Controllers;

use App\Http\Requests\StaffCustomerRequest;
use App\Models\Customer;
use App\Models\Consumable;
use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use App\Services\StaffOrderService;
use App\Services\SystemAccountCreator;
use App\Support\ReceiptTemplates;
use App\Support\SearchTerms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffWorkspaceController extends Controller
{
    public function pos(Request $request, StaffOrderService $service)
    {
        $draft = $request->filled('order')
            ? Order::with('items')->findOrFail($request->integer('order'))
            : null;

        abort_if(
            $draft && ! $draft->isDraft(),
            409,
            'Only held orders and quotations can be resumed.'
        );

        return view('staff.pos', [
            'products' => $this->posCatalog($service),
            'customers' => Customer::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'phone', 'address']),
            'draft' => $draft,
        ]);
    }

    public function catalog(StaffOrderService $service)
    {
        return response()->json($this->posCatalog($service))
            ->header('Cache-Control', 'no-store');
    }

    private function posCatalog(StaffOrderService $service)
    {
        $service->expireStockReservations();

        $products = Product::sellable()->orderBy('name')->get([
            'id', 'name', 'category', 'brand', 'price', 'stock', 'stock_unit', 'units_per_box', 'image_path',
        ])->map(fn (Product $product) => array_merge($product->toArray(), [
            'item_type' => 'product',
            'unit' => $product->stock_unit ?: 'piece',
            'stock' => $product->availableStock(),
            'stock_boxes' => $product->boxesInStock($product->availableStock()),
        ]));

        $consumables = Consumable::where('is_active', true)->orderBy('name')->get([
            'id', 'name', 'category', 'unit', 'price', 'stock',
        ])->map(fn (Consumable $consumable) => [
            'id' => (int) $consumable->id,
            'item_type' => 'consumable',
            'name' => $consumable->name,
            'category' => $consumable->category ?: 'Consumables',
            'price' => (float) $consumable->price,
            'stock' => $consumable->availableStock(),
            'unit' => $consumable->unit ?: 'pcs',
            'image_url' => null,
        ]);

        return $products->concat($consumables)
            ->sortBy(fn (array $item) => mb_strtolower($item['name']))
            ->values();
    }

    public function checkout(Request $request, StaffOrderService $service)
    {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
            'version' => ['required_with:order_id', 'integer', 'min:1'],
            'action' => ['required', Rule::in(['checkout', 'hold', 'quote'])],
            'type' => ['required', Rule::in(['Pickup', 'Delivery'])],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'min:8', 'max:2000'],
            'delivery_landmark' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'delivery_fee' => [
                'nullable',
                'numeric',
                'min:0',
                'max:1000000',
                'decimal:0,2',
            ],
            'payment_method' => [
                'required',
                Rule::in(Order::POS_PAYMENT_METHODS),
            ],
            'amount_tendered' => [
                'nullable',
                'numeric',
                'min:0',
                'max:99999999',
                'decimal:0,2',
            ],
            'reference' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(
                    fn () => $request->input('action') === 'checkout'
                        && $request->input('payment_method') === 'Online'
                ),
            ],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.item_type' => ['nullable', Rule::in(['product', 'consumable'])],
            'items.*.item_id' => ['nullable', 'integer', 'min:1'],
            'items.*.product_id' => ['nullable', 'integer', 'min:1', 'exists:products,id'],
            'items.*.quantity' => [
                'required',
                'numeric',
                'min:0.001',
                'max:1000000',
                'decimal:0,3',
            ],
            'items.*.expected_price' => [
                'nullable',
                'numeric',
                'min:0',
                'max:99999999',
                'decimal:0,2',
            ],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'items.*.discount_percent' => [
                'nullable',
                'numeric',
                'min:0',
                'max:100',
                'decimal:0,2',
            ],
        ]);

        $order = $service->save($data, $request->user('staff'));

        if ($request->expectsJson()) {
            if ($data['action'] === 'checkout') {
                $order->load('payments');
                $availableReceipts = ReceiptTemplates::forOrder($order);
                unset($availableReceipts['payment']);
                $receiptChoices = [];
                foreach ($availableReceipts as $template => $definition) {
                    $receiptChoices[] = [
                        'url' => route('staff.receipts.show', ['order' => $order, 'template' => $template]),
                        'label' => $definition['label'],
                    ];
                }
                $defaultTemplate = ReceiptTemplates::defaultForOrder($order);
                if (! isset($availableReceipts[$defaultTemplate])) {
                    $defaultTemplate = array_key_first($availableReceipts) ?? 'invoice-preview';
                }

                return response()->json([
                    'number' => $order->display_number,
                    // Keep older POS tabs safe until they load the receipt modal script.
                    'redirect' => route('pos'),
                    'posUrl' => route('pos'),
                    'receipt' => [
                        'url' => route('staff.receipts.show', ['order' => $order, 'template' => $defaultTemplate]),
                        'label' => $availableReceipts[$defaultTemplate]['label'],
                        'choices' => $receiptChoices,
                    ],
                ]);
            }

            return response()->json([
                'redirect' => route('staff.orders.show', $order),
                'number' => $order->display_number,
            ]);
        }

        return redirect()
            ->route('staff.orders.show', $order)
            ->with('success', 'Order saved successfully.');
    }

    public function inventory(Request $request)
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'stock' => [
                'nullable',
                Rule::in(['available', 'low', 'out']),
            ],
            'sort' => [
                'nullable',
                Rule::in(['name', 'stock']),
            ],
        ]);

        $query = Product::matchingSearch($filters['search'] ?? null);

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        match ($request->stock) {
            'available' => $query->whereRaw('stock > reorder_threshold'),
            'low' => $query->where('stock', '>', 0)->whereRaw('stock <= reorder_threshold'),
            'out' => $query->where('stock', '<=', 0),
            default => null,
        };

        return view('staff.inventory', [
            'products' => $query
                ->orderBy($request->input('sort') ?: 'name')
                ->orderBy('id')
                ->paginate(15)
                ->withQueryString(),

            'categories' => Product::distinct()
                ->orderBy('category')
                ->pluck('category'),

            'metrics' => [
                'Total Products' => Product::count(),

                'Available Products' => Product::whereRaw('stock > reorder_threshold')->count(),

                'Low Stock Products' => Product::where('stock', '>', 0)
                    ->whereRaw('stock <= reorder_threshold')->count(),

                'Out of Stock Products' => Product::where(
                    'stock',
                    '<=',
                    0
                )->count(),
            ],
        ]);
    }

    public function orders(Request $request)
    {
        $this->validateFilters($request);

        $query = Order::query()->withCount('items');

        // Filter orders by the customer selected from Customers.
        if ($request->filled('customer')) {
            $request->validate([
                'customer' => [
                    'integer',
                    'min:1',
                    'exists:customers,id',
                ],
            ]);

            $query->where(
                'customer_id',
                $request->integer('customer')
            );
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($query) use ($search) {
                $query->searchNumber($search)->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhereHas('items', fn ($items) => SearchTerms::apply($items, $search, ['name']));
            });
        }

        foreach (['status', 'type', 'payment_status'] as $field) {
            if ($request->filled($field)) {
                $query->where(
                    $field,
                    $request->input($field)
                );
            }
        }

        $this->dates($query, $request);
        $query->latest('id');

        $confirmedDeliveries = $request->boolean('confirmed_deliveries');
        $onlineOrders = (clone $query)->placedOnline();
        if ($confirmedDeliveries) {
            $onlineOrders->awaitingDeliveryCompletion();
        }

        return view('staff.orders', [
            'confirmedDeliveries' => $confirmedDeliveries,

            'orders' => $confirmedDeliveries ? null : $query
                ->whereNot(fn ($orders) => $orders->placedOnline())
                ->paginate(15)
                ->withQueryString(),

            'onlineOrders' => $onlineOrders->paginate(15, ['*'], 'online_orders_page')
                ->withQueryString()
                ->fragment('online-orders'),

            'metrics' => [
                'Total Orders' => Order::count(),

                'Pending Orders' => Order::whereIn(
                    'status',
                    ['Pending', 'Processing', 'Ready']
                )->count(),

                'Completed Orders' => Order::where(
                    'status',
                    'Completed'
                )->count(),

                'Ongoing Delivery' => Order::where(
                    'status',
                    'Out for Delivery'
                )->whereNull('customer_received_at')->count(),
            ],
        ]);
    }

    public function deliveryConfirmations()
    {
        return response()->json(['count' => Order::awaitingDeliveryCompletion()->count()]);
    }

    public function show(Order $order, StaffOrderService $workflow)
    {
        if ($order->paymentReferenceHasExpired()) {
            $workflow->expirePaymentReferenceIfDue($order);
            $order->refresh();
        }

        return view('staff.order', [
            'order' => $order->load(['items', 'payments']),
        ]);
    }

    public function updateItemDiscounts(Request $request, Order $order, StaffOrderService $service)
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'discounts' => ['required', 'array', 'max:100'],
            'discounts.*' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
        ]);

        $service->updateItemDiscounts($order, (int) $data['version'], $data['discounts']);

        return back()->with('success', 'Item discounts updated.');
    }

    public function updateDeliveryDetails(Request $request, Order $order, StaffOrderService $service)
    {
        $data = $request->validate([
            'delivery_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'delivery_fee' => ['nullable', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $service->updateDeliveryDetails($order, $data);

        return back()->with('success', 'Delivery date and fee updated.');
    }

    public function status(
        Request $request,
        Order $order,
        StaffOrderService $service
    ) {
        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'Processing',
                    'Ready',
                    'Out for Delivery',
                    'Completed',
                    'Cancelled',
                ]),
            ],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $service->changeStatus(
            $order,
            $data['status'],
            $data['version']
        );

        return back()->with(
            'success',
            'Order status updated.'
        );
    }

    public function payment(
        Request $request,
        Order $order,
        StaffOrderService $service
    ) {
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'method' => [
                'required',
                Rule::in(Order::PAYMENT_METHODS),
            ],
            'amount' => [
                'required',
                'numeric',
                'min:0.01',
                'max:99999999',
                'decimal:0,2',
            ],
            'reference' => [
                'exclude_unless:method,Online',
                'nullable',
                'string',
                'max:255',
                'required_if:method,Online',
            ],
        ]);

        $service->pay(
            $order,
            $data,
            $request->user('staff')
        );

        return back()->with(
            'success',
            'Payment recorded.'
        );
    }

    private function validateFilters(Request $request): void
    {
        $request->validate([
            'search' => 'nullable|string|max:255',
            'status' => 'nullable|string|max:30',
            'type' => 'nullable|string|max:30',
            'payment_status' => 'nullable|string|max:20',
            'method' => 'nullable|string|max:30',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
        ]);
    }

    private function dates(
        $query,
        Request $request,
        string $column = 'created_at'
    ): void {
        if ($request->filled('from')) {
            $query->whereDate(
                $column,
                '>=',
                $request->input('from')
            );
        }

        if ($request->filled('to')) {
            $query->whereDate(
                $column,
                '<=',
                $request->input('to')
            );
        }
    }

    public function transactions(Request $request)
    {
        $this->validateFilters($request);

        $query = Sale::query()
            ->leftJoin(
                'orders',
                'orders.id',
                '=',
                'sales.order_id'
            )
            ->select(
                'sales.receipt_no',
                'sales.order_id',
                'orders.display_number',
                'orders.customer_name',
                'orders.payment_method'
            )
            ->selectRaw(
                'MIN(sales.created_at) as sold_at, ' .
                'SUM(sales.total_amount) as total, ' .
                'SUM(sales.paid_amount) as paid, ' .
                'SUM(sales.qty) as quantity'
            )
            ->groupBy(
                'sales.receipt_no',
                'sales.order_id',
                'orders.display_number',
                'orders.customer_name',
                'orders.payment_method'
            );

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(fn ($receipts) => $receipts
                ->whereRaw('COALESCE(orders.display_number, sales.receipt_no) LIKE ?', ["%{$search}%"])
                ->orWhere('sales.receipt_no', $search)
                ->orWhere('orders.customer_name', 'like', "%{$search}%"));
        }

        if ($request->filled('method')) {
            $query->where(
                'orders.payment_method',
                $request->method
            );
        }

        match ($request->payment_status) {
            'Paid' => $query->havingRaw(
                'SUM(sales.paid_amount) >= SUM(sales.total_amount)'
            ),

            'Partial' => $query->havingRaw(
                'SUM(sales.paid_amount) > 0 ' .
                'AND SUM(sales.paid_amount) < SUM(sales.total_amount)'
            ),

            'Unpaid' => $query->havingRaw(
                'SUM(sales.paid_amount) = 0 ' .
                'AND SUM(sales.total_amount) > 0'
            ),

            default => null,
        };

        $this->dates(
            $query,
            $request,
            'sales.created_at'
        );

        return view('staff.transactions', [
            'receipts' => $query
                ->orderByDesc('sold_at')
                ->paginate(15)
                ->withQueryString(),

            'metrics' => [
                'Transactions Today' => Sale::whereDate(
                    'created_at',
                    today()
                )
                    ->distinct()
                    ->count('receipt_no'),

                'Sales Today' => '₱' . number_format(
                    Sale::whereDate(
                        'created_at',
                        today()
                    )->sum('total_amount'),
                    2
                ),

                'Outstanding Balance' => '₱' . number_format(
                    Sale::sum(
                        DB::raw('total_amount - paid_amount')
                    ),
                    2
                ),
            ],
        ]);
    }

    public function legacyReceipt(Request $request)
    {
        $request->validate([
            'receipt' => 'required|string|max:255',
        ]);

        $sales = Sale::whereNull('order_id')
            ->where('receipt_no', $request->receipt)
            ->orderBy('id')
            ->get();

        abort_if($sales->isEmpty(), 404);

        return view('staff.receipt', compact('sales'));
    }

    public function customers(Request $request)
    {
        $request->validate([
            'search' => 'nullable|string|max:255',
            'customer' => 'nullable|integer',
            'sort' => [
                'nullable',
                Rule::in(['asc', 'desc']),
            ],
        ]);

        $query = Customer::query();

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where(
                    'name',
                    'like',
                    '%' . $request->search . '%'
                )
                    ->orWhere(
                        'phone',
                        'like',
                        '%' . $request->search . '%'
                    )
                    ->orWhere(
                        'backup_phone',
                        'like',
                        '%' . $request->search . '%'
                    )
                    ->orWhere(
                        'email',
                        'like',
                        '%' . $request->search . '%'
                    )
                    ->orWhere(
                        'address',
                        'like',
                        '%' . $request->search . '%'
                    );
            });
        }

        $customers = $query
            ->orderBy(
                'name',
                $request->input('sort') ?: 'asc'
            )
            ->paginate(15)
            ->withQueryString();

        $selected = $request->filled('customer')
            ? Customer::findOrFail(
                $request->integer('customer')
            )
            : null;

        return view('staff.customers', compact(
            'customers',
            'selected'
        ));
    }

    public function saveCustomer(
        StaffCustomerRequest $request,
        ?Customer $customer = null
    ) {
        $data = $request->validated();

        $customer ??= new Customer;

        $customer->fill($data)->save();

        return redirect()
            ->route('customers', [
                'customer' => $customer->id,
            ])
            ->with('success', 'Customer saved.');
    }

    public function createCustomerAccount(Request $request, SystemAccountCreator $accounts)
    {
        try {
            $customer = $accounts->createCustomer($request->only('full_name', 'username', 'contact_number', 'password'));
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('customers').'#customerAccountForm');
        }

        return redirect()->route('customers', ['customer' => $customer->id])
            ->with('success', 'Customer account created. Give the customer their username and password so they can sign in.');
    }
}

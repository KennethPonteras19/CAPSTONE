<?php
namespace App\Services;

use App\Models\Admin;
use App\Models\Consumable;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffOrderService
{
    public function __construct(private readonly DeliveryZoneService $deliveryZoneService) {}

    public static function cents($amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'order' => $message,
        ]);
    }

    public function save(
        array $data,
        Staff $staff
    ): Order {
        return DB::transaction(function () use (
            $data,
            $staff
        ) {
            // Prevent simultaneous duplicate saves by the same staff member.
            Staff::whereKey($staff->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($existing = Order::where(
                'request_key',
                $data['request_key']
            )->first()) {
                abort_unless($existing->staff_id === $staff->id, 403);

                return $existing;
            }

            $order = isset($data['order_id'])
                ? Order::lockForUpdate()->findOrFail($data['order_id'])
                : new Order();

            if (
                $order->exists &&
                (
                    !$order->isDraft() ||
                    $order->version !== (int) ($data['version'] ?? 0)
                )
            ) {
                $this->fail(
                    'This order has changed. Open it again before continuing.'
                );
            }

            $draft = $data['action'] !== 'checkout';

            $customer = !empty($data['customer_id'])
                ? Customer::where('is_active', true)
                    ->find($data['customer_id'])
                : null;

            if (!empty($data['customer_id']) && !$customer) {
                $this->fail('Select an active customer.');
            }

            $customerName = trim((string) ($data['customer_name'] ?? ''));
            $customerPhone = filled($data['customer_phone'] ?? null)
                ? trim($data['customer_phone'])
                : null;

            if (
                !$customer &&
                $customerName !== '' &&
                strcasecmp($customerName, 'Walk-in') !== 0
            ) {
                $customer = Customer::where('name', $customerName)
                    ->where('is_active', true)
                    ->first();

                if (!$customer) {
                    $slug = Str::slug($customerName) ?: 'customer';
                    $customer = Customer::create([
                        'name' => $customerName,
                        'phone' => $customerPhone,
                        'address' => $data['address'] ?? null,
                        'is_active' => true,
                        'username' => $slug . '-' . Str::lower(Str::random(8)),
                        'email' => 'pos+' . Str::lower(Str::random(12)) . '@customers.local',
                        'password' => Str::random(40),
                    ]);
                }
            }

            if (
                $customer &&
                (filled($customerPhone) || filled($data['address'] ?? null))
            ) {
                $customer->phone = $customerPhone ?? $customer->phone;
                $customer->address = $data['address'] ?? $customer->address;
                $customer->save();
            }

            $address = $data['address'] ?? (
                $data['type'] === 'Delivery'
                    ? null
                    : $customer?->address
            );
            $deliveryZone = filled($data['delivery_zone'] ?? null)
                ? trim($data['delivery_zone'])
                : null;

            if (
                !$draft &&
                $data['type'] === 'Delivery' &&
                (!$customer || !filled($address) || !$deliveryZone)
            ) {
                $this->fail(
                    'Delivery orders need a customer, delivery address, and delivery zone.'
                );
            }

            if (
                !$draft &&
                $data['payment_method'] === 'Charge' &&
                !$customer
            ) {
                $this->fail('Charge orders need a customer.');
            }

            // Known zones use their configured fee; custom zones use the validated staff-entered fee.
            $fee = 0;

            if ($data['type'] === 'Delivery' && $deliveryZone) {
                $zone = $this->deliveryZoneService->findZone($deliveryZone);

                if ($zone) {
                    $fee = self::cents($zone['fee']);
                } elseif (filled($data['delivery_fee'] ?? null)) {
                    $fee = self::cents($data['delivery_fee']);
                } elseif (!$draft) {
                    $this->fail(
                        'Enter a delivery fee for a custom delivery zone.'
                    );
                }
            } elseif ($data['type'] === 'Delivery' && !$draft) {
                $this->fail('Enter a delivery zone.');
            }

            if ($data['type'] === 'Delivery' && !$draft && !filled($address)) {
                $this->fail('Enter a delivery address.');
            }

            $normalizedItems = [];
            foreach ($data['items'] as $item) {
                $type = $item['item_type'] ?? 'product';
                $id = (int) ($item['item_id'] ?? $item['product_id'] ?? 0);
                if (! in_array($type, ['product', 'consumable'], true) || $id < 1) {
                    $this->fail('A selected item is invalid. Refresh the catalog and try again.');
                }
                $key = $type.':'.$id;
                if (isset($normalizedItems[$key])) {
                    $this->fail('Each item can appear only once in the order.');
                }
                $item['item_type'] = $type;
                $item['item_id'] = $id;
                $normalizedItems[$key] = $item;
            }

            $products = Product::whereIn(
                'id',
                collect($normalizedItems)->where('item_type', 'product')->pluck('item_id')->all()
            )
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $consumables = Consumable::whereIn(
                'id',
                collect($normalizedItems)->where('item_type', 'consumable')->pluck('item_id')->all()
            )
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $lines = [];
            $subtotal = 0;
            $discount = 0;

            foreach ($normalizedItems as $item) {
                $stockItem = $item['item_type'] === 'product'
                    ? $products->get($item['item_id'])
                    : $consumables->get($item['item_id']);

                if (! $stockItem) {
                    $this->fail('A selected item is no longer available.');
                }

                $quantity = round((float) $item['quantity'], 3);
                if ($item['item_type'] === 'product' && $quantity !== (float) (int) $quantity) {
                    $this->fail("{$stockItem->name} is sold in whole {$stockItem->stock_unit} units.");
                }

                if (! $draft && $quantity > (float) $stockItem->stock) {
                    $unit = $stockItem instanceof Consumable ? $stockItem->unit : $stockItem->stock_unit;
                    $this->fail("{$stockItem->name}: only {$stockItem->stock} {$unit} available. Refresh the catalog and adjust the quantity.");
                }

                $price = self::cents($stockItem->price);

                if (
                    isset($item['expected_price']) &&
                    self::cents($item['expected_price']) !== $price
                ) {
                    $this->fail("{$stockItem->name} has a new price. Refresh the catalog and review the total before saving.");
                }

                if ($price < 0) {
                    $this->fail(
                        'A product has an invalid price. ' .
                        'Ask an administrator to correct it.'
                    );
                }

                // Use integer cents to avoid rounding drift.
                $gross = (int) round($price * $quantity);
                $percent = $item['discount_percent'] ?? 0;

                $lineDiscount = (int) round(
                    $gross * (float) $percent / 100
                );

                $subtotal += $gross;
                $discount += $lineDiscount;

                $lines[] = [
                    'product_id' => $item['item_type'] === 'product' ? $stockItem->id : null,
                    'consumable_id' => $item['item_type'] === 'consumable' ? $stockItem->id : null,
                    'name' => $stockItem->name,
                    'unit' => $item['item_type'] === 'consumable' ? $stockItem->unit : $stockItem->stock_unit,
                    'quantity' => $quantity,
                    'unit_price' => $price / 100,
                    'discount_percent' => $percent,
                    'discount_amount' => $lineDiscount / 100,
                    'total_amount' => ($gross - $lineDiscount) / 100,
                ];
            }

            $total = $subtotal - $discount + $fee;

            if ($subtotal > 9999999999 || $total > 9999999999) {
                $this->fail(
                    'Order total exceeds the supported amount.'
                );
            }

            $tendered = $draft
                ? 0
                : self::cents($data['amount_tendered'] ?? 0);

            $paid = (
                $draft ||
                $data['payment_method'] === 'Charge'
            )
                ? 0
                : min($tendered, $total);

            if (
                !$draft &&
                $total > 0 &&
                $data['payment_method'] !== 'Charge' &&
                $paid <= 0
            ) {
                $this->fail(
                    'Enter the amount received, or select Charge for an unpaid order.'
                );
            }

            if (
                !$draft &&
                $data['payment_method'] !== 'Cash' &&
                $tendered > $total
            ) {
                $this->fail(
                    'Only cash payments can include change.'
                );
            }

            if (!$draft && $paid < $total && !$customer) {
                $this->fail(
                    'Select a customer for an order with an outstanding balance.'
                );
            }

            $order->fill([
                'number' => $order->number ??
                    'ORD-' . now()->format('Ymd') . '-' .
                    strtoupper((string) Str::ulid()),

                'request_key' => $data['request_key'],
                'staff_id' => $staff->id,
                'staff_name' => $staff->name,
                'customer_id' => $customer?->id,
                'customer_name' => $customer?->name ?? ($customerName ?: 'Walk-in'),
                'phone' => $customer?->phone ?? $customerPhone,
                'address' => $address,
                'delivery_zone' => $data['type'] === 'Delivery'
                    ? $deliveryZone
                    : null,
                'type' => $data['type'],

                'status' => $draft
                    ? (
                        $data['action'] === 'quote'
                            ? 'Quotation'
                            : 'Held'
                    )
                    : (
                        $data['type'] === 'Walk-in'
                            ? 'Completed'
                            : 'Pending'
                    ),

                'payment_method' => $draft
                    ? null
                    : $data['payment_method'],

                'payment_status' => $draft
                    ? 'Unpaid'
                    : (
                        $paid === $total
                            ? 'Paid'
                            : ($paid > 0 ? 'Partial' : 'Unpaid')
                    ),

                'subtotal' => $subtotal / 100,
                'discount_amount' => $discount / 100,
                'delivery_fee' => $fee / 100,
                'total_amount' => $total / 100,
                'paid_amount' => $paid / 100,

                'notes' => $data['notes'] ?? null,
                'placed_at' => $draft ? null : now(),

                'completed_at' => (
                    !$draft && $data['type'] === 'Walk-in'
                )
                    ? now()
                    : null,

                'version' => $order->exists
                    ? $order->version + 1
                    : 1,
            ])->save();

            $order->items()->delete();
            $order->items()->createMany($lines);

            if (!$draft) {
                foreach ($lines as $line) {
                    if ($line['consumable_id']) {
                        $consumable = $consumables[$line['consumable_id']];
                        $consumable->stock = (float) $consumable->stock - (float) $line['quantity'];
                        $consumable->save();
                    } else {
                        $product = $products[$line['product_id']];
                        $product->stock -= $line['quantity'];
                        $this->saveStock($product);
                    }
                }

                if ($paid > 0) {
                    $order->payments()->create([
                        'request_key' => $data['request_key'],
                        'staff_name' => $staff->name,
                        'method' => $data['payment_method'],
                        'reference' => $data['reference'] ?? null,
                        'amount' => $paid / 100,
                        'tendered' => $tendered / 100,
                    ]);
                }

                $this->syncSales($order);
            }

            Log::info(
                "Staff ({$staff->username}) saved order " .
                "{$order->number}: {$order->status}"
            );

            return $order;
        }, 3);
    }

    public function saveStock(Product $product): void
    {
        $product->status = $product->stock <= 0
            ? 'Out of Stock'
            : ($product->stock <= $product->reorder_threshold ? 'Low Stock' : 'Available');

        $product->save();
    }

    public function syncSales(Order $order): void
    {
        $remainingPaid = self::cents($order->paid_amount);

        foreach (
            $order->items()->orderBy('id')->get() as $index => $item
        ) {
            // Allocate the delivery fee once for existing reports.
            $total = self::cents($item->total_amount)
                + (
                    $index === 0
                        ? self::cents($order->delivery_fee)
                        : 0
                );

            $paid = min($remainingPaid, $total);
            $remainingPaid -= $paid;

            Sale::updateOrCreate(
                ['order_item_id' => $item->id],
                [
                    'order_id' => $order->id,
                    'receipt_no' => $order->number,
                    'staff_name' => $order->staff_name,
                    'status' => $order->status,
                    'item_name' => $item->name,
                    'qty' => $item->quantity,
                    'total_amount' => $total / 100,
                    'paid_amount' => $paid / 100,
                    'payment_status' => $paid === $total
                        ? 'Paid'
                        : ($paid > 0 ? 'Partial' : 'Unpaid'),
                ]
            );
        }
    }

    public function changeStatus(
        Order $order,
        string $status,
        int $version
    ): void {
        DB::transaction(function () use ($order, $status, $version) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->version !== $version) {
                $this->fail(
                    'This order has changed. Refresh it before updating.'
                );
            }

            $allowed = match ($order->status) {
                'Held', 'Quotation' => ['Cancelled'],
                'Pending' => ['Processing', 'Cancelled'],
                'Processing' => ['Ready', 'Cancelled'],
                'Ready' => [
                    $order->type === 'Delivery'
                        ? 'Out for Delivery'
                        : 'Completed',
                    'Cancelled',
                ],
                'Out for Delivery' => ['Completed'],
                default => [],
            };

            if (!in_array($status, $allowed, true)) {
                $this->fail(
                    'That status transition is not available.'
                );
            }

            if (
                $status === 'Cancelled' &&
                self::cents($order->paid_amount) > 0
            ) {
                $this->fail(
                    'An order with received payments cannot be cancelled. ' .
                    'Ask an administrator to arrange a refund first.'
                );
            }

            if ($status === 'Cancelled' && !$order->isDraft()) {
                $items = $order->items()
                    ->orderBy('id')
                    ->get();

                foreach ($items as $item) {
                    if ($item->consumable_id) {
                        $consumable = Consumable::lockForUpdate()->find($item->consumable_id);
                        if (! $consumable) {
                            $this->fail('A consumable was removed. Ask an administrator to reconcile its stock before cancelling.');
                        }
                        $consumable->stock = (float) $consumable->stock + (float) $item->quantity;
                        $consumable->save();
                        continue;
                    }

                    $product = Product::lockForUpdate()
                        ->find($item->product_id);

                    if (!$product) {
                        $this->fail(
                            'A product was removed. Ask an administrator ' .
                            'to reconcile its stock before cancelling.'
                        );
                    }

                    $product->stock += $item->quantity;
                    $this->saveStock($product);
                }

                // Cancelled unpaid orders are not revenue.
                $order->sales()->delete();
            }

            $order->update([
                'status' => $status,
                'version' => $order->version + 1,
                'completed_at' => $status === 'Completed' ? now() : null,
            ]);

            $order->sales()->update(['status' => $status]);

            Log::info(
                "Order {$order->number} status changed to {$status}"
            );
        }, 3);
    }

    public function pay(
        Order $order,
        array $data,
        Staff|Admin $staff
    ): void {
        DB::transaction(function () use ($order, $data, $staff) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if (
                $order->payments()
                    ->where('request_key', $data['request_key'])
                    ->exists()
            ) {
                return;
            }

            if (
                OrderPayment::where(
                    'request_key',
                    $data['request_key']
                )->exists()
            ) {
                $this->fail(
                    'This payment reference was already submitted for another order. ' .
                    'Reload and try again.'
                );
            }

            if ($order->isDraft() || $order->status === 'Cancelled') {
                $this->fail('This order cannot receive payments.');
            }

            $balance = self::cents($order->balance);
            $tendered = self::cents($data['amount']);

            if (
                $balance <= 0 ||
                $tendered <= 0 ||
                (
                    $data['method'] !== 'Cash' &&
                    $tendered > $balance
                )
            ) {
                $this->fail(
                    'Enter a valid payment for the remaining balance.'
                );
            }

            $paid = min($tendered, $balance);

            $order->payments()->create([
                'request_key' => $data['request_key'],
                'staff_name' => $staff->name,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'amount' => $paid / 100,
                'tendered' => $tendered / 100,
            ]);

            $order->update([
                'paid_amount' => (
                    self::cents($order->paid_amount) + $paid
                ) / 100,
                'payment_status' => $paid === $balance
                    ? 'Paid'
                    : 'Partial',
                'version' => $order->version + 1,
            ]);

            $this->syncSales($order);

            Log::info(
                "Payment recorded by {$staff->name} for " .
                "{$order->number}: " . ($paid / 100)
            );
        }, 3);
    }
}

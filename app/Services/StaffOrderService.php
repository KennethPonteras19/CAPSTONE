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
use App\Support\OrderNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StaffOrderService
{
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
        if ($data['action'] === 'checkout') {
            $this->expireStockReservations();
        }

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

            if (!$customer && $customerName !== '') {
                $customer = Customer::where('name', $customerName)
                    ->where('is_active', true)
                    ->first();

                if (!$customer) {
                    $customer = Customer::create([
                        'name' => $customerName,
                        'phone' => $customerPhone,
                        'address' => $data['address'] ?? null,
                        'is_active' => true,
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
            if (
                !$draft &&
                $data['type'] === 'Delivery' &&
                (!$customer || !filled($address))
            ) {
                $this->fail(
                    'Delivery orders need a customer and delivery address.'
                );
            }

            if (
                !$draft &&
                $data['payment_method'] === 'Charge' &&
                !$customer
            ) {
                $this->fail('Charge orders need a customer.');
            }

            $fee = 0;

            if ($data['type'] === 'Delivery') {
                if (!$draft && !filled($data['delivery_fee'] ?? null)) {
                    $this->fail('Enter the delivery fee.');
                }
                $fee = self::cents($data['delivery_fee'] ?? 0);
            }

            if ($data['type'] === 'Delivery' && !$draft && !filled($address)) {
                $this->fail('Enter a delivery address.');
            }

            $normalizedItems = [];
            foreach ($data['items'] as $index => $item) {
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
                $item['index'] = $index;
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

                if ($stockItem instanceof Product && $stockItem->isPricePending()) {
                    $this->fail("{$stockItem->name} is awaiting a selling price.");
                }

                $quantity = round((float) $item['quantity'], 3);
                if ($item['item_type'] === 'product' && $quantity !== (float) (int) $quantity) {
                    $this->fail("{$stockItem->name} is sold in whole {$stockItem->stock_unit} units.");
                }

                $available = $stockItem->availableStock();
                if (! $draft && $available !== null && $quantity > $available) {
                    $unit = $stockItem instanceof Consumable ? $stockItem->unit : $stockItem->stock_unit;
                    $this->fail("{$stockItem->name}: only {$available} {$unit} available. Refresh the catalog and adjust the quantity.");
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
                $lineDiscount = (int) round($gross * (float) $percent / 100);
                if (isset($item['discount_amount'])) {
                    $lineDiscount = self::cents($item['discount_amount']);
                    if ($lineDiscount > $gross) {
                        throw ValidationException::withMessages([
                            "items.{$item['index']}.discount_amount" => "The discount for {$stockItem->name} cannot exceed its line subtotal.",
                        ]);
                    }

                    $percent = $gross > 0 ? round($lineDiscount * 100 / $gross, 2) : 0;
                }

                $subtotal += $gross;
                $discount += $lineDiscount;

                $lines[] = [
                    'product_id' => $item['item_type'] === 'product' ? $stockItem->id : null,
                    'consumable_id' => $item['item_type'] === 'consumable' ? $stockItem->id : null,
                    'name' => $stockItem->name,
                    'unit' => $item['item_type'] === 'consumable' ? $stockItem->unit : $stockItem->stock_unit,
                    'quantity' => $quantity,
                    'stock_quantity' => $available === null ? 0 : $quantity,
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
                'number' => $order->number ?? OrderNumber::next(now()),

                'request_key' => $data['request_key'],
                'staff_id' => $staff->id,
                'staff_name' => $staff->name,
                'customer_id' => $customer?->id,
                'customer_name' => $customer?->name ?? ($customerName ?: 'POS Customer'),
                'phone' => $customer?->phone ?? $customerPhone,
                'address' => $address,
                'delivery_landmark' => $data['type'] === 'Delivery'
                    ? ($data['delivery_landmark'] ?? null)
                    : null,
                'delivery_zone' => null,
                'type' => $data['type'],

                'status' => $draft
                    ? (
                        $data['action'] === 'quote'
                            ? 'Quotation'
                            : 'Held'
                    )
                    : (
                        'Pending'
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
                'stock_reserved' => ! $draft,

                'completed_at' => null,

                'version' => $order->exists
                    ? $order->version + 1
                    : 1,
            ])->save();

            $order->items()->delete();
            $order->items()->createMany($lines);

            if (!$draft) {
                foreach ($lines as $line) {
                    $stockItem = $line['consumable_id']
                        ? $consumables[$line['consumable_id']]
                        : $products[$line['product_id']];
                    $this->reserveStock($stockItem, $line['stock_quantity']);
                }

                if ($paid > 0) {
                    $order->payments()->create([
                        'request_key' => $data['request_key'],
                        'staff_name' => $staff->name,
                        'method' => $data['payment_method'],
                        'reference' => $data['reference'] ?? null,
                        'amount' => $paid / 100,
                        'tendered' => $tendered / 100,
                        'order_total_at_payment' => $order->total_amount,
                    ]);
                }

                $this->syncSales($order);
            }

            Log::info(
                "Staff ({$staff->username}) saved order " .
                "{$order->display_number}: {$order->status}"
            );

            return $order;
        }, 3);
    }

    public function reserveStock(Product|Consumable $item, float $quantity): void
    {
        // Checkout tracks pending quantities without reducing what the store has on hand.
        $item->reserved_stock = round((float) $item->reserved_stock + $quantity, 3);
        $item->save();
    }

    private function saveStock(Product $product): void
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

    public function updateItemDiscounts(Order $order, int $version, array $discounts): void
    {
        DB::transaction(function () use ($order, $version, $discounts) {
            $order = Order::lockForUpdate()->findOrFail($order->id);
            if ($order->version !== $version) {
                $this->fail('This order has changed. Refresh it before updating.');
            }
            if (! $order->canEditItemDiscounts() || $order->paymentReferenceHasExpired()) {
                $this->fail('Discounts can no longer be edited for this order.');
            }

            $items = $order->items()->get()->keyBy('id');
            if (array_diff_key($discounts, $items->all())) {
                throw ValidationException::withMessages(['discounts' => 'Discounts must belong to items in this order.']);
            }

            $totalDiscount = 0;
            $changed = false;
            foreach ($items as $item) {
                $previous = self::cents($item->discount_amount);
                $discount = isset($discounts[$item->id]) ? self::cents($discounts[$item->id]) : $previous;
                $gross = self::cents($item->total_amount) + $previous;
                if ($discount > $gross) {
                    throw ValidationException::withMessages(["discounts.{$item->id}" => "The discount for {$item->name} cannot exceed its line subtotal."]);
                }
                $totalDiscount += $discount;
                if ($discount === $previous) {
                    continue;
                }

                $item->update([
                    'discount_amount' => $discount / 100,
                    'discount_percent' => $gross > 0 ? round($discount * 100 / $gross, 2) : 0,
                    'total_amount' => ($gross - $discount) / 100,
                ]);
                $changed = true;
            }
            if (! $changed) {
                return;
            }

            $total = self::cents($order->subtotal) - $totalDiscount + self::cents($order->delivery_fee);
            $paid = self::cents($order->paid_amount);
            if ($total < $paid) {
                $this->fail('The new total cannot be lower than the payments already recorded.');
            }

            $deadline = $order->payment_reference_due_at;
            if ($total !== self::cents($order->total_amount)) {
                $order->payments()->whereNull('order_total_at_payment')
                    ->update(['order_total_at_payment' => $order->total_amount]);

                if ($order->isPlacedOnline() && $order->status === 'Pending' && $order->payment_method === 'Online'
                    && ! $order->delivery_details_pending && $paid === 0 && $order->customer_payment_reference === null) {
                    $deadline = $total > 0 ? now()->addMinutes(config('customer.payment_reference_minutes')) : null;
                }
            }

            $order->update([
                'discount_amount' => $totalDiscount / 100,
                'total_amount' => $total / 100,
                'payment_status' => $paid === $total ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
                'payment_reference_due_at' => $deadline,
                'version' => $order->version + 1,
            ]);
            $this->syncSales($order);
            $this->notifyCustomer($order, 'Item discounts were updated.');
        }, 3);
    }

    public function updateDeliveryDetails(Order $order, array $data): void
    {
        DB::transaction(function () use ($order, $data) {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->version !== (int) $data['version']) {
                $this->fail('This order has changed. Refresh it before updating.');
            }
            if (! $order->canEditDeliveryDetails() || $order->paymentReferenceHasExpired()) {
                $this->fail('Delivery details can no longer be updated for this order.');
            }
            if ($order->delivery_details_pending && ! isset($data['delivery_fee'])) {
                throw ValidationException::withMessages(['delivery_fee' => 'Enter the delivery fee, or enter 0 for free delivery.']);
            }

            $previousFee = self::cents($order->delivery_fee);
            $fee = isset($data['delivery_fee']) ? self::cents($data['delivery_fee']) : $previousFee;
            if ($fee !== $previousFee && ! $order->canEditDeliveryFee()) {
                throw ValidationException::withMessages(['delivery_fee' => 'The delivery fee is locked after a payment or payment reference is recorded.']);
            }

            $total = self::cents($order->total_amount) - $previousFee + $fee;
            if ($total > 9999999999) {
                $this->fail('Order total exceeds the supported amount.');
            }
            $paid = self::cents($order->paid_amount);
            $deadline = $order->payment_reference_due_at;
            if ($order->payment_method === 'Online' && $order->status === 'Pending'
                && ($order->delivery_details_pending || $fee !== $previousFee)) {
                $deadline = $total > 0 ? now()->addMinutes(config('customer.payment_reference_minutes')) : null;
            }

            $order->update([
                'scheduled_at' => $data['delivery_date'].' 00:00:00',
                'delivery_details_pending' => false,
                'delivery_fee' => $fee / 100,
                'total_amount' => $total / 100,
                'payment_status' => $paid >= $total ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
                'payment_reference_due_at' => $deadline,
                'version' => $order->version + 1,
            ]);
            if ($order->wasChanged(['scheduled_at', 'delivery_details_pending', 'delivery_fee'])) {
                $this->notifyCustomer($order, 'Delivery details were updated.');
            }
            $this->syncSales($order);
        }, 3);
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

            if ($status !== 'Cancelled' && $order->delivery_details_pending) {
                $this->fail('Save the delivery date and fee before processing this order.');
            }

            if ($status !== 'Cancelled' && $order->isAwaitingPaymentReference()) {
                $this->fail('Wait for the customer to submit the online payment reference or record a confirmed payment first.');
            }

            if ($status === 'Completed' && $order->canConfirmDeliveryReceipt()) {
                $this->fail('Wait for the customer to confirm receipt before completing this delivery.');
            }

            if (
                $status === 'Completed' &&
                self::cents($order->balance) > 0
            ) {
                $this->fail(
                    'Record the full remaining payment before completing this order.'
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

            $this->applyOrderStatus($order, $status);
            $this->notifyCustomer($order, "Order status changed to {$status}.");
        }, 3);
    }

    private function notifyCustomer(Order $order, string $message): void
    {
        if ($order->customer_id !== null && $order->isPlacedOnline()) {
            $order->customerNotifications()->create(['message' => $message]);
        }
    }

    public function cancelCustomerOrder(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = Order::where('customer_id', $order->customer_id)->lockForUpdate()->findOrFail($order->id);
            if (! $order->canBeCancelledByCustomer()) {
                $this->fail('This order can no longer be cancelled online. Contact the store for help.');
            }

            $this->applyOrderStatus($order, 'Cancelled');
        }, 3);
    }

    public function confirmCustomerDeliveryReceipt(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $order = Order::placedOnline()->where('customer_id', $order->customer_id)
                ->lockForUpdate()->findOrFail($order->id);

            if ($order->customer_received_at !== null) {
                return;
            }

            if (! $order->canConfirmDeliveryReceipt()) {
                $this->fail('You can confirm receipt once your order is out for delivery.');
            }

            $order->update([
                'customer_received_at' => now(),
                'version' => $order->version + 1,
            ]);
        }, 3);
    }

    public function submitCustomerPaymentReference(Order $order, string $reference, ?string $screenshot = null): bool
    {
        $screenshotSaved = DB::transaction(function () use ($order, $reference, $screenshot): ?bool {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->payment_reference_expired_at || $this->expireLockedPaymentReference($order)) {
                return null;
            }
            if ($order->customer_payment_reference === $reference) {
                if ($screenshot !== null && $order->canAttachPaymentReferenceScreenshot()) {
                    $order->update([
                        'customer_payment_reference_screenshot' => $screenshot,
                        'version' => $order->version + 1,
                    ]);

                    return true;
                }

                return false;
            }
            if (! $order->isAwaitingPaymentReference()) {
                throw ValidationException::withMessages(['reference' => 'This order is no longer waiting for a payment reference.']);
            }

            $order->update([
                'customer_payment_reference' => $reference,
                'customer_payment_reference_screenshot' => $screenshot,
                'payment_reference_submitted_at' => now(),
                'version' => $order->version + 1,
            ]);

            return $screenshot !== null;
        }, 3);

        if ($screenshotSaved === null) {
            throw ValidationException::withMessages(['reference' => 'The payment reference deadline passed and this order was cancelled.']);
        }

        return $screenshotSaved;
    }

    public function expireDuePaymentReferences(?Builder $orders = null): int
    {
        $count = 0;
        foreach (($orders ?? Order::query())->dueForPaymentReferenceExpiry()->lazyById(100) as $order) {
            if ($this->expirePaymentReferenceIfDue($order)) $count++;
        }

        return $count;
    }

    public function expireStockReservations(): void
    {
        $this->expireDuePaymentReferences(Order::where('stock_reserved', true));
    }

    public function expirePaymentReferenceIfDue(Order $order): bool
    {
        if (! $order->paymentReferenceHasExpired()) {
            return false;
        }

        return DB::transaction(function () use ($order) {
            $locked = Order::lockForUpdate()->find($order->id);

            return $locked && $this->expireLockedPaymentReference($locked);
        }, 3);
    }

    private function expireLockedPaymentReference(Order $order): bool
    {
        if (! $order->paymentReferenceHasExpired()) {
            return false;
        }

        $this->applyOrderStatus($order, 'Cancelled', referenceExpired: true);

        return true;
    }

    private function applyOrderStatus(Order $order, string $status, bool $referenceExpired = false): void
    {
        $cancelling = $status === 'Cancelled';
        // An order already marked Ready under the prior workflow settles on its next fulfillment action.
        $deducting = in_array($status, ['Ready', 'Out for Delivery', 'Completed'], true);
        if ($order->stock_reserved && ($deducting || $cancelling)) {
            $this->settleReservedStock($order, $deducting, $referenceExpired);
        }

        if ($cancelling && ! $order->isDraft()) {
            // A placed order without a pending reservation has already deducted its stock.
            if (! $order->stock_reserved) {
                $this->restoreCancelledOrderStock($order, $referenceExpired);
            }
            $order->sales()->delete();
        }

        $order->update([
            'status' => $status,
            'version' => $order->version + 1,
            'completed_at' => $status === 'Completed' ? now() : null,
            'payment_reference_expired_at' => $referenceExpired ? now() : $order->payment_reference_expired_at,
            'stock_reserved' => $order->stock_reserved && ! ($deducting || $cancelling),
        ]);
        $order->sales()->update(['status' => $status]);
        $reason = $referenceExpired ? ' because the online payment reference expired' : '';
        Log::info("Order {$order->display_number} status changed to {$status}{$reason}");
    }

    private function settleReservedStock(Order $order, bool $deduct, bool $referenceExpired): void
    {
        // Lock products first, then consumables, in the same order as checkout.
        $items = $order->items()->orderByRaw('CASE WHEN consumable_id IS NULL THEN 0 ELSE 1 END')
            ->orderBy('product_id')->orderBy('consumable_id')->get();

        foreach ($items as $item) {
            $stockItem = $item->consumable_id
                ? Consumable::lockForUpdate()->find($item->consumable_id)
                : Product::lockForUpdate()->find($item->product_id);
            $quantity = (float) ($item->stock_quantity ?? $item->quantity);

            if (! $stockItem) {
                if ($referenceExpired) {
                    Log::notice("Deleted inventory item {$item->id} has no stock to release for expired order {$order->display_number}");
                    continue;
                }

                $this->fail('An inventory item was removed. Ask an administrator to reconcile the order.');
            }

            if ((float) $stockItem->reserved_stock < $quantity) {
                $this->fail("The pending stock quantity for {$stockItem->name} is inconsistent. Ask an administrator to reconcile the order.");
            }
            $available = $stockItem->availableStock();
            if ($deduct && $available !== null && $available < $quantity) {
                $this->fail("{$stockItem->name} has {$available} in stock and this order needs {$quantity}. Review stock before moving this order forward.");
            }

            $stockItem->reserved_stock = round((float) $stockItem->reserved_stock - $quantity, 3);
            if ($deduct && $available !== null) {
                $stockItem->stock = round((float) $stockItem->stock - $quantity, 3);
            }

            if ($deduct && $stockItem instanceof Product) {
                $this->saveStock($stockItem);
            } else {
                $stockItem->save();
            }
        }
    }

    private function restoreCancelledOrderStock(Order $order, bool $referenceExpired): void
    {
        foreach ($order->items()->orderBy('id')->get() as $item) {
            $stockItem = $item->consumable_id
                ? Consumable::lockForUpdate()->find($item->consumable_id)
                : Product::lockForUpdate()->find($item->product_id);

            if (! $stockItem) {
                if (! $referenceExpired) {
                    $type = $item->consumable_id ? 'consumable' : 'product';
                    $this->fail("A {$type} was removed. Ask an administrator to reconcile its stock before cancelling.");
                }

                Log::notice("Deleted inventory item {$item->id} could not be restored for expired order {$order->display_number}");
                continue;
            }

            $quantity = (float) ($item->stock_quantity ?? $item->quantity);
            if ($stockItem instanceof Consumable) {
                if ($stockItem->stock === null || $quantity == 0) {
                    continue;
                }
                $stockItem->stock = (float) $stockItem->stock + $quantity;
                $stockItem->save();
            } else {
                $stockItem->stock += $quantity;
                $this->saveStock($stockItem);
            }
        }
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

            if ($order->delivery_details_pending) {
                $this->fail('Save the delivery date and fee before recording payment.');
            }

            if ($order->paymentReferenceHasExpired()) {
                $this->fail('The online payment reference deadline has passed.');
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
                'order_total_at_payment' => $order->total_amount,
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
            $this->notifyCustomer($order, "Payment recorded. Payment status: {$order->payment_status}.");

            Log::info(
                "Payment recorded by {$staff->name} for " .
                "{$order->display_number}: " . ($paid / 100)
            );
        }, 3);
    }
}

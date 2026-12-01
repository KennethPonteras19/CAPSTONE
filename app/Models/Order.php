<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const PAYMENT_METHODS = ['Cash', 'Online'];

    public const POS_PAYMENT_METHODS = [...self::PAYMENT_METHODS, 'Charge'];

    protected $guarded = ['id'];

    public function getDisplayNumberAttribute(?string $value): string
    {
        return $value ?? $this->number;
    }

    public function scopeWithNumber(Builder $query, string $number): Builder
    {
        return $query->whereAny(['display_number', 'number'], '=', $number);
    }

    public function scopeSearchNumber(Builder $query, string $search): Builder
    {
        return $query->where(fn (Builder $orders) => $orders
            ->whereRaw('COALESCE(display_number, number) LIKE ?', ['%'.$search.'%'])
            ->orWhere('number', $search));
    }

    protected function casts(): array
    {
        return ['placed_at' => 'datetime', 'completed_at' => 'datetime', 'scheduled_at' => 'datetime',
            'payment_reference_due_at' => 'datetime', 'payment_reference_submitted_at' => 'datetime',
            'payment_reference_expired_at' => 'datetime', 'stock_reserved' => 'boolean',
            'delivery_details_pending' => 'boolean', 'customer_received_at' => 'datetime',
            'subtotal' => 'decimal:2', 'discount_amount' => 'decimal:2',
            'delivery_fee' => 'decimal:2', 'total_amount' => 'decimal:2', 'paid_amount' => 'decimal:2'];
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(OrderPayment::class);
    }

    public function customerNotifications(): HasMany
    {
        return $this->hasMany(CustomerOrderNotification::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function isDraft(): bool
    {
        return in_array($this->status, ['Held', 'Quotation'], true);
    }

    public function scopePlacedOnline(Builder $query): Builder
    {
        return $query->whereNull('staff_id')->whereNotNull('scheduled_at');
    }

    public function isPlacedOnline(): bool
    {
        return $this->staff_id === null && $this->scheduled_at !== null;
    }

    public function canConfirmDeliveryReceipt(): bool
    {
        return $this->isPlacedOnline() && $this->customer_id !== null && $this->type === 'Delivery'
            && $this->status === 'Out for Delivery' && $this->customer_received_at === null;
    }

    public function scopeAwaitingDeliveryCompletion(Builder $query): Builder
    {
        return $query->where('status', 'Out for Delivery')->whereNotNull('customer_received_at');
    }

    public function hasOnlinePaymentBalance(): bool
    {
        return $this->isPlacedOnline() && $this->payment_method === 'Online'
            && ! $this->delivery_details_pending && $this->status !== 'Cancelled' && $this->balance > 0;
    }

    public function canEditDeliveryDetails(): bool
    {
        return $this->isPlacedOnline() && $this->type === 'Delivery'
            && in_array($this->status, ['Pending', 'Processing', 'Ready'], true);
    }

    public function canEditDeliveryFee(): bool
    {
        return $this->canEditDeliveryDetails() && (float) $this->paid_amount === 0.0
            && $this->customer_payment_reference === null;
    }

    public function canEditItemDiscounts(): bool
    {
        return in_array($this->status, ['Pending', 'Processing', 'Ready', 'Out for Delivery'], true)
            && ((float) $this->paid_amount === 0.0 || $this->balance > 0)
            && ($this->customer_payment_reference === null || (float) $this->paid_amount > 0);
    }

    public function isAwaitingPaymentReference(): bool
    {
        return $this->status === 'Pending' && $this->hasOnlinePaymentBalance()
            && $this->payment_reference_due_at !== null && $this->customer_payment_reference === null
            && (float) $this->paid_amount === 0.0;
    }

    public function paymentReferenceHasExpired(): bool
    {
        return $this->isAwaitingPaymentReference() && $this->payment_reference_due_at->lte(now());
    }

    public function canAttachPaymentReferenceScreenshot(): bool
    {
        return $this->status === 'Pending' && $this->hasOnlinePaymentBalance()
            && (float) $this->paid_amount === 0.0 && $this->customer_payment_reference !== null
            && $this->customer_payment_reference_screenshot === null;
    }

    public function canBeCancelledByCustomer(): bool
    {
        return $this->isPlacedOnline() && $this->status === 'Pending' && (float) $this->paid_amount === 0.0
            && $this->customer_payment_reference === null;
    }

    public function scopeDueForPaymentReferenceExpiry(Builder $query): Builder
    {
        return $query->placedOnline()->where('status', 'Pending')->where('payment_method', 'Online')
            ->whereNull('customer_payment_reference')->where('paid_amount', 0)->where('total_amount', '>', 0)
            ->where('payment_reference_due_at', '<=', now());
    }

    public function getBalanceAttribute(): float
    {
        return max(0, round($this->total_amount - $this->paid_amount, 2));
    }
}

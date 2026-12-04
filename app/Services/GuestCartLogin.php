<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\ModuleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GuestCartLogin
{
    public function __construct(private readonly CustomerOrderService $orders) {}

    public function redirect(Customer $customer, mixed $payload): RedirectResponse
    {
        if (! is_string($payload) || strlen($payload) > 20000 || ! ModuleAccess::allows('customer', 'cart')) {
            return redirect()->route('customer.dashboard');
        }

        $draft = json_decode($payload, true);
        $validator = Validator::make(is_array($draft) ? $draft : [], [
            'id' => ['required', 'uuid'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:item_type,item_id,sale_unit,quantity,custom_measurements'],
            'items.*.custom_measurements' => ['nullable', 'array:length,width,depth'],
            'items.*.custom_measurements.*' => ['numeric', 'gt:0', 'max:1000000'],
            'items.*.item_type' => ['required', Rule::in(['product', 'consumable'])],
            'items.*.item_id' => ['required', 'integer', 'min:1'],
            'items.*.sale_unit' => ['sometimes', 'string', 'alpha_dash', 'max:50'],
            'items.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'min:0.001', 'max:1000000'],
        ]);
        if ($validator->fails()) {
            return redirect()->route('customer.cart')->with('guest_cart_notice', 'Your guest selections could not be read. Your account cart is ready to use.');
        }

        try {
            $adjusted = $this->orders->importGuestCart($customer, $draft['id'], $draft['items']);
        } catch (ValidationException) {
            return redirect()->route('customer.cart')->with('guest_cart_notice', 'Your guest selections could not be added. Please review stock and quantities.');
        }

        return redirect()->route('customer.cart')->with([
            'guest_cart_imported' => $draft['id'],
            'guest_cart_notice' => $adjusted
                ? 'Your cart is ready. Some guest quantities were reduced or removed based on availability.'
                : 'Your guest selections were added to your cart.',
        ]);
    }
}

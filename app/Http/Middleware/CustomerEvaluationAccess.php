<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CustomerEvaluationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('customer.evaluation_mode')
            || ! $request->is('customer/*')
            || $request->session()->get('customer_evaluation_logged_out')
            || Auth::guard('customer')->check()) {
            return $next($request);
        }

        $customer = null;
        $customerId = $request->session()->get('customer_evaluation_id');

        if ($customerId) {
            $customer = Customer::whereKey($customerId)
                ->where('is_active', true)
                ->first();
        }

        if (! $customer) {
            // Each browser session gets its own visitor and cart, without
            // creating a usable login account or sharing cart contents.
            $customer = Customer::create([
                'name' => 'Evaluation Visitor',
                'username' => null,
                'email' => null,
                'password' => null,
                'is_active' => true,
            ]);

            $request->session()->put('customer_evaluation_id', $customer->id);
        }

        Auth::guard('customer')->setUser($customer);

        $response = $next($request);
        return $response;
    }
}

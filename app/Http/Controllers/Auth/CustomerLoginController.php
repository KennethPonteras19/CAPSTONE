<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\GuestCartLogin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CustomerLoginController extends Controller
{
    public function showLogin()
    {
        return view('auth.login-customer');
    }

    public function login(LoginRequest $request, GuestCartLogin $guestCart)
    {
        $credentials = [
            'username' => $request->input('username'),
            'password' => $request->input('password'),
            'is_active' => true,
            'archived_at' => null,
        ];

        if (Auth::guard('customer')->attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            $customer = Auth::guard('customer')->user();
            $customerIdentity = $customer->username ?? $customer->email ?? $customer->name ?? ('id_' . $customer->id);
            Log::info("Customer logged in ({$customerIdentity})");

            return $guestCart->redirect($customer, $request->input('guest_cart'));
        }

        return back()->withErrors([
            'username' => 'Invalid credentials or account is deactivated.',
        ])->withInput($request->only('username', 'remember'));
    }
}

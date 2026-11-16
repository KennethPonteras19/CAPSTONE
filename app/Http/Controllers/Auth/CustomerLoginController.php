<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class CustomerLoginController extends Controller
{
    public function showLogin(Request $request)
    {
        if (config('customer.evaluation_mode') && $request->boolean('evaluation')) {
            $request->session()->forget(['customer_evaluation_logged_out', 'customer_evaluation_id']);

            return redirect()->route('customer.home');
        }

        return view('auth.login-customer');
    }

    public function login(LoginRequest $request)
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

            return redirect()->route('customer.dashboard');
        }

        return back()->withErrors([
            'username' => 'Invalid credentials or account is deactivated.',
        ])->withInput($request->only('username', 'remember'));
    }
}

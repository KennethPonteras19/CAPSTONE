<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Staff;
use App\Models\SuperAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class AccountWorkspaceController extends Controller
{
    private const ROLES = ['superadmin', 'admin', 'staff', 'customer'];

    public function switch(Request $request)
    {
        $validated = $request->validate(['role' => ['required', Rule::in(self::ROLES)]]);
        $current = null;

        foreach (self::ROLES as $guard) {
            if (Auth::guard($guard)->check()) {
                $current = Auth::guard($guard)->user();
                break;
            }
        }

        abort_unless($current && (bool) ($current->single_session_exempt ?? false), 403);

        $model = match ($validated['role']) {
            'superadmin' => SuperAdmin::class,
            'admin' => Admin::class,
            'staff' => Staff::class,
            'customer' => Customer::class,
        };
        $target = $model::where('username', $current->username)
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->firstOrFail();

        abort_unless((bool) ($target->single_session_exempt ?? false), 403);

        foreach (self::ROLES as $guard) {
            Auth::guard($guard)->logout();
        }
        Auth::guard($validated['role'])->login($target);
        $request->session()->regenerate();

        $landing = match ($validated['role']) {
            'superadmin' => 'dashboard.superadmin',
            'admin' => \App\Support\ModuleAccess::landingRoute('admin'),
            'staff' => \App\Support\ModuleAccess::landingRoute('staff'),
            'customer' => \App\Support\ModuleAccess::landingRoute('customer'),
        };

        return redirect()->route($landing);
    }
}

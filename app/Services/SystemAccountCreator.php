<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Staff;
use App\Models\SuperAdmin;
use App\Support\ModuleAccess;
use App\Support\RecoveryPhone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SystemAccountCreator
{
    public function create(array $input, bool $bySuperAdmin = false): Model
    {
        $role = $input['role'] ?? null;
        $modelClass = match ($role) {
            'Super Admin' => SuperAdmin::class,
            'Admin' => Admin::class,
            'Customer' => Customer::class,
            default => Staff::class,
        };
        $roleKey = match ($modelClass) {
            SuperAdmin::class => 'superadmin',
            Admin::class => 'admin',
            Customer::class => 'customer',
            default => 'staff',
        };
        $rules = [
            'role' => ['required', Rule::in($bySuperAdmin
                ? ['Super Admin', 'Admin', 'Staff', 'Customer']
                : ['Admin', 'Staff', 'Cashier', 'Inventory Staff', 'Manager'])],
            'name' => ['required', 'string', 'max:255'],
            'username' => $this->usernameRules(),
            'email' => $modelClass === Staff::class ? ['nullable', 'email', 'max:255']
                : ['required', 'email', 'max:255', Rule::unique((new $modelClass)->getTable(), 'email')],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
            'permissions' => $bySuperAdmin ? ['nullable', 'array'] : ['prohibited'],
            'status' => ['prohibited'],
            'is_active' => ['prohibited'],
        ];
        if ($bySuperAdmin) {
            $rules['permissions.*'] = ['string', 'distinct', Rule::in(array_keys(ModuleAccess::catalog($roleKey)))];
        }
        $validated = Validator::make($input, $rules)->validate();

        $permissions = $bySuperAdmin ? ($validated['permissions'] ?? []) : array_keys(ModuleAccess::catalog($roleKey));
        if (! $bySuperAdmin && $roleKey === 'admin') {
            $creator = Auth::guard('admin')->user();
            abort_unless($creator, 403);
            // Creating a new admin must not bypass the creator's own module restrictions.
            $permissions = ModuleAccess::permissions($creator, 'admin');
        }

        $attributes = [
            'name' => $validated['name'],
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'is_active' => true,
            'permissions' => $permissions,
        ];
        if ($modelClass === Staff::class) {
            $attributes['role'] = $validated['role'];
        } else {
            $attributes['email'] = $validated['email'];
        }

        // Both creation screens write directly to the same authentication record.
        return $modelClass::create($attributes);
    }

    public function createCustomer(array $input): Customer
    {
        $contact = $input['contact_number'] ?? null;
        $recoveryPhone = is_string($contact) ? RecoveryPhone::normalize($contact) : null;

        $validated = Validator::make($input, [
            'full_name' => ['required', 'string', 'min:2', 'max:255', 'not_regex:/[<>\x00-\x1f]/'],
            'username' => $this->usernameRules(),
            'contact_number' => ['bail', 'required', 'string', 'max:40', function ($attribute, $value, $fail) use ($recoveryPhone) {
                if ($recoveryPhone === null) {
                    $fail('Enter a valid mobile number, such as 0917 123 4567.');
                }
            }],
            'password' => ['bail', 'required', 'string', 'min:8', function ($attribute, $value, $fail) {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Use a password of up to 72 bytes with no null characters.');
                }
            }],
        ])->validateWithBag('customerAccount');

        $customer = new Customer([
            'name' => $validated['full_name'],
            'username' => $validated['username'],
            'phone' => $validated['contact_number'],
            'password' => $validated['password'],
            'is_active' => true,
            'permissions' => array_keys(ModuleAccess::catalog('customer')),
        ]);
        $customer->recovery_phone = $recoveryPhone;

        try {
            $customer->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'This username is already taken.'])
                ->errorBag('customerAccount');
        }

        return $customer;
    }

    private function usernameRules(): array
    {
        $rules = ['required', 'string', 'max:255'];
        // The shared login accepts a username without a role selector.
        foreach (['admins', 'staffs', 'superadmin', 'customers', 'users'] as $table) {
            $rules[] = Rule::unique($table, 'username');
        }

        return $rules;
    }
}

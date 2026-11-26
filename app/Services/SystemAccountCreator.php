<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Staff;
use App\Models\SuperAdmin;
use App\Support\ModuleAccess;
use App\Support\RecoveryPhone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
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
            'receipt_number' => ['required', 'string', 'max:255'],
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

        try {
            return DB::transaction(function () use ($validated, $recoveryPhone) {
                $purchase = Order::where('number', $validated['receipt_number'])
                    ->whereNotIn('status', ['Held', 'Quotation', 'Cancelled'])
                    ->whereNull('scheduled_at')
                    ->whereNotNull('placed_at')
                    ->where('payment_status', 'Paid')
                    ->where('paid_amount', '>', 0)
                    ->lockForUpdate()
                    ->first();

                if (! $purchase) {
                    throw ValidationException::withMessages([
                        'receipt_number' => 'Enter a paid in-store POS receipt number.',
                    ])->errorBag('customerAccount');
                }

                $customer = $purchase->customer_id
                    ? Customer::lockForUpdate()->findOrFail($purchase->customer_id)
                    : new Customer;

                if ($customer->exists) {
                    // Older named POS sales generated placeholder credentials for contact records.
                    $posSlug = preg_quote(Str::slug($customer->name) ?: 'customer', '/');
                    $posPlaceholder = $customer->permissions === null
                        && $customer->recovery_phone === null
                        && preg_match('/^'.$posSlug.'-[a-z0-9]{8}$/', $customer->username ?? '')
                        && preg_match('/^pos\+[a-z0-9]{12}@customers\.local$/', $customer->email ?? '');
                    if (! $customer->is_active || $customer->archived_at || (! $posPlaceholder && ($customer->username || $customer->password))) {
                        throw ValidationException::withMessages([
                            'receipt_number' => 'This receipt is linked to an existing online account or an inactive customer.',
                        ])->errorBag('customerAccount');
                    }

                    if (mb_strtolower(trim($customer->name)) !== mb_strtolower($validated['full_name'])) {
                        throw ValidationException::withMessages([
                            'full_name' => 'Enter the name of the customer linked to this receipt.',
                        ])->errorBag('customerAccount');
                    }

                    if ($posPlaceholder) {
                        $customer->email = null;
                    }
                } else {
                    $customer->name = $validated['full_name'];
                    $customer->is_active = true;
                }

                $customer->username = $validated['username'];
                $customer->phone = $validated['contact_number'];
                $customer->password = $validated['password'];
                $customer->permissions ??= array_keys(ModuleAccess::catalog('customer'));
                $customer->recovery_phone = $recoveryPhone;
                $customer->save();

                if ($purchase->customer_id === null) {
                    $purchase->customer()->associate($customer)->save();
                }

                return $customer;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['username' => 'This username is already taken.'])
                ->errorBag('customerAccount');
        }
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

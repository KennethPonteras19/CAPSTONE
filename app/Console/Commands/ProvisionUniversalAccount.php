<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Staff;
use App\Models\SuperAdmin;
use App\Support\ModuleAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class ProvisionUniversalAccount extends Command
{
    protected $signature = 'account:provision-universal {username}';

    protected $description = 'Create a shared account with access to every role workspace';

    public function handle(): int
    {
        $username = (string) $this->argument('username');
        Validator::make(['username' => $username], ['username' => ['required', 'string', 'max:255']])->validate();

        $models = [SuperAdmin::class, Admin::class, Staff::class, Customer::class];
        foreach ($models as $model) {
            if ($model::where('username', $username)->exists()) {
                $table = (new $model())->getTable();
                $this->components->error("Username {$username} already exists in {$table}; no account was created.");
                return self::FAILURE;
            }
        }

        $password = $this->secret('Password');
        $confirmation = $this->secret('Confirm password');
        if (! $password || $password !== $confirmation || strlen($password) < 8 || strlen($password) > 72) {
            $this->components->error('Password confirmation must match and contain 8 to 72 characters.');
            return self::FAILURE;
        }

        $base = [
            'name' => $username,
            'username' => $username,
            'password' => Hash::make($password),
            'is_active' => true,
            'single_session_exempt' => true,
        ];

        DB::transaction(function () use ($username, $base) {
            SuperAdmin::create($base + ['email' => $username.'+superadmin@universal.local']);
            Admin::create($base + [
                'email' => $username.'+admin@universal.local',
                'permissions' => array_keys(ModuleAccess::catalog('admin')),
            ]);
            Staff::create($base + [
                'role' => 'Staff',
                'permissions' => array_keys(ModuleAccess::catalog('staff')),
            ]);
            Customer::create($base + [
                'email' => $username.'+customer@universal.local',
                'permissions' => array_keys(ModuleAccess::catalog('customer')),
            ]);
        });

        $this->components->info("Created {$username} with all four workspaces enabled.");
        return self::SUCCESS;
    }
}

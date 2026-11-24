<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Staff;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccountCredentials
{
    // Called with the account row locked in the caller's transaction.
    public function replacePassword(Model $user, string $password): void
    {
        $user->password = Hash::make($password);
        $this->revokeSessions($user);

        foreach ($this->legacyUsers($user) as $mirror) {
            $mirror->password = $user->password;
            $this->revokeSessions($mirror);
        }
    }

    public function legacyUsers(Model $user): Collection
    {
        if (! $user instanceof Admin && ! $user instanceof Staff) {
            return new Collection;
        }

        return User::where('username', $user->username)
            ->where('role', $user instanceof Admin ? 'Admin' : $user->role)->get();
    }

    public function revokeSessions(Model $user): void
    {
        DB::table('account_sessions')
            ->where('account_key', hash('sha256', get_class($user).':'.$user->getAuthIdentifier()))->delete();
        $user->remember_token = Str::random(60);
        $user->save();
    }
}

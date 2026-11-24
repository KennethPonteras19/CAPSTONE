<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AccountCredentials;
use App\Services\TextBee;
use App\Support\RecoveryPhone;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PasswordRecoveryController extends Controller
{
    private const ROLES = ['admin' => 'Admin', 'staff' => 'Staff', 'customer' => 'Customer', 'superadmin' => 'Super Admin'];

    private const SESSION_KEY = 'password_recovery';

    private const CODE_LIFETIME = 300;

    public function create(Request $request): View
    {
        $role = $request->query('role');

        return view('auth.password-recovery', [
            'roles' => self::ROLES,
            'role' => is_string($role) && isset(self::ROLES[$role]) ? $role : null,
        ]);
    }

    public function send(Request $request, TextBee $textBee): RedirectResponse
    {
        abort_if(blank(config('services.textbee.api_key')), 503, 'SMS password recovery is temporarily unavailable.');

        $input = $request->validate([
            'role' => ['required', 'string', Rule::in(array_keys(self::ROLES))],
            'username' => ['required', 'string', 'max:255'],
            'recovery_phone' => ['required', 'string', 'max:40'],
        ]);
        $phone = RecoveryPhone::normalize($input['recovery_phone']);
        if ($phone === null) {
            throw ValidationException::withMessages(['recovery_phone' => 'Enter a valid mobile number.']);
        }

        $role = $input['role'];
        $selection = $this->digest(serialize([$role, $input['username'], $phone]));
        $pending = $request->session()->get(self::SESSION_KEY);
        if (($pending['selection'] ?? null) !== $selection) {
            $pending = ['role' => $role, 'selection' => $selection];
        }

        $account = $this->accounts($role)->where('username', $input['username'])
            ->where('recovery_phone', $phone)->first();

        if ($account) {
            $key = 'password-recovery:'.$role.':'.$account->getKey();
            $nonce = Cache::lock($key.':lock', 20)->get(function () use ($account, $phone, $key, $textBee) {
                $limitKey = 'password-recovery:sms:'.$this->digest($phone);
                if (RateLimiter::tooManyAttempts($limitKey, 3) || ! Cache::add($limitKey.':cooldown', true, 60)) {
                    return null;
                }
                RateLimiter::hit($limitKey, 3600);

                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $nonce = Str::random(40);
                if (! $textBee->send($phone, "Your TMTA password reset code is {$code}. It expires in 5 minutes.")) {
                    return null;
                }

                $expires = now()->addSeconds(self::CODE_LIFETIME);
                Cache::put($key, [
                    'nonce' => $nonce,
                    'code' => $this->digest($nonce.':'.$code),
                    'account' => $this->accountVersion($account),
                    'attempts' => 0,
                    'expires_at' => $expires->timestamp,
                ], $expires);

                return $nonce;
            });

            if (is_string($nonce)) {
                $pending = array_merge($pending, ['key' => $key, 'nonce' => $nonce, 'id' => $account->getKey()]);
            }
        }

        // Show the same confirmation for any validly formatted request.
        $request->session()->put(self::SESSION_KEY, $pending);

        return redirect()->route('password.recovery.edit');
    }

    public function edit(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        return $pending
            ? view('auth.password-recovery', ['verify' => true, 'role' => $pending['role']])
            : redirect()->route('password.recovery.create');
    }

    public function update(Request $request, AccountCredentials $credentials): RedirectResponse
    {
        abort_if(blank(config('services.textbee.api_key')), 503, 'SMS password recovery is temporarily unavailable.');

        $input = $request->validate([
            'otp' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);
        $pending = $request->session()->get(self::SESSION_KEY);
        if (! $pending) {
            return redirect()->route('password.recovery.create');
        }

        $reset = isset($pending['key']) && Cache::lock($pending['key'].':lock', 20)->get(function () use ($pending, $input, $credentials) {
            $key = $pending['key'];
            $challenge = Cache::get($key);
            if (! $challenge || $challenge['nonce'] !== $pending['nonce']) {
                return false;
            }

            if (! hash_equals($challenge['code'], $this->digest($pending['nonce'].':'.$input['otp']))) {
                if (++$challenge['attempts'] >= 5) {
                    Cache::forget($key);
                } else {
                    Cache::put($key, $challenge, now()->setTimestamp($challenge['expires_at']));
                }

                return false;
            }

            $changed = DB::transaction(function () use ($pending, $challenge, $credentials, $input) {
                $account = $this->accounts($pending['role'])->lockForUpdate()->find($pending['id']);
                if (! $account || ! hash_equals($challenge['account'], $this->accountVersion($account))) {
                    return false;
                }

                $credentials->replacePassword($account, $input['password']);

                return true;
            });
            Cache::forget($key);

            return $changed;
        });

        if (! $reset) {
            return redirect()->route('password.recovery.edit')->withErrors([
                'otp' => 'That code is invalid or expired. Check the code or request a new one.',
            ]);
        }

        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('login.'.$pending['role'])->with('password_reset_status', 'Password reset. Sign in with your new password.');
    }

    private function accounts(string $role): Builder
    {
        $provider = config("auth.guards.{$role}.provider");
        $model = config("auth.providers.{$provider}.model");

        return $model::where('is_active', true)->whereNull('archived_at');
    }

    private function accountVersion(Model $account): string
    {
        return $this->digest(serialize([$account->username, $account->password, $account->recovery_phone]));
    }

    private function digest(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}

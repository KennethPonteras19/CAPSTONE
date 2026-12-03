<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Staff;
use App\Models\SuperAdmin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AuthenticationTestCase;

class PasswordRecoveryTest extends AuthenticationTestCase
{
    private const SEND_URL = 'https://api.textbee.dev/api/v1/gateway/send-sms';

    private const RECOVERY_PATH = '/forgot-password';

    private const RESET_PATH = '/forgot-password/reset';

    private bool $providerAvailable = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.textbee.api_key' => 'textbee-test-key', 'services.textbee.device_id' => null]);
        Http::preventStrayRequests();
        Http::fake([
            self::SEND_URL => fn () => $this->providerAvailable
                ? Http::response(['data' => ['success' => true, 'smsBatchId' => 'test-batch']])
                : Http::response(['error' => 'Daily limit reached'], 429),
        ]);
    }

    private function account(string $model = Customer::class): Model
    {
        $account = $model::create([
            'name' => 'Recovery Account',
            'username' => 'recovery.user',
            'email' => 'recovery@example.test',
            'role' => 'Staff',
            'password' => 'original-password',
            'is_active' => true,
        ]);
        $account->recovery_phone = '+639171234567';
        $account->save();

        return $account;
    }

    private function requestCode(array $override = []): void
    {
        $this->from(self::RECOVERY_PATH)->postLogin(self::RECOVERY_PATH, array_replace([
            'username' => 'recovery.user', 'recovery_phone' => '(0917) 123-4567',
        ], $override))->assertRedirect(self::RESET_PATH)->assertSessionHasNoErrors();
    }

    private function sentCode(): string
    {
        $record = Http::recorded()->last();
        preg_match('/\b[0-9]{6}\b/', $record[0]['message'], $matches);

        return $matches[0];
    }

    private function submitCode(string $code, string $password = 'replacement-password')
    {
        return $this->from(self::RESET_PATH)->post(self::RESET_PATH, [
            'otp' => $code, 'password' => $password, 'password_confirmation' => $password,
        ]);
    }

    public static function employeeRoles(): array
    {
        return [['admin', Admin::class], ['staff', Staff::class], ['superadmin', SuperAdmin::class]];
    }

    public function test_sms_code_resets_the_customer_password_once_without_selecting_a_role(): void
    {
        config(['services.textbee.device_id' => 'registered-device']);
        $account = $this->account();
        $this->get('/login/customer')->assertOk()->assertSee('/forgot-password');
        $this->get(self::RECOVERY_PATH)->assertOk()->assertSee('Send SMS code')->assertDontSee('Account type');
        $this->requestCode();
        $this->get(self::RESET_PATH)->assertOk()->assertSee('SMS verification code');
        Http::assertSent(fn (Request $request) => $request->url() === self::SEND_URL
            && $request->hasHeader('x-api-key', 'textbee-test-key')
            && $request['recipients'] === ['+639171234567']
            && $request['deviceId'] === 'registered-device');
        $code = $this->sentCode();

        $this->submitCode($code)->assertRedirect('/login/customer')->assertSessionHas('password_reset_status');
        $this->assertTrue(Hash::check('replacement-password', $account->fresh()->password));
        $this->assertNotEmpty($account->fresh()->remember_token);
        $this->assertGuest('customer');
        $this->submitCode($code, 'second-password')->assertRedirect(self::RECOVERY_PATH);
        $this->assertTrue(Hash::check('replacement-password', $account->fresh()->password));
        $this->postLogin('/login/customer/process', ['username' => $account->username, 'password' => 'replacement-password'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($account, 'customer');
    }

    #[DataProvider('employeeRoles')]
    public function test_employee_accounts_cannot_use_customer_sms_recovery(string $role, string $model): void
    {
        $account = $this->account($model);
        $this->get('/login/'.$role)->assertOk()->assertDontSee('/forgot-password');
        $this->get(self::RECOVERY_PATH.'?role='.$role)->assertOk()->assertDontSee('Account type');
        $this->requestCode(['role' => $role]);
        Http::assertNothingSent();
        $this->withSession(['password_recovery' => ['role' => $role, 'id' => $account->id]]);
        $this->get(self::RESET_PATH)->assertRedirect(self::RECOVERY_PATH);
        $this->submitCode('123456')->assertRedirect(self::RECOVERY_PATH);
        $this->assertTrue(Hash::check('original-password', $account->fresh()->password));
    }

    public function test_requests_require_captcha_and_a_matching_enrolled_active_account(): void
    {
        $account = $this->account();
        $this->from(self::RECOVERY_PATH)->post(self::RECOVERY_PATH, [
            'role' => 'customer', 'username' => $account->username, 'recovery_phone' => $account->recovery_phone,
        ])->assertSessionHasErrors('captcha');
        $this->from(self::RECOVERY_PATH)->postLogin(self::RECOVERY_PATH, [
            'role' => 'customer', 'username' => $account->username,
        ])->assertSessionHasErrors('recovery_phone');
        $this->requestCode(['recovery_phone' => '09201234567']);
        $this->get(self::RESET_PATH)->assertOk()->assertSee('If the account details match');
        $account->update(['is_active' => false]);
        $this->requestCode();
        $account->forceFill(['is_active' => true, 'archived_at' => now()])->save();
        $this->requestCode();
        $account->forceFill(['archived_at' => null, 'recovery_phone' => null, 'phone' => '+639171234567'])->save();
        $this->requestCode();
        Http::assertNothingSent();
    }

    public function test_sms_form_remains_visible_when_the_gateway_has_no_key(): void
    {
        config(['services.textbee.api_key' => null]);

        $this->get('/login')->assertOk()->assertSee('/forgot-password')->assertDontSee('Contact your administrator to reset your password.');
        $this->get(self::RECOVERY_PATH)->assertOk()
            ->assertSee('name="recovery_phone" type="tel"', false)
            ->assertSee('SMS delivery is temporarily unavailable')
            ->assertSee('class="login-btn" disabled>Send SMS code', false);
        $this->postLogin(self::RECOVERY_PATH, [
            'role' => 'customer', 'username' => 'recovery.user', 'recovery_phone' => '09171234567',
        ])->assertServiceUnavailable();
        Http::assertNothingSent();
    }

    public function test_migration_resumes_after_a_partial_run_and_preserves_saved_numbers(): void
    {
        $account = $this->account(Admin::class);
        Schema::table('staffs', fn (Blueprint $table) => $table->dropColumn('recovery_phone'));

        $migration = require database_path('migrations/2026_11_24_000001_add_recovery_phone_to_login_accounts.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('staffs', 'recovery_phone'));
        $this->assertSame('+639171234567', $account->fresh()->recovery_phone);
    }

    public function test_code_is_bound_to_the_requesting_session_and_expires_after_five_minutes(): void
    {
        $account = $this->account();
        $this->requestCode();
        $code = $this->sentCode();
        $session = $this->app['session.store'];
        $pending = $session->pull('password_recovery');
        $this->submitCode($code)->assertRedirect(self::RECOVERY_PATH);
        $this->withSession(['password_recovery' => $pending]);
        $this->travel(5)->minutes();
        $this->submitCode($code)->assertSessionHasErrors('otp');
        $this->assertTrue(Hash::check('original-password', $account->fresh()->password));
    }

    public function test_resends_are_throttled_and_five_wrong_guesses_invalidate_the_code(): void
    {
        $account = $this->account();
        $this->requestCode();
        $code = $this->sentCode();
        $this->requestCode();
        Http::assertSentCount(1);
        $this->assertArrayNotHasKey('deviceId', Http::recorded()->last()[0]->data());
        $wrongCode = $code === '000000' ? '000001' : '000000';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->submitCode($wrongCode)->assertSessionHasErrors('otp')->assertSessionMissing('_old_input.otp');
        }
        $this->submitCode($code)->assertSessionHasErrors('otp');
        $this->assertTrue(Hash::check('original-password', $account->fresh()->password));
    }

    public function test_provider_limit_preserves_the_generic_confirmation_without_issuing_a_code(): void
    {
        $this->providerAvailable = false;
        $account = $this->account();
        $this->requestCode();
        $this->get(self::RESET_PATH)->assertOk()->assertSee('If the account details match');
        $this->submitCode($this->sentCode())->assertSessionHasErrors('otp');
        Http::assertSentCount(1);
        $this->assertTrue(Hash::check('original-password', $account->fresh()->password));
    }

    public function test_superadmin_can_set_or_clear_recovery_numbers_and_other_roles_cannot(): void
    {
        $account = $this->account();
        $path = '/superadmin/system-users/recovery-phone';
        $payload = ['role_key' => 'customer', 'id' => $account->id, 'recovery_phone' => '0918-123-4567'];
        $this->put($path, $payload)->assertRedirect('/login');
        $this->actingAs($account, 'customer')->put($path, $payload)->assertRedirect('/login');
        $this->assertSame('+639171234567', $account->fresh()->recovery_phone);

        $this->actingAs($this->account(SuperAdmin::class), 'superadmin');
        $this->get('/superadmin/system-users')->assertOk()->assertSee('Save Recovery Number');
        $this->put($path, $payload)->assertSessionHasNoErrors();
        $this->assertSame('+639181234567', $account->fresh()->recovery_phone);
        $this->put($path, array_replace($payload, ['recovery_phone' => 'invalid']))->assertSessionHasErrors('recovery_phone');
        $this->put($path, array_replace($payload, ['recovery_phone' => '']))->assertSessionHasNoErrors();
        $this->assertNull($account->fresh()->recovery_phone);
    }
}

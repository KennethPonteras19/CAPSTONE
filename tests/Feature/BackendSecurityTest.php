<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AuthenticationTestCase;

class BackendSecurityTest extends AuthenticationTestCase
{
    private function admin(): Admin
    {
        return Admin::create(['name' => 'Protected Admin', 'username' => 'protected.admin',
            'email' => 'protected@example.test', 'password' => 'password123', 'is_active' => true]);
    }

    private function legacyUser(): User
    {
        return User::create(['name' => 'Legacy User', 'username' => 'legacy.admin',
            'email' => 'legacy@example.test', 'password' => 'legacy-password', 'role' => 'Admin', 'status' => 'Active']);
    }

    public function test_legacy_credentials_cannot_impersonate_an_admin_with_the_same_id(): void
    {
        $admin = $this->admin();
        $legacy = $this->legacyUser();
        $this->assertSame($admin->id, $legacy->id);

        $this->postLogin('/login/admin/process', ['username' => $legacy->username, 'password' => 'legacy-password'])
            ->assertSessionHasErrors('username');
        Auth::forgetGuards();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest('admin');
        $this->assertDatabaseCount('account_sessions', 0);
    }

    public function test_admin_guard_refuses_a_model_from_another_provider(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Auth::guard('admin')->login($this->legacyUser());
    }

    public function test_preexisting_cross_table_session_is_rejected_without_claiming_the_admin_account(): void
    {
        $admin = $this->admin();
        $legacy = $this->legacyUser();
        $ownership = ['account_key' => hash('sha256', User::class.':'.$legacy->id), 'token' => str_repeat('a', 64)];
        DB::table('account_sessions')->insert($ownership + ['last_activity' => now()->timestamp]);
        $this->withSession([Auth::guard('admin')->getName() => $legacy->id, 'account_session_admin' => $ownership]);
        Auth::forgetGuards();

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest('admin');
        $this->assertDatabaseMissing('account_sessions', ['account_key' => hash('sha256', Admin::class.':'.$admin->id)]);
    }

    public static function loginCases(): array
    {
        return RoleLoginTest::loginCases();
    }

    #[DataProvider('loginCases')]
    public function test_archived_accounts_cannot_start_sessions_even_if_marked_active(string $guard, string $endpoint): void
    {
        $model = config('auth.providers.'.config('auth.guards.'.$guard.'.provider').'.model');
        $data = ['name' => 'Archived', 'username' => 'archived', 'password' => 'password123', 'is_active' => true];
        $data[$guard === 'staff' ? 'role' : 'email'] = $guard === 'staff' ? 'Staff' : 'archived@example.test';
        $account = $model::create($data);
        $account->forceFill(['archived_at' => now()])->save();

        $this->postLogin($endpoint, ['username' => 'archived', 'password' => 'password123', 'remember' => '1'])
            ->assertSessionHasErrors('username')->assertCookieMissing(Auth::guard($guard)->getRecallerName());
        $this->assertGuest($guard);
        $this->assertDatabaseCount('account_sessions', 0);
    }

    public static function endpoints(): array
    {
        return array_map(fn ($endpoint) => [$endpoint], [
            '/login/perform', '/login/admin/process', '/login/staff/process',
            '/login/customer/process', '/login/superadmin/process',
        ]);
    }

    #[DataProvider('endpoints')]
    public function test_malformed_and_oversized_credentials_are_validation_errors(string $endpoint): void
    {
        foreach ([['username' => ['admin']], ['password' => ['secret']],
            ['username' => str_repeat('u', 256)], ['password' => str_repeat('p', 1025)]] as $invalid) {
            $this->postLogin($endpoint, array_replace(['username' => 'admin', 'password' => 'secret'], $invalid),
                ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(array_keys($invalid));
        }
        $this->assertDatabaseCount('account_sessions', 0);
    }

    public function test_targeted_login_throttle_is_shared_across_forms_and_expires(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postLogin('/login/admin/process', ['username' => 'target', 'password' => 'wrong'])
                ->assertSessionHasErrors('username');
        }
        $this->postLogin('/login/perform', ['username' => ' TARGET ', 'password' => 'wrong'])
            ->assertStatus(429)->assertHeader('Retry-After');
        $this->postLogin('/login/staff/process', ['username' => 'another', 'password' => 'wrong'])
            ->assertSessionHasErrors('username');
        $this->travel(61)->seconds();
        $this->postLogin('/login/perform', ['username' => 'target', 'password' => 'wrong'])
            ->assertSessionHasErrors('username');
    }

    public function test_login_and_private_responses_have_security_and_no_store_headers(): void
    {
        $responses = [$this->get('/login'), $this->getJson('/dashboard')];
        $this->actingAs($this->admin(), 'admin');
        $responses[] = $this->get('/dashboard');
        $responses[] = $this->postJson('/products/store', []);
        foreach ($responses as $response) {
            $response->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')
                ->assertHeader('Cross-Origin-Embedder-Policy', 'require-corp')
                ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
                ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
            $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->get('http://localhost/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_login_uses_a_fresh_script_nonce_that_matches_the_content_security_policy(): void
    {
        config(['services.recaptcha.enabled' => true]);

        $first = $this->get('/login')->assertOk();
        $second = $this->get('/login')->assertOk();

        $policy = $first->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'nonce-[^']+' 'strict-dynamic';/", $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $match);
        $first->assertSee('nonce="'.$match[1].'"', false);
        $this->assertStringNotContainsString($match[1], $second->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("form-action 'self'", $policy);
        $this->assertStringContainsString("frame-src 'self' https://www.google.com/recaptcha/", $policy);
        $this->assertStringContainsString("frame-src 'self';", $this->get('/up')->headers->get('Content-Security-Policy'));
    }

    public function test_csrf_protection_rejects_account_creation_before_any_write(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->actingAs($this->admin(), 'admin')->postJson('/users', [
            'role' => 'Admin', 'name' => 'Injected', 'username' => 'injected', 'email' => 'injected@example.test',
            'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertStatus(419);
        $this->assertDatabaseMissing('admins', ['username' => 'injected']);
    }
}

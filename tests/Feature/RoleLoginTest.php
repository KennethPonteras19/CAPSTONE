<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Consumable;
use App\Models\Customer;
use App\Models\CustomerCart;
use App\Models\Product;
use App\Models\Staff;
use App\Models\SuperAdmin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\AuthenticationTestCase as TestCase;

class RoleLoginTest extends TestCase
{
    public static function loginCases(): array
    {
        $cases = [];
        foreach (['admin', 'superadmin', 'staff', 'customer'] as $guard) {
            foreach (['/login/perform', "/login/{$guard}/process"] as $endpoint) {
                $cases["{$guard} via {$endpoint}"] = [$guard, $endpoint];
            }
        }

        return $cases;
    }

    private function createAccount(string $guard, bool $active = true)
    {
        $models = [
            'admin' => Admin::class,
            'superadmin' => SuperAdmin::class,
            'staff' => Staff::class,
            'customer' => Customer::class,
        ];

        $attributes = [
            'name' => "Test {$guard}",
            'username' => "test.{$guard}",
            'password' => 'password123',
            'is_active' => $active,
        ];

        if ($guard === 'staff') {
            $attributes['role'] = 'Staff';
        } else {
            $attributes['email'] = "{$guard}@example.test";
        }

        return $models[$guard]::create($attributes);
    }

    public function test_customer_login_merges_guest_items_checks_stock_and_does_not_replay_the_draft(): void
    {
        $customer = $this->createAccount('customer');
        $product = Product::create(['name' => 'Cement', 'category' => 'Hardware', 'stock' => 5, 'price' => 240]);
        $cart = CustomerCart::create(['customer_id' => $customer->id, 'version' => 1, 'checkout_key' => (string) Str::uuid(),
            'items' => [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 2]]]);
        $draftId = (string) Str::uuid();
        $credentials = ['username' => $customer->username, 'password' => 'password123', 'guest_cart' => json_encode([
            'id' => $draftId, 'items' => [[
                'item_type' => 'product', 'item_id' => $product->id, 'quantity' => 4,
                'sale_unit' => 'unit', 'custom_measurements' => null,
            ]],
        ])];

        $this->get(route('login'))->assertSee('You have items in your cart.')->assertSee('data-guest-cart-field', false);
        $this->postLogin('/login/perform', $credentials)->assertRedirect(route('customer.cart'))
            ->assertSessionHas('guest_cart_imported', $draftId);
        $this->assertEquals(5, $cart->fresh()->items[0]['quantity']);
        $this->get(route('customer.cart'))->assertOk()->assertSee('Some guest quantities were reduced');

        auth('customer')->logout();
        $product->update(['stock' => 10]);
        $this->postLogin('/login/customer/process', $credentials)->assertRedirect(route('customer.cart'));
        $this->assertEquals(5, $cart->fresh()->items[0]['quantity']);
    }

    public function test_customer_login_imports_custom_guest_measurements_within_stock(): void
    {
        $customer = $this->createAccount('customer');
        $settings = [
            'category' => 'Consumables', 'unit' => 'm2', 'price' => 20, 'stock' => 10,
            'is_active' => true, 'is_customizable' => true, 'calculation_type' => 'area',
            'calculation_fields' => ['length'], 'calculation_defaults' => ['width' => 2],
        ];
        $panel = Consumable::create(['name' => 'Custom Panel'] + $settings);
        $screen = Consumable::create(['name' => 'Custom Screen'] + $settings);
        $panelLine = ['item_type' => 'consumable', 'item_id' => $panel->id, 'sale_unit' => 'unit', 'custom_measurements' => ['length' => 2]];
        $screenLine = ['item_type' => 'consumable', 'item_id' => $screen->id, 'sale_unit' => 'unit', 'custom_measurements' => ['length' => 1]];
        $cart = CustomerCart::create([
            'customer_id' => $customer->id, 'version' => 1, 'checkout_key' => (string) Str::uuid(),
            'items' => [$panelLine + ['quantity' => 1], $screenLine + ['quantity' => 1]],
        ]);
        $draftId = (string) Str::uuid();

        $this->postLogin('/login/customer/process', [
            'username' => $customer->username, 'password' => 'password123',
            'guest_cart' => json_encode(['id' => $draftId, 'items' => [
                $panelLine + ['quantity' => 3],
                array_replace($panelLine, ['quantity' => 1, 'custom_measurements' => ['width' => 3]]),
            ]]),
        ])->assertRedirect(route('customer.cart'))->assertSessionHas('guest_cart_imported', $draftId);

        $items = $cart->fresh()->items;
        $this->assertCount(2, $items);
        $this->assertEquals(2.5, $items[0]['quantity']);
        $this->assertSame(['length' => 2], $items[0]['custom_measurements']);
        $this->assertEquals(4, $items[0]['calculated_quantity']);
        $this->assertEquals(1, $items[1]['quantity']);
        $response = $this->get(route('customer.cart'))->assertOk()->assertSee('Some guest quantities were reduced');
        $offer = $response->viewData('customerCart')['items'][0];
        $this->assertEquals(80, $offer['price']);
        $this->assertEquals(2.5, $offer['stock']);
    }

    #[DataProvider('loginCases')]
    public function test_login_opens_the_correct_dashboard(string $guard, string $endpoint): void
    {
        $user = $this->createAccount($guard);
        [$path, $view] = match ($guard) {
            'admin' => ['/dashboard', 'admin.dashboard'],
            'superadmin' => ['/superadmin/dashboard', 'superadmin.dashboard'],
            'staff' => ['/dashboardstaff', 'staff.dashboard'],
            'customer' => ['/customer/dashboard', 'customer.dashboard'],
        };

        $this->postLogin($endpoint, [
            'username' => $user->username,
            'password' => 'password123',
        ])->assertRedirect($path);

        $this->assertAuthenticatedAs($user, $guard);

        // Resolve the user from the session again, as a new HTTP request would.
        Auth::forgetGuards();
        if ($guard === 'customer') {
            $this->get('/')->assertOk()->assertViewIs('customer.home')
                ->assertDontSee('class="storefront-login"', false)
                ->assertSee('href="'.route('customer.order').'"', false);
            $this->get($path)->assertRedirect(route('customer.home'));
            $this->get(route('customer.home'))->assertOk()->assertViewIs('customer.home');
        } else {
            $this->get($path)->assertOk()->assertViewIs($view);
        }
        foreach (array_diff(['admin', 'superadmin', 'staff', 'customer'], [$guard]) as $otherGuard) {
            $this->assertGuest($otherGuard);
        }
    }

    #[DataProvider('loginCases')]
    public function test_inactive_accounts_cannot_log_in(string $guard, string $endpoint): void
    {
        $user = $this->createAccount($guard, false);

        $this->from('/login')->postLogin($endpoint, [
            'username' => $user->username,
            'password' => 'password123',
        ])->assertRedirect('/login')->assertSessionHasErrors('username');

        $this->assertGuest($guard);
    }

    public function test_staff_pages_require_staff_login_and_keep_navigation_in_staff_section(): void
    {
        $pages = [
            '/dashboardstaff' => 'staff.dashboard',
            '/pos' => 'staff.pos',
            '/transactions' => 'staff.transactions',
            '/staff/inventory' => 'staff.inventory',
            '/orders' => 'staff.orders',
            '/customers' => 'staff.customers',
        ];

        foreach ($pages as $path => $view) {
            $this->get($path)->assertRedirect('/login');
        }
        $this->post('/pos/checkout', [])->assertRedirect('/login');

        $this->actingAs($this->createAccount('staff'), 'staff');
        foreach ($pages as $path => $view) {
            $response = $this->get($path)->assertOk()->assertViewIs($view);
            if ($path !== '/pos') {
                $response->assertSee(route('dashboardstaff'))
                    ->assertSee(route('staff.inventory'))
                    ->assertDontSee('href="'.route('dashboard').'"', false)
                    ->assertSee('action="'.route('logout').'"', false);
            }
        }

        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/inventory')->assertRedirect('/login');
        $this->get('/superadmin/dashboard')->assertRedirect('/login');
    }

    public function test_admin_inventory_is_preserved_and_admin_cannot_access_staff_pages(): void
    {
        $this->actingAs($this->createAccount('admin'), 'admin');

        $this->get('/inventory')->assertOk()->assertViewIs('admin.inventory');
        $this->get('/dashboardstaff')->assertRedirect('/login');
        $this->get('/superadmin/dashboard')->assertRedirect('/login');
    }

    public function test_staff_can_log_out_without_an_admin_session(): void
    {
        $this->actingAs($this->createAccount('staff'), 'staff');

        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest('staff');
        $this->get('/dashboardstaff')->assertRedirect('/login');
    }

    public function test_an_inactive_session_for_another_role_does_not_block_superadmin(): void
    {
        $this->actingAs($this->createAccount('admin', false), 'admin');
        $this->actingAs($this->createAccount('superadmin'), 'superadmin');

        $this->get('/superadmin/dashboard')->assertOk();
    }

    public function test_deactivated_staff_session_is_rejected(): void
    {
        $this->actingAs($this->createAccount('staff', false), 'staff');

        $this->get('/dashboardstaff')->assertRedirect('/login')
            ->assertSessionHasErrors('username');
        $this->assertGuest('staff');
    }

    public function test_cashier_can_use_both_login_forms(): void
    {
        $staff = $this->createAccount('staff');
        $staff->update(['role' => 'Cashier']);

        foreach (['/login/perform', '/login/staff/process'] as $endpoint) {
            $this->postLogin($endpoint, [
                'username' => $staff->username,
                'password' => 'password123',
            ])->assertRedirect('/dashboardstaff');
            $this->post('/logout');
        }
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $this->createAccount('superadmin');

        $this->from('/login')->postLogin('/login/perform', [
            'username' => 'test.superadmin',
            'password' => 'wrong-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('username');

        foreach (['admin', 'superadmin', 'staff', 'customer'] as $guard) {
            $this->assertGuest($guard);
        }
    }
}

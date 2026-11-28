<?php

namespace Tests\Feature;

use App\Models\Product;
use Tests\AuthenticationTestCase;

class ExampleTest extends AuthenticationTestCase
{
    public function test_guests_see_the_original_customer_home_and_login_button(): void
    {
        Product::create(['name' => 'Claw hammer', 'category' => 'Tools', 'stock' => 3, 'price' => 180]);
        Product::create(['name' => 'G.I. wire #16', 'category' => 'Wire', 'stock' => 0, 'price' => 70]);
        $this->get('/')->assertOk()
            ->assertViewIs('customer.home')
            ->assertSee('href="'.route('login').'">Log in</a>', false)
            ->assertSee('class="storefront-search" action="'.route('storefront.order').'"', false)
            ->assertSee('class="nav-item active"', false)
            ->assertSeeInOrder(['<span>Menu</span>', '<span>Order</span>', '<span>Cart</span>', '<span>More</span>', '<span>My Orders</span>'], false)
            ->assertSee('class="home-primary-link" href="'.route('storefront.order').'"', false)
            ->assertSee('href="'.route('storefront.more').'"', false)
            ->assertSee('Shop this product')
            ->assertSee('aria-label="Featured products"', false)
            ->assertSee('Shop by department')
            ->assertSee('data-department-url="'.route('storefront.order', ['category' => 'Wire']).'"', false)
            ->assertViewHas('departments', fn ($departments) => $departments->all() === ['Tools', 'Wire'])
            ->assertSee('Claw hammer')
            ->assertSee('₱180.00')
            ->assertSee('data-theme-toggle', false)
            ->assertDontSee('workspace-logout-icon', false)
            ->assertDontSee('public-product-grid', false)
            ->assertDontSee('Continue as evaluation visitor')
            ->assertDontSee('href="'.route('customer.checkout.orders').'"', false);

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('customer_carts', 0);
    }
}

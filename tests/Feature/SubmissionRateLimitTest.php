<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SubmissionRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        $this->withCredentials();
        $this->useSessionCookie();
    }

    public function test_login_failure_limit_normalizes_email_and_expires(): void
    {
        $user = User::factory()->create(['email' => 'login@example.test']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $email = $attempt % 2 ? ' LOGIN@EXAMPLE.TEST ' : $user->email;
            $this->postJson('/login', ['email' => $email, 'password' => 'incorrect'])
                ->assertUnprocessable()->assertJsonValidationErrors('email');
        }

        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertTooManyRequests()->assertHeader('Retry-After', '60');
        $this->assertGuest();
        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'password'], ['X-Inertia' => 'true'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->travel(61)->seconds();
        $sessionId = session()->getId();
        $this->post('/login', ['email' => ' LOGIN@EXAMPLE.TEST ', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        self::assertNotSame($sessionId, session()->getId());
    }

    public function test_login_success_clears_only_its_account_and_ip_failure_counter(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/login', ['email' => $second->email, 'password' => 'incorrect'])->assertUnprocessable();
        }
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/login', ['email' => $first->email, 'password' => 'incorrect'])->assertUnprocessable();
        }

        $this->post('/login', ['email' => $first->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($first);
        $this->post('/logout')->assertRedirect('/');
        $this->postJson('/login', ['email' => $second->email, 'password' => 'password'])->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.22'])
            ->postJson('/login', ['email' => $second->email, 'password' => 'incorrect'])->assertUnprocessable();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/login', ['email' => $first->email, 'password' => 'incorrect'])->assertUnprocessable();
        }
        $this->postJson('/login', ['email' => $first->email, 'password' => 'password'])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_login_success_does_not_reset_the_ip_submission_limit(): void
    {
        $user = User::factory()->create();
        for ($attempt = 0; $attempt < 29; $attempt++) {
            $this->postJson('/login', ['email' => "login-$attempt@example.test", 'password' => 'incorrect'])
                ->assertUnprocessable();
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/');
        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'], ['X-Forwarded-For' => '192.0.2.21'])
            ->assertTooManyRequests()->assertHeader('Retry-After', '60');
        $this->assertGuest();
    }

    public function test_registration_limits_submissions_before_creating_a_user(): void
    {
        $payload = [
            'name' => '測試買家', 'email' => 'register@example.test',
            'password' => 'test-password', 'password_confirmation' => 'test-password', 'role' => 'admin',
        ];

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson('/register')->assertUnprocessable();
        }
        $this->post('/register', $payload)->assertRedirect('/');
        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        self::assertSame('buyer', $user->role);
        $this->post('/logout')->assertRedirect('/');

        $payload['email'] = 'blocked-register@example.test';
        $this->postJson('/register', $payload)->assertTooManyRequests()->assertHeader('Retry-After', '60');
        $this->from('/register')->post('/register', $payload, ['X-Inertia' => 'true'])
            ->assertRedirect('/register')->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_checkout_limit_prevents_order_and_stock_changes_and_preserves_retry(): void
    {
        $site = $this->site();
        $product = $site->products()->create(['name' => '測試商品', 'price' => 10, 'stock' => 6, 'is_active' => true]);
        $cartUrl = route('shop.cart.store', $site);
        $url = route('shop.checkout.store', $site);
        $cartKey = 'shop_cart_'.$site->id;
        $tokenKey = 'shop_checkout_token_'.$site->id;
        $item = ['product_id' => $product->id, 'quantity' => 1];
        $this->post($cartUrl, $item)->assertRedirect();
        $this->get($url)->assertOk();
        $token = session($tokenKey);
        $payload = [
            'checkout_token' => $token, 'customer_name' => '測試買家', 'customer_phone' => '0900000000',
            'customer_email' => 'checkout@example.test', 'recipient_name' => '測試收件人',
            'recipient_phone' => '0900000001', 'shipping_address' => '測試地址',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson($url)->assertUnprocessable();
        }
        $cart = session($cartKey);
        $this->postJson($url, $payload)->assertTooManyRequests()->assertHeader('Retry-After', '60')
            ->assertSessionHas($cartKey, $cart)->assertSessionHas($tokenKey, $token);
        $this->from($url)->post($url, $payload, ['X-Inertia' => 'true'])
            ->assertRedirect($url)->assertSessionHasErrors('cart')->assertSessionMissing('_old_input.checkout_token');
        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Shop/Checkout')
            ->where('errors.cart', '提交次數過多，請於 60 秒後再試。'))
            ->assertSessionHas($tokenKey, $token);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 6]);

        $this->get(route('shop.products.show', [$site, $product]))->assertOk();
        $this->get($cartUrl)->assertOk();
        $this->post($cartUrl, $item)->assertRedirect();

        $this->travel(61)->seconds();
        $this->post($url, $payload)->assertRedirect();
        $success = route('shop.checkout.success', [$site, Order::query()->sole()]);
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->post($url, $payload)->assertRedirect($success);
        }
        $this->postJson($url, $payload)->assertTooManyRequests();
        $this->post($url, $payload, ['X-Inertia' => 'true'])->assertRedirect($cartUrl)->assertSessionHasErrors('cart');
        $this->get($cartUrl)->assertInertia(fn (Assert $page) => $page->component('Shop/Cart')
            ->where('errors.cart', '提交次數過多，請於 60 秒後再試。'));
        $this->get($success)->assertOk();
        $this->travel(61)->seconds();
        $this->post($url, $payload)->assertRedirect($success);
        $otherSite = $this->site();
        $this->postJson(route('shop.checkout.store', $otherSite), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('checkout_token');
        $this->get(route('shop.checkout.success', [$otherSite, Order::query()->sole()]))->assertNotFound();
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 4]);
    }

    public function test_checkout_limits_are_scoped_to_bound_site_and_session_with_an_ip_cap(): void
    {
        $first = $this->site();
        $firstUrl = route('shop.checkout.store', $first);
        $secondUrl = route('shop.checkout.store', $this->site());

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson($firstUrl)->assertUnprocessable();
        }
        $this->postJson($firstUrl, ['site_id' => $first->id + 1])->assertTooManyRequests();
        $this->postJson($secondUrl)->assertUnprocessable();
        $this->useSessionCookie();
        $this->postJson($firstUrl)->assertUnprocessable();

        for ($attempt = 0; $attempt < 22; $attempt++) {
            $this->useSessionCookie();
            $this->postJson($firstUrl)->assertUnprocessable();
        }
        $this->useSessionCookie();
        $this->postJson($firstUrl, [], ['X-Forwarded-For' => '192.0.2.21'])->assertTooManyRequests();
        $this->postJson(route('shop.checkout.store', $this->site('draft')))->assertNotFound();
        $this->assertDatabaseCount('orders', 0);
    }

    private function useSessionCookie(): void
    {
        $this->withCookie(config('session.cookie'), Str::random(40));
    }

    private function site(string $status = 'published'): Site
    {
        return User::factory()->create(['role' => 'seller'])->sites()->create([
            'name' => '測試網站', 'slug' => 'rate-limit-'.Str::random(12),
            'site_type' => 'ecommerce', 'status' => $status,
        ]);
    }
}

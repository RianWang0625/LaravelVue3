<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class HttpSecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_sensitive_pages_and_checkout_responses_disallow_storage(): void
    {
        $seller = User::factory()->create(['role' => 'seller']);
        $site = $seller->sites()->create(['name' => '測試網站', 'slug' => 'security-shop', 'site_type' => 'ecommerce', 'status' => 'published']);
        $product = $site->products()->create(['name' => '測試商品', 'price' => 10, 'stock' => 3, 'is_active' => true]);
        $sessionId = Str::random(40);
        $this->withCredentials()->withCookie(config('session.cookie'), $sessionId)->actingAs($seller);
        $checkout = route('shop.checkout.index', $site);
        $cart = route('shop.cart.index', $site);

        $catalog = $this->get(route('shop.products.show', [$site, $product]))->assertOk();
        self::assertFalse($catalog->headers->hasCacheControlDirective('no-store'));
        $site->update(['status' => 'draft']);
        $responses['draft'] = $this->get(route('shop.products.show', [$site, $product]))->assertOk();
        $site->update(['status' => 'published']);

        $this->post($cart, ['product_id' => $product->id, 'quantity' => 1])->assertRedirect();
        $responses['cart'] = $this->get($cart)->assertOk();
        $responses['checkout'] = $this->get($checkout)->assertOk();
        $payload = $this->checkoutFields() + ['checkout_token' => session('shop_checkout_token_'.$site->id)];
        $responses['checkout redirect'] = $this->post($checkout, $payload)->assertRedirect();
        $order = Order::query()->sole();
        $responses['success'] = $this->get(route('shop.checkout.success', [$site, $order]))->assertOk();
        $responses['order list'] = $this->get(route('seller.orders.index'))->assertOk();
        $responses['order detail'] = $this->get(route('seller.orders.show', $order))->assertOk();
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $responses['checkout validation'] = $this->postJson($checkout)->assertUnprocessable();
        }
        $responses['checkout limit'] = $this->postJson($checkout)->assertTooManyRequests()
            ->assertJsonStructure(['message']);
        self::assertSame(['message'], array_keys($responses['checkout limit']->json()));

        $notStored = array_filter($responses, static fn (TestResponse $response): bool =>
            $response->headers->hasCacheControlDirective('private')
            && $response->headers->hasCacheControlDirective('no-store'));
        self::assertSame(array_keys($responses), array_keys($notStored));
    }

    public function test_checkout_validation_does_not_flash_customer_details(): void
    {
        $site = User::factory()->create(['role' => 'seller'])->sites()->create([
            'name' => '測試網站', 'slug' => 'security-privacy', 'site_type' => 'ecommerce', 'status' => 'published',
        ]);
        $url = route('shop.checkout.index', $site);
        $payload = $this->checkoutFields() + ['checkout_token' => Str::random(64)];

        $response = $this->from($url)->post($url, $payload)->assertRedirect($url)
            ->assertSessionHasErrors('checkout_token');
        foreach (array_keys($payload) as $field) {
            $response->assertSessionMissing('_old_input.'.$field);
        }
    }

    public function test_json_binding_error_omits_internal_model_details_with_debug_disabled(): void
    {
        config(['app.debug' => false]);
        $this->getJson(route('seller.orders.show', 999999))
            ->assertUnauthorized();

        $this->actingAs(User::factory()->create(['role' => 'seller']))
            ->getJson(route('seller.orders.show', 999999))->assertNotFound()
            ->assertJsonPath('message', 'Not Found')
            ->assertJsonMissingPath('exception')->assertJsonMissingPath('trace');
    }

    public function test_logout_invalidates_the_previous_authenticated_session_cookie(): void
    {
        $user = User::factory()->create(['role' => 'seller']);
        $cookie = config('session.cookie');
        $oldSession = $this->withCookie($cookie, Str::random(40))
            ->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/')
            ->getCookie($cookie)->getValue();

        $this->withCookie($cookie, $oldSession);
        Auth::forgetGuards();
        $this->get('/sites')->assertOk();
        $previousToken = session()->token();
        $loggedOut = $this->post('/logout')->assertRedirect('/');
        self::assertNotSame($oldSession, $loggedOut->getCookie($cookie)->getValue());
        self::assertNotSame($previousToken, session()->token());

        Auth::forgetGuards();
        $this->get('/sites')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_registration_regenerates_session_and_payload_cannot_grant_management_access(): void
    {
        $cookie = config('session.cookie');
        $originalSession = Str::random(40);
        $response = $this->withCookie($cookie, $originalSession)->post('/register', [
            'name' => '測試買家', 'email' => 'registration-security@example.test',
            'password' => 'test-password', 'password_confirmation' => 'test-password', 'role' => 'seller',
        ])->assertRedirect('/');
        $newSession = $response->getCookie($cookie)->getValue();
        self::assertNotSame($originalSession, $newSession);
        self::assertSame('buyer', User::query()->sole()->role);

        Auth::forgetGuards();
        $this->withCookie($cookie, $newSession)->get('/sites')->assertForbidden();
        $this->get('/admin')->assertForbidden();
    }

    private function checkoutFields(): array
    {
        return [
            'customer_name' => '測試買家', 'customer_email' => 'buyer@example.test', 'customer_phone' => '0900000000',
            'recipient_name' => '測試收件人', 'recipient_phone' => '0900000001',
            'shipping_address' => '測試地址', 'customer_note' => '測試備註',
        ];
    }
}

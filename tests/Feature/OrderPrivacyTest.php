<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Order;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderPrivacyTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('pageFormats')]
    public function test_order_list_only_exposes_fields_used_by_the_page(bool $inertia): void
    {
        $site = $this->site();
        $order = $this->order($site);
        $url = route('seller.orders.index', ['site_id' => $site->id, 'search' => $order->recipient_phone]);
        $response = $this->actingAs($site->owner)->get($url, $inertia ? $this->inertiaHeaders() : []);
        $response->assertOk();

        $page = $inertia ? $response->json() : $response->inertiaPage();
        self::assertSame('Orders/Index', $page['component']);
        self::assertSame(1, $page['props']['orders']['total']);
        $row = $page['props']['orders']['data'][0];
        self::assertSame($order->id, $row['id']);
        self::assertEqualsCanonicalizing([
            'id', 'order_number', 'customer_name', 'total', 'payment_status', 'order_status', 'created_at', 'site',
        ], array_keys($row));
        self::assertSame(['id' => $site->id, 'name' => $site->name], $row['site']);
    }

    public static function pageFormats(): array
    {
        return ['初次 HTML 載入' => [false], 'Inertia JSON' => [true]];
    }

    public function test_seller_detail_exposes_fulfillment_fields_and_limits_nested_items(): void
    {
        $site = $this->site();
        $order = $this->order($site);
        $item = $order->items()->create([
            'product_name' => '測試商品', 'unit_price' => 10, 'quantity' => 1, 'subtotal' => 10,
        ]);

        $response = $this->actingAs($site->owner)->get(route('seller.orders.show', $order), $this->inertiaHeaders());
        $response->assertOk()->assertJsonPath('component', 'Orders/Show')
            ->assertJsonPath('props.order.recipient_name', $order->recipient_name)
            ->assertJsonPath('props.order.recipient_phone', $order->recipient_phone)
            ->assertJsonPath('props.order.shipping_address', $order->shipping_address)
            ->assertJsonPath('props.order.shipping_method', $order->shipping_method)
            ->assertJsonPath('props.order.customer_email', $order->customer_email)
            ->assertJsonPath('props.order.shipping_company', $order->shipping_company)
            ->assertJsonPath('props.order.tracking_number', $order->tracking_number)
            ->assertJsonPath('props.order.items.0.id', $item->id)
            ->assertJsonMissingPath('props.order.access_token')
            ->assertJsonMissingPath('props.order.checkout_token');

        self::assertEqualsCanonicalizing([
            'id', 'product_name', 'variant_options', 'unit_price', 'quantity', 'subtotal',
        ], array_keys($response->json('props.order.items.0')));
    }

    public function test_checkout_page_token_can_submit_and_retry_without_exposing_private_data_on_success(): void
    {
        $site = $this->site();
        $product = $site->products()->create([
            'name' => '測試商品', 'price' => 10, 'stock' => 5, 'is_active' => true,
        ]);
        $this->post(route('shop.cart.store', $site), ['product_id' => $product->id, 'quantity' => 1])
            ->assertRedirect();

        $checkout = $this->get(route('shop.checkout.index', $site), $this->inertiaHeaders())
            ->assertOk()->assertJsonPath('component', 'Shop/Checkout')
            ->assertJsonMissingPath('props.access_token');
        $checkoutToken = $checkout->json('props.checkoutToken');
        self::assertIsString($checkoutToken);
        self::assertSame(64, strlen($checkoutToken));
        $payload = $this->customerFields() + ['checkout_token' => $checkoutToken];

        $first = $this->post(route('shop.checkout.store', $site), $payload);
        $order = Order::query()->sole();
        $success = route('shop.checkout.success', [$site, $order]);
        $first->assertRedirect($success);
        $this->post(route('shop.checkout.store', $site), $payload)->assertRedirect($success);
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 4]);

        $this->get($success)->assertInertia(fn (Assert $page) => $page->component('Shop/OrderSuccess')
            ->where('order.order_number', $order->order_number)
            ->has('order.items', 1)
            ->missing('order.customer_name')->missing('order.customer_phone')->missing('order.customer_email')
            ->missing('order.recipient_name')->missing('order.recipient_phone')->missing('order.shipping_address')
            ->missing('order.customer_note')->missing('order.access_token')->missing('order.checkout_token')
            ->missing('checkoutToken'));

        $this->flushSession();
        $this->getJson($success)->assertNotFound()
            ->assertDontSee($payload['customer_email'])->assertDontSee($checkoutToken);

        $checkout->assertJsonMissingPath('props.items.0.product_id')
            ->assertJsonMissingPath('props.items.0.product_variant_id');
    }

    public function test_cross_tenant_json_error_does_not_return_order_data(): void
    {
        $order = $this->order($this->site());
        $seller = User::factory()->create(['role' => 'seller']);

        $this->actingAs($seller)->getJson(route('seller.orders.show', $order))
            ->assertNotFound()->assertJsonMissingPath('order')
            ->assertDontSee($order->customer_email)->assertDontSee($order->shipping_address)
            ->assertDontSee($order->access_token)->assertDontSee($order->checkout_token);
    }

    public function test_invalid_checkout_neither_echoes_the_token_nor_flashes_it_as_old_input(): void
    {
        $site = $this->site();
        $payload = $this->customerFields() + ['checkout_token' => Str::random(64)];
        $url = route('shop.checkout.store', $site);

        $this->postJson($url, $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('checkout_token')
            ->assertDontSee($payload['checkout_token'])->assertDontSee($payload['customer_email']);
        $this->from(route('shop.checkout.index', $site))->post($url, $payload)
            ->assertRedirect(route('shop.checkout.index', $site))
            ->assertSessionHasErrors('checkout_token')
            ->assertSessionMissing('_old_input.checkout_token');
    }

    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (new HandleInertiaRequests)->version(Request::create('/')) ?? '',
        ];
    }

    private function site(): Site
    {
        $seller = User::factory()->create(['role' => 'seller']);

        return $seller->sites()->create([
            'name' => '測試網站', 'slug' => 'privacy-'.Str::random(12),
            'site_type' => 'ecommerce', 'status' => 'published',
        ]);
    }

    private function order(Site $site): Order
    {
        return Order::create($this->customerFields() + [
            'site_id' => $site->id, 'order_number' => 'TEST-'.Str::random(16),
            'access_token' => Str::random(64), 'checkout_token' => Str::random(64),
            'shipping_method' => 'home_delivery', 'shipping_company' => '測試物流',
            'tracking_number' => 'TEST-PARCEL',
        ]);
    }

    private function customerFields(): array
    {
        return [
            'customer_name' => '測試訂購人', 'customer_phone' => '0900000000',
            'customer_email' => 'order-privacy@example.test', 'recipient_name' => '測試收件人',
            'recipient_phone' => '0900000001', 'shipping_address' => '測試配送地址',
            'customer_note' => '測試配送備註',
        ];
    }
}

<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TenantAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_catalog_only_includes_owned_sites_products_and_variants(): void
    {
        $ownSite = $this->site();
        $otherSite = $this->site();
        $own = $this->product($ownSite);
        $other = $this->product($otherSite);
        $variant = $own->variants()->create($this->variantFields());
        $other->variants()->create($this->variantFields());

        $this->actingAs($ownSite->owner)->get(route('products.index', ['site_id' => $otherSite->id]))
            ->assertInertia(fn (Assert $page) => $page->component('Products/Index')
                ->has('sites', 1)->where('sites.0.id', $ownSite->id)
                ->has('products', 1)->where('products.0.id', $own->id)
                ->has('products.0.variants', 1)->where('products.0.variants.0.id', $variant->id));
    }

    public function test_seller_cannot_create_products_or_variants_in_another_tenant(): void
    {
        $ownSite = $this->site();
        $otherSite = $this->site();
        $other = $this->product($otherSite);
        $this->actingAs($ownSite->owner);

        $this->post(route('products.store'), [
            'site_id' => $otherSite->id, 'owner_user_id' => $ownSite->owner_user_id,
            'name' => '測試候選商品', 'price' => 10, 'stock' => 1,
        ])->assertNotFound();
        $this->assertDatabaseCount('products', 1);
        $this->assertDatabaseHas('products', ['id' => $other->id, 'site_id' => $otherSite->id]);

        $this->post(route('products.variants.store', $other),
            $this->variantFields() + ['site_id' => $ownSite->id])->assertNotFound();
        $this->assertDatabaseCount('product_variants', 0);
        $this->assertDatabaseHas('products', ['id' => $other->id, 'site_id' => $otherSite->id]);
    }

    public function test_updates_cannot_reassign_product_or_variant_through_payload(): void
    {
        $ownSite = $this->site();
        $otherSite = $this->site();
        $own = $this->product($ownSite);
        $other = $this->product($otherSite);
        $variant = $own->variants()->create($this->variantFields());
        $this->actingAs($ownSite->owner);

        $this->put(route('products.update', $own), [
            'name' => '正常更名', 'price' => 20, 'stock' => 5, 'is_active' => false,
            'site_id' => $otherSite->id, 'owner_user_id' => $otherSite->owner_user_id,
        ])->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', [
            'id' => $own->id, 'site_id' => $ownSite->id, 'name' => '正常更名',
            'price' => 20, 'stock' => 5, 'is_active' => false,
        ]);

        $this->put(route('products.variants.update', [$own, $variant]), [
            'stock' => 5, 'product_id' => $other->id, 'site_id' => $otherSite->id,
        ] + $this->variantFields())->assertRedirect(route('products.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id, 'product_id' => $own->id, 'stock' => 5,
        ]);
        $this->assertDatabaseHas('products', ['id' => $other->id, 'site_id' => $otherSite->id, 'stock' => 10]);
    }

    public function test_product_parent_binding_rejects_mismatched_variants(): void
    {
        $ownSite = $this->site();
        $own = $this->product($ownSite);
        $otherProduct = $this->product($ownSite);
        $otherTenantProduct = $this->product($this->site());
        $this->actingAs($ownSite->owner);

        foreach ([$otherProduct, $otherTenantProduct] as $parent) {
            $variant = $parent->variants()->create($this->variantFields());
            $this->put(route('products.variants.update', [$own, $variant]), [
                'stock' => 99, 'product_id' => $own->id,
            ] + $this->variantFields())->assertNotFound();
            $this->assertDatabaseHas('product_variants', [
                'id' => $variant->id, 'product_id' => $parent->id, 'stock' => 10,
            ]);
            $this->delete(route('products.variants.destroy', [$own, $variant]))->assertNotFound();
            $this->assertDatabaseHas('product_variants', [
                'id' => $variant->id, 'product_id' => $parent->id, 'stock' => 10,
            ]);
        }
    }

    public function test_order_filters_cannot_widen_seller_scope(): void
    {
        $ownSite = $this->site();
        $otherSite = $this->site();
        $own = $this->order($ownSite);
        $this->order($otherSite);
        $this->actingAs($ownSite->owner);

        $this->get(route('seller.orders.index', ['search' => '共同收件人']))
            ->assertInertia(fn (Assert $page) => $page->component('Orders/Index')
                ->has('sites', 1)->where('sites.0.id', $ownSite->id)
                ->has('orders.data', 1)->where('orders.data.0.id', $own->id));
        $this->get(route('seller.orders.index', ['site_id' => $otherSite->id, 'search' => '共同收件人']))
            ->assertInertia(fn (Assert $page) => $page->has('orders.data', 0));
    }

    #[DataProvider('otherTenantOrderActions')]
    public function test_seller_cannot_perform_additional_order_actions_in_another_tenant(
        string $action, string $status, string $payment,
    ): void {
        $otherSite = $this->site();
        $order = $this->order($otherSite, $status, $payment);
        $product = $this->product($otherSite);
        $order->items()->create([
            'product_id' => $product->id, 'product_name' => $product->name,
            'unit_price' => 10, 'quantity' => 2, 'subtotal' => 20,
        ]);

        $this->actingAs($this->site()->owner)->patch(route("seller.orders.{$action}", $order))
            ->assertNotFound();
        $this->assertDatabaseHas('orders', [
            'id' => $order->id, 'site_id' => $otherSite->id,
            'order_status' => $status, 'payment_status' => $payment,
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'stock' => 10]);
    }

    public static function otherTenantOrderActions(): array
    {
        return [
            '完成' => ['complete', 'shipped', 'paid'],
            '取消' => ['cancel', 'pending', 'pending'],
            '模擬付款' => ['simulate-payment', 'pending', 'pending'],
        ];
    }

    public function test_guest_is_redirected_from_commerce_management_routes(): void
    {
        $site = $this->site();
        $product = $this->product($site);
        $order = $this->order($site);

        $this->get(route('products.index'))->assertRedirect(route('login'));
        $this->delete(route('products.destroy', $product))->assertRedirect(route('login'));
        $this->assertDatabaseHas('products', ['id' => $product->id, 'site_id' => $site->id]);
        $this->get(route('seller.orders.show', $order))->assertRedirect(route('login'));
        $this->patch(route('seller.orders.process', $order))->assertRedirect(route('login'));
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'order_status' => 'pending']);
    }

    public function test_platform_site_listing_and_search_are_admin_only(): void
    {
        $first = $this->site(status: 'draft');
        $second = $this->site();
        $url = route('admin.sites.index', ['search' => $first->owner->email]);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'buyer']))->get($url)->assertForbidden();
        $this->actingAs($second->owner)->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('admin.sites.index'))
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Sites/Index')
                ->has('sites.data', 2)->where('sites.total', 2));
        $this->get($url)
            ->assertInertia(fn (Assert $page) => $page->has('sites.data', 1)
                ->where('sites.data.0.id', $first->id)->where('sites.data.0.status', 'draft')
                ->where('sites.data.0.owner.id', $first->owner_user_id)
                ->where('filters.search', $first->owner->email));
        $this->get(route('admin.sites.index', ['search' => $second->slug]))
            ->assertInertia(fn (Assert $page) => $page->has('sites.data', 1)
                ->where('sites.data.0.id', $second->id));
    }

    public function test_platform_admin_cannot_use_merchant_routes_to_modify_seller_resources(): void
    {
        $site = $this->site();
        $product = $this->product($site);
        $order = $this->order($site);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->delete(route('products.destroy', $product))->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'site_id' => $site->id]);
        $this->get(route('seller.orders.show', $order))->assertNotFound();
        $this->patch(route('seller.orders.simulate-payment', $order))->assertNotFound();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'payment_status' => 'pending']);
    }

    public function test_cross_tenant_image_replacement_and_deletion_leave_original_file_intact(): void
    {
        $disk = Storage::fake('public');
        $path = 'products/tenant-original.png';
        $disk->put($path, '原始內容');
        $site = $this->site(status: 'draft');
        $product = $this->product($site, ['image' => $path]);
        $this->actingAs($this->site()->owner);

        $this->put(route('products.update', $product), [
            'name' => '修改', 'price' => 1, 'stock' => 0, 'is_active' => false,
            'image' => \Illuminate\Http\UploadedFile::fake()->create('replacement.png', 1, 'image/png'),
        ])->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'image' => $path, 'stock' => 10]);
        $this->delete(route('products.destroy', $product))->assertNotFound();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'image' => $path, 'stock' => 10]);
        $this->assertSame([$path], $disk->allFiles('products'));
        $this->assertSame('原始內容', $disk->get($path));
    }

    public function test_cross_site_cart_delete_does_not_touch_either_cart(): void
    {
        $first = $this->site();
        $second = $this->site();
        $product = $this->product($first);
        $otherProduct = $this->product($second);
        $key = "p{$product->id}_v0";
        $otherKey = "p{$otherProduct->id}_v0";
        $firstCart = [$key => ['product_id' => $product->id, 'quantity' => 2]];
        $secondCart = [$otherKey => ['product_id' => $otherProduct->id, 'quantity' => 3]];

        $this->withSession(["shop_cart_{$first->id}" => $firstCart, "shop_cart_{$second->id}" => $secondCart])
            ->delete(route('shop.cart.destroy', [$second, $key]))
            ->assertRedirect()
            ->assertSessionHas("shop_cart_{$first->id}", $firstCart)
            ->assertSessionHas("shop_cart_{$second->id}", $secondCart);
    }

    public function test_public_catalog_excludes_inactive_products_and_variants(): void
    {
        $site = $this->site();
        $active = $this->product($site);
        $this->product($site, ['is_active' => false]);
        $activeVariant = $active->variants()->create($this->variantFields());
        $active->variants()->create(['sku' => 'INACTIVE', 'is_active' => false] + $this->variantFields());

        $this->get(route('shop.index', $site))
            ->assertInertia(fn (Assert $page) => $page->has('products', 1)
                ->where('products.0.id', $active->id)->has('products.0.variants', 1)
                ->where('products.0.variants.0.id', $activeVariant->id));
        $this->get(route('shop.products.show', [$site, $active]))
            ->assertInertia(fn (Assert $page) => $page->has('product.variants', 1)
                ->where('product.variants.0.id', $activeVariant->id));
    }

    private function site(string $status = 'published'): Site
    {
        $seller = User::factory()->create(['role' => 'seller']);

        return $seller->sites()->create([
            'name' => '測試網站', 'slug' => 'tenant-'.Str::random(12),
            'site_type' => 'ecommerce', 'status' => $status,
        ]);
    }

    private function product(Site $site, array $attributes = []): Product
    {
        return $site->products()->create($attributes + [
            'name' => '測試商品', 'price' => 10, 'stock' => 10, 'is_active' => true,
        ]);
    }

    private function variantFields(): array
    {
        return ['sku' => 'SAMPLE', 'options' => ['尺寸' => '中'], 'price' => 10, 'stock' => 10, 'is_active' => true];
    }

    private function order(Site $site, string $status = 'pending', string $payment = 'pending'): Order
    {
        return Order::create([
            'site_id' => $site->id, 'order_number' => 'TEST-'.Str::random(16),
            'customer_name' => '測試買家', 'customer_phone' => '0900000000',
            'customer_email' => 'buyer@example.test', 'recipient_name' => '共同收件人',
            'recipient_phone' => '0900000001', 'order_status' => $status,
            'payment_status' => $payment, 'access_token' => Str::random(64),
        ]);
    }
}

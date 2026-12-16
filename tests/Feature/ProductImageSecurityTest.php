<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductImageSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aC2sAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('product-images');
    }

    public function test_image_authorization_tracks_site_and_product_status(): void
    {
        $product = $this->product();
        Storage::disk('product-images')->put($product->image, base64_decode(self::PNG));
        $url = $this->imageUrl($product);
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame(base64_decode(self::PNG), file_get_contents($response->baseResponse->getFile()->getPathname()));
        $product->site->update(['status' => 'draft']);
        $this->get($url)->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        $product->site->update(['status' => 'published']);
        $product->update(['is_active' => false]);
        $this->get($url)->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        foreach (['seller', 'buyer', 'admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get($url)->assertNotFound();
        }
        $this->actingAs($product->site->owner)->get($url)->assertOk();
        $product->site->update(['status' => 'draft']);
        $this->get($url)->assertOk();
        $product->site->owner->forceFill(['role' => 'admin'])->save();
        $this->actingAs($product->site->owner)->get($url)->assertNotFound();
    }

    public function test_image_requires_matching_models_and_a_safe_existing_image_reference(): void
    {
        $product = $this->product();
        $other = $this->product();
        $url = $this->imageUrl($product);
        $this->get("/shop/{$other->site_id}/products/{$product->id}/image")->assertNotFound();
        $this->get("/shop/{$product->site_id}/products/999999/image")->assertNotFound()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get($url)->assertNotFound();
        $product->update(['image' => 'products/../private.png']);
        Storage::disk('public')->put('private.png', base64_decode(self::PNG));
        $this->get($url.'?path=private.png&disk=public')->assertNotFound();
        $this->get($url.'/%2e%2e/private.png')->assertNotFound();
        $product->update(['image' => 'products/legacy.png']);
        Storage::disk('public')->put($product->image, '<svg/>');
        $this->get($url)->assertNotFound();
        Storage::disk('public')->put($product->image, base64_decode(self::PNG));
        $this->get($url)->assertOk();
    }

    public function test_owner_upload_replacement_and_deletion_use_only_the_private_disk(): void
    {
        $product = $this->product(['image' => null]);
        $this->actingAs($product->site->owner);
        $fields = ['site_id' => $product->site_id, 'name' => '測試商品', 'price' => 1, 'stock' => 3, 'is_active' => true];
        $this->post('/products', $fields + ['image' => $this->upload()])->assertRedirect('/products');
        $created = Product::query()->latest('id')->firstOrFail();
        $original = $created->image;
        Storage::disk('product-images')->assertExists($original);
        self::assertSame([], Storage::disk('public')->allFiles());
        $props = $this->get('/products')->assertOk()->inertiaPage()['props']['products'];
        $row = collect($props)->firstWhere('id', $created->id);
        self::assertStringStartsWith($this->imageUrl($created).'?v=', $row['image_url']);
        self::assertArrayNotHasKey('image', $row);
        $this->put("/products/{$created->id}", $fields + ['image' => $this->upload()])->assertRedirect('/products');
        Storage::disk('product-images')->assertMissing($original);
        $replacement = $created->fresh()->image;
        Storage::disk('product-images')->assertExists($replacement);
        $this->delete("/products/{$created->id}")->assertRedirect('/products');
        Storage::disk('product-images')->assertMissing($replacement);
    }

    public function test_storefront_and_cart_receive_only_the_authorized_image_url(): void
    {
        $product = $this->product();
        $shop = "/shop/{$product->site_id}";
        $imageUrl = $product->image_url;
        $home = $this->get($shop)->assertOk()->inertiaPage()['props']['products'][0];
        $detail = $this->get("$shop/products/{$product->id}")->assertOk()->inertiaPage()['props']['product'];
        foreach ([$home, $detail] as $item) {
            self::assertSame($imageUrl, $item['image_url']);
            self::assertArrayNotHasKey('image', $item);
        }
        $this->post("$shop/cart", ['product_id' => $product->id, 'quantity' => 1])->assertRedirect();
        $cart = $this->get("$shop/cart")->assertOk()->inertiaPage()['props']['items'][0];
        self::assertSame($imageUrl, $cart['image_url']);
    }

    public function test_unauthorized_and_failed_replacement_preserve_the_original_image(): void
    {
        $product = $this->product();
        $path = $product->image;
        Storage::disk('product-images')->put($path, base64_decode(self::PNG));
        $fields = ['name' => '測試商品', 'price' => 1, 'stock' => 3, 'is_active' => true];
        $url = "/products/{$product->id}";
        $this->actingAs(User::factory()->create(['role' => 'seller']))->put($url, $fields + ['image' => $this->upload()])->assertNotFound();
        $this->delete($url)->assertNotFound();
        $this->actingAs($product->site->owner)->putJson($url, $fields + [
            'image' => UploadedFile::fake()->createWithContent('fake.png', '<?php echo 1;'),
        ])->assertUnprocessable()->assertJsonValidationErrors('image');
        Product::updating(fn () => throw new \RuntimeException('測試資料庫更新失敗'));
        $this->put($url, $fields + ['image' => $this->upload()])->assertServerError();
        self::assertSame($path, $product->fresh()->image);
        self::assertSame([$path], Storage::disk('product-images')->allFiles());
        self::assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_migration_is_explicit_idempotent_and_preserves_shared_sources_until_cleanup(): void
    {
        $path = 'products/shared.png';
        $target = 'product-images/legacy/shared.png';
        $first = $this->product(['image' => $path]);
        $second = $this->product(['image' => $path]);
        $public = Storage::disk('public');
        $private = Storage::disk('product-images');
        $public->put($path, base64_decode(self::PNG));
        $options = ['--target-env' => 'testing', '--target-db' => 'saas_ecommerce_test', '--apply' => true];

        $this->artisan('products:migrate-images')->expectsOutputToContain('待遷移商品：2')->assertSuccessful();
        $private->assertMissing($target);
        $this->artisan('products:migrate-images', ['--phase' => 'copy'])->assertFailed();
        $this->artisan('products:migrate-images', ['--phase' => 'copy', '--target-db' => 'other'] + $options)->assertFailed();
        $this->artisan('products:migrate-images', ['--phase' => 'switch'] + $options)->assertFailed();
        self::assertSame($path, $first->fresh()->image);
        $this->artisan('products:migrate-images', ['--phase' => 'copy'] + $options)->assertSuccessful();
        $this->artisan('products:migrate-images', ['--phase' => 'copy'] + $options)->assertSuccessful();
        self::assertSame($public->checksum($path), $private->checksum($target));
        $this->artisan('products:migrate-images', ['--phase' => 'cleanup'] + $options)->assertFailed();
        $public->assertExists($path);
        $this->artisan('products:migrate-images', ['--phase' => 'switch'] + $options)->assertSuccessful();
        $this->artisan('products:migrate-images', ['--phase' => 'switch'] + $options)->assertSuccessful();
        self::assertSame($target, $first->fresh()->image);
        self::assertSame($target, $second->fresh()->image);
        [$server, $staticUrl] = $this->startStaticServer($public->path(''), $path);
        try {
            $stream = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 2]]);
            self::assertSame(base64_decode(self::PNG), file_get_contents($staticUrl, context: $stream));
            $this->artisan('products:migrate-images', ['--phase' => 'cleanup'] + $options)->assertSuccessful();
            file_get_contents($staticUrl, context: $stream);
            self::assertStringContainsString(' 404 ', $http_response_header[0]);
        } finally {
            proc_terminate($server);
            proc_close($server);
        }

        $this->artisan('products:migrate-images', ['--phase' => 'cleanup'] + $options)->assertSuccessful();
        $public->assertMissing($path);
        $this->get($this->imageUrl($first))->assertOk();
        $this->actingAs($first->site->owner)->delete("/products/{$first->id}")->assertRedirect();
        $private->assertExists($target);
    }

    public function test_migration_reports_missing_files_and_conflicts_without_switching_references(): void
    {
        $missing = $this->product(['image' => 'products/missing.png']);
        $conflict = $this->product(['image' => 'products/conflict.png']);
        Storage::disk('public')->put($conflict->image, base64_decode(self::PNG));
        Storage::disk('product-images')->put('product-images/legacy/conflict.png', 'different content');
        $this->artisan('products:migrate-images')->expectsOutputToContain('遺失檔案：1')
            ->expectsOutputToContain('路徑衝突或不合法：1')->assertFailed();
        $this->artisan('products:migrate-images', [
            '--phase' => 'switch', '--apply' => true, '--target-env' => 'testing', '--target-db' => 'saas_ecommerce_test',
        ])->assertFailed();
        self::assertSame($missing->image, $missing->fresh()->image);
        self::assertSame($conflict->image, $conflict->fresh()->image);
        self::assertSame('different content', Storage::disk('product-images')->get('product-images/legacy/conflict.png'));
    }

    private function product(array $attributes = []): Product
    {
        $site = User::factory()->create(['role' => 'seller'])->sites()->create([
            'name' => '測試網站', 'slug' => Str::random(12), 'site_type' => 'ecommerce', 'status' => 'published',
        ]);

        return $site->products()->create($attributes + [
            'name' => '測試商品', 'price' => 1, 'stock' => 3, 'is_active' => true,
            'image' => 'product-images/'.Str::uuid().'.png',
        ]);
    }

    private function imageUrl(Product $product): string
    {
        return "/shop/{$product->site_id}/products/{$product->id}/image";
    }

    private function startStaticServer(string $root, string $path): array
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $server = proc_open([PHP_BINARY, '-S', $address, '-t', $root], [
            0 => ['file', $null, 'r'],
            1 => ['file', $null, 'w'],
            2 => ['file', $null, 'w'],
        ], $pipes, options: ['bypass_shell' => true]);
        self::assertIsResource($server);
        $deadline = microtime(true) + 3;
        while (proc_get_status($server)['running'] && microtime(true) < $deadline) {
            $connection = @stream_socket_client('tcp://'.$address, timeout: 0.1);
            if ($connection !== false) {
                fclose($connection);

                return [$server, "http://{$address}/{$path}"];
            }
            usleep(20_000);
        }

        proc_terminate($server);
        proc_close($server);
        self::fail('無法啟動隔離靜態圖片伺服器。');
    }

    private function upload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('test.png', base64_decode(self::PNG));
    }
}

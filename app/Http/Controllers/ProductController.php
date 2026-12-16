<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Gate;
use App\Models\Product;
use App\Models\Site;
use App\Support\ProductImages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ProductController extends Controller
{
    public function __construct(private ProductImages $images) {}

    // 顯示商品列表
    public function index()
    {
        Gate::authorize('viewAny', Site::class);

        $sites = Site::where('owner_user_id', Auth::id())
            ->get(['id', 'name']);

        $products = Product::whereIn('site_id', $sites->pluck('id'))
            ->with('variants')
            ->latest()
            ->get();

        return Inertia::render('Products/Index', [
            'products' => $products,
            'sites' => $sites,
        ]);
    }

    // 新增商品
    public function store(Request $request)
    {
        Gate::authorize('viewAny', Site::class);

        $validated = $request->validate([
            'site_id' => 'required|integer',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $site = Site::where('owner_user_id', Auth::id())
            ->findOrFail($validated['site_id']);

        $imagePath = null;

        // 上傳商品圖片
        if ($request->hasFile('image')) {
            $imagePath = $this->images->store($request->file('image'));
        }

        try {
            $site->products()->create([
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'price' => $validated['price'],
                'stock' => $validated['stock'],
                'image' => $imagePath,
                'is_active' => true,
            ]);
        } catch (\Throwable $e) {
            $this->images->deleteUnreferenced($imagePath);

            throw $e;
        }

        return redirect()->route('products.index')
            ->with('success', '商品新增成功');
    }

    // 修改商品
    public function update(Request $request, Product $product)
    {
        Gate::authorize('viewAny', Site::class);

        Site::where('owner_user_id', Auth::id())
            ->findOrFail($product->site_id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'is_active' => 'required|boolean',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        unset($validated['image']);

        $newImagePath = null;

        // 更換商品圖片
        if ($request->hasFile('image')) {
            $newImagePath = $this->images->store($request->file('image'));

            $validated['image'] = $newImagePath;
        }

        try {
            $oldImagePath = DB::transaction(function () use ($product, $validated) {
                $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
                $previous = $locked->image;
                $locked->update($validated);

                return $previous;
            });
        } catch (\Throwable $e) {
            $this->images->deleteUnreferenced($newImagePath);
            throw $e;
        }

        // 刪除舊商品圖片
        if ($newImagePath !== null) {
            $this->images->deleteUnreferenced($oldImagePath);
        }

        return redirect()->route('products.index')
            ->with('success', '商品修改成功');
    }

    // 刪除商品
    public function destroy(Product $product)
    {
        Gate::authorize('viewAny', Site::class);

        Site::where('owner_user_id', Auth::id())
            ->findOrFail($product->site_id);

        $imagePath = DB::transaction(function () use ($product) {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $imagePath = $locked->image;
            $locked->delete();

            return $imagePath;
        });
        $this->images->deleteUnreferenced($imagePath);

        return redirect()->route('products.index')
            ->with('success', '商品刪除成功');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Site;
use App\Support\ProductImages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductImageController extends Controller
{
    public function show(Request $request, Site $site, Product $product): BinaryFileResponse
    {
        abort_unless($product->site_id === $site->id, 404);
        $user = $request->user();
        $owner = $user?->isSeller() && $user->id === (int) $site->owner_user_id;
        abort_unless(($site->status === 'published' && $product->is_active) || $owner, 404);

        $path = $product->image;
        $disk = match (true) {
            ProductImages::isPrivate($path) => ProductImages::DISK,
            ProductImages::isLegacy($path) => 'public',
            default => abort(404),
        };
        $file = ProductImages::findFile($disk, $path);
        $mime = $file === null ? null : ProductImages::mime($file);
        abort_if($mime === null, 404);

        $response = response()->file($file, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->remove('Last-Modified');

        return $response;
    }
}

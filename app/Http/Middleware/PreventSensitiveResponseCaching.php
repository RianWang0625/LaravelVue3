<?php

namespace App\Http\Middleware;

use App\Models\Site;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventSensitiveResponseCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $middleware = $request->route()->middleware();
        $site = $request->route('site');

        $draftPreview = $request->routeIs('shop.index', 'shop.products.show')
            && $site instanceof Site && $site->status !== 'published';

        if (in_array('auth', $middleware, true) || in_array('guest', $middleware, true)
            || $request->routeIs('shop.cart.*', 'shop.checkout.*', 'shop.products.image') || $draftPreview) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}

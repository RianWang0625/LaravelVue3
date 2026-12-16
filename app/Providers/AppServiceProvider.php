<?php

namespace App\Providers;

use App\Http\Responses\SubmissionThrottled;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $limits = config('submission_limits');

        RateLimiter::for('login-ip', fn (Request $request) => Limit::perSecond($limits['login_ip'], $limits['window_seconds'])
            ->by($request->ip())
            ->response(fn (Request $request, array $headers) => SubmissionThrottled::make($request, $headers, 'email', route('login'))));

        RateLimiter::for('register-ip', fn (Request $request) => Limit::perSecond($limits['register_ip'], $limits['window_seconds'])
            ->by($request->ip())
            ->response(fn (Request $request, array $headers) => SubmissionThrottled::make($request, $headers, 'email', route('register'))));

        $checkoutResponse = function (Request $request, array $headers): Response {
            $site = $request->route('site');
            $hasCart = ! empty($request->session()->get('shop_cart_'.$site->getKey()));
            $url = route($hasCart ? 'shop.checkout.index' : 'shop.cart.index', $site);
            $response = SubmissionThrottled::make($request, $headers, 'cart', $url);

            if ($hasCart && $response->isRedirection()) {
                $request->session()->flash('shop_checkout_limited_'.$site->getKey(), true);
            }

            return $response;
        };

        RateLimiter::for('checkout-ip', fn (Request $request) => Limit::perSecond($limits['checkout_ip'], $limits['window_seconds'])
            ->by($request->ip())
            ->response($checkoutResponse));

        RateLimiter::for('checkout-site-session', fn (Request $request) => Limit::perSecond($limits['checkout_site_session'], $limits['window_seconds'])
            ->by($request->route('site')->getKey().'|'.$request->session()->getId())
            ->response($checkoutResponse));
    }
}

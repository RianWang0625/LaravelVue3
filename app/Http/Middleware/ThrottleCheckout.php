<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

class ThrottleCheckout
{
    public function __construct(private ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        // 先計入 IP 額度，包含後續遭網站與 Session 額度拒絕的提交。
        return $this->throttle->handle(
            $request,
            fn (Request $request) => $this->throttle->handle($request, $next, 'checkout-site-session'),
            'checkout-ip',
        );
    }
}

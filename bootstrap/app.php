<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventSensitiveResponseCaching;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Laravel 的平行測試主程序會在建立測試案例之前執行資料庫回呼。
if (! empty($_SERVER['LARAVEL_PARALLEL_TESTING']) || getenv('LARAVEL_PARALLEL_TESTING')) {
    throw new RuntimeException('測試資料庫防護：僅支援循序測試。');
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [
            PreventSensitiveResponseCaching::class,
        ], append: [
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash([
            'checkout_token',
            'customer_name',
            'customer_email',
            'customer_phone',
            'recipient_name',
            'recipient_phone',
            'shipping_address',
            'customer_note',
        ]);

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if ($request->expectsJson() && $exception->getPrevious() instanceof ModelNotFoundException) {
                return response()->json(['message' => 'Not Found'], 404, $exception->getHeaders());
            }
        });
    })->create();

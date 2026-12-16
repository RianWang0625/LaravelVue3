<?php

use App\Http\Controllers\OrderController;
use App\Models\Order;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

// 只輸出驗證結論，避免將環境或例外內文帶出子程序。
try {
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->loadEnvironmentFrom('tests/Support/.isolated-production-environment');
    $app->addAbsoluteCachePathPrefix(sys_get_temp_dir().DIRECTORY_SEPARATOR);
    $app->afterBootstrapping(LoadConfiguration::class, static function ($app): void {
        $app['config']->set('database.connections', []);
    });
    $databaseResolutions = 0;
    foreach (['db.connection', 'db.schema'] as $binding) {
        $app->beforeResolving($binding, static function () use (&$databaseResolutions): never {
            $databaseResolutions++;

            throw new LogicException('此程序禁止解析資料庫服務。');
        });
    }

    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    if (! $app->isProduction() || config('app.debug') || $app->configurationIsCached() || $app->routesAreCached()) {
        exit(1);
    }

    $site = '/seller/orders/1/simulate-payment';
    $send = static fn (string $path, string $method = 'GET', array $cookies = [], array $headers = []) => $kernel->handle(
        Request::create('https://application.example.test'.$path, $method, [], $cookies, [], $headers + ['HTTP_ACCEPT' => 'application/json']),
    );
    $paymentRoute = $send($site, 'PATCH')->getStatusCode() === 404
        && ! $app['router']->has('seller.orders.simulate-payment');
    $paymentAction = false;
    try {
        $app->make(OrderController::class)->simulatePayment(new Order);
    } catch (NotFoundHttpException) {
        $paymentAction = true;
    }

    $missing = $send('/register', 'POST')->getStatusCode();
    $incorrect = $send('/register', 'POST', [], ['HTTP_X_CSRF_TOKEN' => 'invalid'])->getStatusCode();
    $login = $send('/login');
    $sessionCookie = null;
    foreach ($login->headers->getCookies() as $cookie) {
        if ($cookie->getName() === config('session.cookie')) {
            $sessionCookie = $cookie;
        }
    }
    $correct = $sessionCookie === null ? null : $send('/register', 'POST', [
        $sessionCookie->getName() => $sessionCookie->getValue(),
    ], ['HTTP_X_CSRF_TOKEN' => $app['session']->token()])->getStatusCode();

    $exception = new QueryException('test', 'select ? as INTERNAL_SQL_MARKER', ['INTERNAL_VALUE_MARKER'], new RuntimeException('INTERNAL_ERROR_MARKER'));
    $errorsAreGeneric = true;
    foreach (['application/json', 'text/html'] as $accept) {
        $request = Request::create('https://application.example.test/', 'GET', [], [], [], ['HTTP_ACCEPT' => $accept]);
        $error = $app->make(ExceptionHandler::class)->render($request, $exception);
        $errorsAreGeneric = $errorsAreGeneric && $error->getStatusCode() === 500
            && ! str_contains($error->getContent(), 'INTERNAL_');
    }

    echo json_encode([
        'payment_route_disabled' => $paymentRoute,
        'payment_action_disabled' => $paymentAction,
        'no_csrf_exclusions' => $app->make(PreventRequestForgery::class)->getExcludedPaths() === [],
        'missing_csrf_rejected' => $missing === 419,
        'wrong_csrf_rejected' => $incorrect === 419,
        'valid_csrf_reaches_validation' => $correct === 422,
        'https_session_cookie' => $sessionCookie !== null && $sessionCookie->isHttpOnly() && $sessionCookie->isSecure()
            && $sessionCookie->getSameSite() === 'lax' && $sessionCookie->getDomain() === ''
            && $sessionCookie->getExpiresTime() > time(),
        'generic_500' => $errorsAreGeneric,
        'no_database_access' => $databaseResolutions === 0 && $app['db']->getConnections() === [],
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.' '.basename($exception->getFile()).':'.$exception->getLine());
    exit(1);
}

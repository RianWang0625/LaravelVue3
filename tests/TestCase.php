<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Tests\Support\TestDatabaseGuard;

abstract class TestCase extends BaseTestCase
{
    final public function createApplication(): Application
    {
        $app = require dirname(__DIR__).'/bootstrap/app.php';

        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $guard = new TestDatabaseGuard;
        $guard->checkEnvironment($app, isset($this->traitsUsedByTest[WithCachedConfig::class]));

        if (isset(CachedState::$cachedRoutes, $this->traitsUsedByTest[WithCachedRoutes::class])) {
            $app->booting(fn () => $this->markRoutesCached($app));
        }

        // 資料庫服務已註冊，此時 Provider 的 boot 與測試 trait 尚未執行。
        $app->afterBootstrapping(RegisterProviders::class, $guard->checkDatabase(...));
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}

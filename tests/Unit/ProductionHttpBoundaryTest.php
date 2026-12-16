<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ProductionHttpBoundaryTest extends TestCase
{
    public function test_production_http_boundaries_without_resolving_the_database(): void
    {
        $root = dirname(__DIR__, 2);
        $cachePrefix = sys_get_temp_dir().DIRECTORY_SEPARATOR.'m1g-'.bin2hex(random_bytes(12));
        $process = new Process([PHP_BINARY, 'tests/Support/production-security-probe.php'], $root, [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'false',
            'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
            'APP_CONFIG_CACHE' => $cachePrefix.'-config.php',
            'APP_ROUTES_CACHE' => $cachePrefix.'-routes.php',
            'APP_SERVICES_CACHE' => $cachePrefix.'-services.php',
            'APP_PACKAGES_CACHE' => $cachePrefix.'-packages.php',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'SESSION_SECURE_COOKIE' => 'true',
            'SESSION_HTTP_ONLY' => 'true',
            'SESSION_SAME_SITE' => 'lax',
            'SESSION_DOMAIN' => '',
            'SESSION_EXPIRE_ON_CLOSE' => 'false',
            'SESSION_LIFETIME' => '120',
            'DB_CONNECTION' => 'disabled-for-security-probe',
            'DB_URL' => false,
        ]);
        try {
            $process->run();
        } finally {
            foreach (['-services.php', '-packages.php'] as $suffix) {
                if (is_file($cachePrefix.$suffix)) {
                    unlink($cachePrefix.$suffix);
                }
            }
        }

        self::assertTrue($process->isSuccessful(), '隔離程序執行失敗。'.$process->getErrorOutput());
        self::assertSame([
            'payment_route_disabled' => true,
            'payment_action_disabled' => true,
            'no_csrf_exclusions' => true,
            'missing_csrf_rejected' => true,
            'wrong_csrf_rejected' => true,
            'valid_csrf_reaches_validation' => true,
            'https_session_cookie' => true,
            'generic_500' => true,
            'no_database_access' => true,
        ], json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR));
    }
}

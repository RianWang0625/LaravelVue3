<?php

namespace Tests\Support;

use Dotenv\Dotenv;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Application;
use Illuminate\Support\Env;
use PDO;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;
use Throwable;

final class TestDatabaseGuard
{
    private const DATABASE = 'saas_ecommerce_test';

    private const USER = 'saas_test';

    private const ACCOUNT = 'saas_test@localhost';

    private const PRIVILEGES = ['ALTER', 'CREATE', 'DELETE', 'DROP', 'INDEX', 'INSERT', 'REFERENCES', 'SELECT', 'UPDATE'];

    public function checkEnvironment(Application $app, bool $usesCachedConfig): void
    {
        if (Env::get('APP_ENV') !== 'testing') {
            throw new RuntimeException('測試資料庫防護：APP_ENV 必須為 testing。');
        }

        $input = new ArgvInput;
        if ($input->getParameterOption('--env', 'testing') !== 'testing') {
            throw new RuntimeException('測試資料庫防護：--env 必須為 testing。');
        }

        if ($usesCachedConfig || $app->configurationIsCached()) {
            throw new RuntimeException('測試資料庫防護：測試禁止使用設定快取。');
        }

        if (Env::get('LARAVEL_PARALLEL_TESTING') || ! empty($_SERVER['LARAVEL_PARALLEL_TESTING'])) {
            throw new RuntimeException('測試資料庫防護：僅支援循序測試。');
        }

        // 先解析測試環境檔，避免 dotenv 的解析錯誤將原始值寫到終端機。
        $this->checkConnectionSettings($app);
    }

    public function checkDatabase(Application $app): void
    {
        if (! $app->environment('testing') || $app['config']->get('app.env') !== 'testing'
            || $app->environmentFile() !== '.env.testing') {
            throw new RuntimeException('測試資料庫防護：Laravel 必須載入 .env.testing 並使用 testing 環境。');
        }

        if ($app->configurationIsCached()) {
            throw new RuntimeException('測試資料庫防護：測試禁止使用設定快取。');
        }

        $config = $app['config'];
        $mysql = $config->get('database.connections.mysql');

        if ($config->get('database.default') !== 'mysql' || ($mysql['driver'] ?? null) !== 'mysql') {
            throw new RuntimeException('測試資料庫防護：預設連線與驅動程式必須為 mysql。');
        }

        if (($mysql['database'] ?? null) !== self::DATABASE) {
            throw new RuntimeException('測試資料庫防護：設定的資料庫必須為 saas_ecommerce_test。');
        }

        foreach ([$mysql['url'] ?? null, Env::get('DB_URL'), getenv('DB_URL'), $_ENV['DB_URL'] ?? null, $_SERVER['DB_URL'] ?? null] as $url) {
            if ($url !== null && $url !== false && $url !== '') {
                throw new RuntimeException('測試資料庫防護：禁止使用 DB_URL。');
            }
        }

        if (($mysql['username'] ?? null) !== self::USER) {
            throw new RuntimeException('測試資料庫防護：設定帳號必須為 saas_test。');
        }

        try {
            $connection = $app['db']->connection();
        } catch (Throwable) {
            throw new RuntimeException('測試資料庫防護：無法解析 MySQL 連線。');
        }

        $this->checkConnection($connection);
    }

    private function testingEnvironment(Application $app): array
    {
        try {
            return Dotenv::createArrayBacked($app->environmentPath(), '.env.testing')->load();
        } catch (Throwable) {
            throw new RuntimeException('測試資料庫防護：無法讀取有效的 .env.testing。');
        }
    }

    private function checkConnectionSettings(Application $app): void
    {
        $expected = $this->testingEnvironment($app);
        if (($expected['APP_ENV'] ?? null) !== 'testing') {
            throw new RuntimeException('測試資料庫防護：.env.testing 的 APP_ENV 必須為 testing。');
        }

        $keys = [
            'APP_ENV', 'DB_CONNECTION', 'DB_DATABASE', 'DB_HOST', 'DB_PORT',
            'DB_SOCKET', 'DB_USERNAME', 'DB_PASSWORD', 'DB_CHARSET', 'DB_COLLATION', 'MYSQL_ATTR_SSL_CA',
        ];

        foreach ($keys as $key) {
            $value = $expected[$key] ?? null;

            foreach ([getenv($key), $_ENV[$key] ?? false, $_SERVER[$key] ?? false] as $actual) {
                if ($actual !== false && $actual !== $value) {
                    throw new RuntimeException('測試資料庫防護：程序環境與 .env.testing 的連線設定不一致。');
                }
            }
        }

        if (($expected['DB_URL'] ?? '') !== '') {
            throw new RuntimeException('測試資料庫防護：禁止使用 DB_URL。');
        }
    }

    public function checkConnection(Connection $connection): void
    {
        if ($connection->getDriverName() !== 'mysql' || $connection->getDatabaseName() !== self::DATABASE
            || $connection->getConfig('username') !== self::USER) {
            throw new RuntimeException('測試資料庫防護：解析後的連線設定不符合規範。');
        }

        try {
            // 直接檢查寫入用 PDO，避免讀寫分離或查詢重試改用其他連線。
            $pdo = $connection->getPdo();
            $identity = $pdo->query('SELECT DATABASE() AS db, CURRENT_USER() AS account, @@GLOBAL.partial_revokes AS partial_revokes')
                ->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            throw new RuntimeException('測試資料庫防護：MySQL 唯讀連線預檢失敗。');
        }

        if (($identity['db'] ?? null) !== self::DATABASE) {
            throw new RuntimeException('測試資料庫防護：MySQL 實際資料庫必須為 saas_ecommerce_test。');
        }

        if (($identity['account'] ?? null) !== self::ACCOUNT) {
            throw new RuntimeException('測試資料庫防護：MySQL 實際授權帳號必須為 saas_test@localhost。');
        }

        try {
            $grants = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable) {
            throw new RuntimeException('測試資料庫防護：無法唯讀查核 MySQL 帳號權限。');
        }

        $this->checkGrants($grants, (string) $identity['partial_revokes'] === '1');
    }

    private function checkGrants(array $grants, bool $partialRevokes): void
    {
        $account = ' TO `saas_test`@`localhost`';
        $escapedSchema = 'saas\\_ecommerce\\_test';
        $allowedSchemas = $partialRevokes ? [self::DATABASE, $escapedSchema] : [$escapedSchema];
        $testPrivileges = [];

        foreach ($grants as $grant) {
            if ($grant === 'GRANT USAGE ON *.*'.$account) {
                continue;
            }

            if (preg_match('/^GRANT ([A-Z, ]+) ON `([a-z_\\\\]+)`\.\*'.preg_quote($account, '/').'$/D', $grant, $matches)
                && in_array($matches[2], $allowedSchemas, true)) {
                array_push($testPrivileges, ...explode(', ', $matches[1]));

                continue;
            }

            throw new RuntimeException('測試資料庫防護：帳號具有未核准的授權。');
        }

        sort($testPrivileges);

        if ($testPrivileges !== self::PRIVILEGES) {
            throw new RuntimeException('測試資料庫防護：測試資料庫授權必須符合所需權限清單。');
        }
    }
}

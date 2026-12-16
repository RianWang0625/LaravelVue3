<?php

namespace Tests\Unit;

use Illuminate\Config\Repository;
use Illuminate\Database\MySqlConnection;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestDatabaseGuard;
use Tests\TestCase as LaravelTestCase;

class TestDatabaseGuardTest extends TestCase
{
    public function test_wrong_environment_stops_laravel_setup_before_refresh_database(): void
    {
        $test = new class('initialize') extends LaravelTestCase
        {
            use RefreshDatabase;

            public bool $refreshReached = false;

            public function initialize(): void
            {
                $this->setUp();
            }

            public function refreshDatabase(): void
            {
                $this->refreshReached = true;
            }
        };

        $previousEnv = $_ENV['APP_ENV'] ?? null;
        $previousServer = $_SERVER['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'local';

        try {
            $test->initialize();
            self::fail('錯誤環境應在 Laravel 測試初始化時中止。');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('APP_ENV', $exception->getMessage());
            self::assertFalse($test->refreshReached);
        } finally {
            unset($_ENV['APP_ENV'], $_SERVER['APP_ENV']);
            if ($previousEnv !== null) {
                $_ENV['APP_ENV'] = $previousEnv;
            }
            if ($previousServer !== null) {
                $_SERVER['APP_ENV'] = $previousServer;
            }
        }
    }

    public function test_cached_configuration_is_rejected_before_loading_environment_file(): void
    {
        $app = new Application;
        $app->instance('config_loaded_from_cache', true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('設定快取');

        (new TestDatabaseGuard)->checkEnvironment($app, false);
    }

    #[DataProvider('invalidConfiguration')]
    public function test_invalid_configuration_stops_before_resolving_database(array $override, string $reason): void
    {
        $app = new Application;
        $app->loadEnvironmentFrom('.env.testing');
        $app->instance('env', 'testing');
        $app->instance('config_loaded_from_cache', false);
        $app->instance('config', new Repository([
            'app' => ['env' => 'testing'],
            'database' => [
                'default' => 'mysql',
                'connections' => ['mysql' => $override + [
                    'driver' => 'mysql',
                    'database' => 'saas_ecommerce_test',
                    'username' => 'saas_test',
                ]],
            ],
        ]));
        $app->bind('db', static fn () => self::fail('不應解析資料庫服務。'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($reason);

        (new TestDatabaseGuard)->checkDatabase($app);
    }

    public static function invalidConfiguration(): array
    {
        return [
            '錯誤驅動程式' => [['driver' => 'sqlite'], '驅動程式'],
            '錯誤資料庫' => [['database' => 'saas_ecommerce'], '設定的資料庫'],
            '非預期 URL' => [['url' => 'mysql://example.invalid/saas_ecommerce'], 'DB_URL'],
            '共用帳號' => [['username' => 'shared'], '設定帳號'],
        ];
    }

    #[DataProvider('serverResponses')]
    public function test_checks_mysql_identity_and_grants_without_writing(array $override, string $schema, string $reason): void
    {
        $identity = $this->createMock(PDOStatement::class);
        $identity->expects(self::once())->method('fetch')->with(PDO::FETCH_ASSOC)->willReturn($override + [
            'db' => 'saas_ecommerce_test',
            'account' => 'saas_test@localhost',
            'partial_revokes' => 0,
        ]);

        $queries = ['SELECT DATABASE() AS db, CURRENT_USER() AS account, @@GLOBAL.partial_revokes AS partial_revokes' => $identity];

        if ($schema !== '') {
            $grants = $this->createMock(PDOStatement::class);
            $grants->expects(self::once())->method('fetchAll')->with(PDO::FETCH_COLUMN)->willReturn([
                'GRANT USAGE ON *.* TO `saas_test`@`localhost`',
                'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, REFERENCES, INDEX, ALTER ON `'.$schema.'`.* TO `saas_test`@`localhost`',
            ]);
            $queries['SHOW GRANTS'] = $grants;
        }

        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::exactly(count($queries)))->method('query')
            ->willReturnCallback(static fn (string $query) => $queries[$query] ?? self::fail('預檢只能執行指定的唯讀 SQL。'));
        $pdo->expects(self::never())->method('exec');
        $pdo->expects(self::never())->method('prepare');
        $pdo->expects(self::never())->method('beginTransaction');
        $connection = new MySqlConnection($pdo, 'saas_ecommerce_test', '', ['driver' => 'mysql', 'username' => 'saas_test']);

        if ($reason !== '') {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage($reason);
        }

        (new TestDatabaseGuard)->checkConnection($connection);
    }

    public static function serverResponses(): array
    {
        return [
            '正確資料庫與最小權限' => [[], 'saas\\_ecommerce\\_test', ''],
            '實際資料庫錯誤' => [['db' => 'saas_ecommerce'], '', '實際資料庫'],
            '實際授權帳號錯誤' => [['account' => 'saas_test@%'], '', '實際授權帳號'],
            '開發資料庫授權' => [[], 'saas\\_ecommerce', '未核准的授權'],
            '未逸出萬用字元' => [[], 'saas_ecommerce_test', '未核准的授權'],
            '以字面值處理 schema' => [['partial_revokes' => 1], 'saas_ecommerce_test', ''],
        ];
    }
}

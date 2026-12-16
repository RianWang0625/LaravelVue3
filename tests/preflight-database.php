<?php

require dirname(__DIR__).'/vendor/autoload.php';

use Tests\TestCase;

try {
    (new class('createApplication') extends TestCase {})->createApplication();
    fwrite(STDOUT, "測試資料庫唯讀預檢通過。\n");
} catch (Throwable $exception) {
    $message = $exception->getMessage();
    fwrite(STDERR, (str_starts_with($message, '測試資料庫防護：')
        ? $message
        : '測試資料庫預檢啟動失敗。').PHP_EOL);
    exit(1);
}

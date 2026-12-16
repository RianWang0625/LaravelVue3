# M1-A 測試資料庫安全防護

2026-12-10（台北）。分支為 `dev/codex-development`，基準提交為 `c86984e`。M1-A 已由使用者完成驗收，M1-B 開始前已複驗真實專用帳號與授權。

## 1. 修改前的風險

- `.env.testing` 設定 testing、MySQL 及 `saas_ecommerce_test`。開發與測試共用帳號，兩個 schema 的名稱不同，帳號權限邊界仍未確認。
- 原 PHPUnit XML 強制覆蓋 `APP_ENV`、`DB_CONNECTION` 與 `DB_DATABASE`。空的 `DB_URL` 未強制覆蓋外部值。Laravel `DatabaseManager::configuration()` 會解析連線 URL，URL 可改變目標和憑證。
- Dotenv 保留既有程序環境值。外部帳號、密碼、主機或連接埠可能優先於測試環境檔。Laravel 有設定快取時會略過 dotenv，`APP_CONFIG_CACHE` 也可指向其他快取檔。
- `DatabaseConnectionTest` 只在自身測試方法內斷言連線設定，其餘測試可更早執行初始化。使用 `RefreshDatabase` 的 12 個類別為 `AdminDashboardTest`、`AdminSiteCreationTest`、`CartIsolationTest`、`CartTest`、`CheckoutTest`、`DraftShoppingRestrictionTest`、`OrderManagementTest`、`ProductOwnershipTest`、`ShopIsolationTest`、`SitePolicyTest`、`SitePublishTest`、`SiteVisibilityTest`。覆寫 `setUp()` 的現有類別皆先呼叫 `parent::setUp()`。

## 2. 實際修改

| 檔案 | 用途 |
| --- | --- |
| `tests/TestCase.php` | 所有現有 Feature 測試的共用入口。將預檢納入應用程式初始化。 |
| `tests/Support/TestDatabaseGuard.php` | 檢查環境、快取、有效連線、實際 MySQL schema、登入身份及權限。 |
| `phpunit.xml` | 以 testing 為預設，讓防護檢查外部覆寫。移除遮蔽或重複的 DB 設定，啟用 `stopOnError`。 |
| `bootstrap/app.php` | 在 Laravel 平行測試主程序的回呼之前拒絕平行模式。 |
| `tests/preflight-database.php` | 執行相同的唯讀預檢，供專用帳號配置後驗收。 |
| `tests/Unit/TestDatabaseGuardTest.php` | 用模擬 PDO、設定物件與 Laravel 生命週期探針驗證拒絕路徑。 |
| `M1A_TEST_SAFETY_REPORT.md`、`PROJECT_STATUS.md` | 記錄安全防護、實測結果與驗收狀態。 |

## 3. 防護流程

1. 啟動 Laravel 前確認 `APP_ENV=testing`、測試設定檔可解析、沒有設定快取。核對 `getenv()`、`$_ENV` 與 `$_SERVER` 的連線欄位，拒絕與測試設定檔不同的值。拒絕平行測試。
2. Laravel 載入設定後核對 testing、`.env.testing`、快取狀態、預設連線與驅動皆為 `mysql`、設定資料庫為 `saas_ecommerce_test`、禁止非空 `DB_URL`、設定帳號為 `saas_test`。
3. 取得 Laravel 寫入用 PDO，唯讀查 `SELECT DATABASE()`、`CURRENT_USER()`、`@@GLOBAL.partial_revokes`。MySQL 必須回報 `saas_ecommerce_test` 及 `saas_test@localhost`。
4. 以 `SHOW GRANTS` 檢查授權。只允許全域 `USAGE` 及測試 schema 所需權限。拒絕其他 schema、全域實權、角色授權或轉授權。核對 schema 授權中的底線是否會被當成萬用字元。
5. 條件不符或查詢失敗就拋出固定訊息，不附原始例外、URL、帳號密碼或授權清單。PHPUnit 在初始化錯誤後停止。

## 4. 執行順序證據

以下行號依本機 Laravel 13.39.0 的 `vendor/laravel/framework/src/Illuminate`：

| 位置 | 確認結果 |
| --- | --- |
| `Foundation/Testing/TestCase.php:83` 與 `Foundation/Testing/Concerns/InteractsWithTestCaseLifecycle.php:102` | `refreshApplication()` 呼叫本專案覆寫的 `createApplication()`，完成後才到第 104 行的平行回呼和第 107 行的 `setUpTraits()`。 |
| `Foundation/Console/Kernel.php:133`、`Foundation/Application.php:352` | Laravel 註冊 Provider 後派發事件。本專案在此檢查寫入用 PDO，早於下一階段 `BootProviders`。現行專案 `AppServiceProvider::register()` 為空。 |
| `Foundation/Testing/Concerns/InteractsWithTestCaseLifecycle.php:237`、`Foundation/Testing/RefreshDatabase.php:81` | 特徵初始化才呼叫 `refreshDatabase()`，其後可能在第 121 行執行 `migrate:fresh`，再開啟資料庫交易。 |
| `Testing/Concerns/RunsInParallel.php`、`Testing/Concerns/TestDatabases.php` | 平行模式可在建立測試案例之前執行程序回呼，因而在應用程式入口就拒絕該模式。本機也未安裝 ParaTest。 |

以實際 Laravel `setUp()` 加入 `RefreshDatabase` 探針。錯誤環境觸發防護例外，探針未被呼叫。PDO 模擬另外限定只可執行指定的兩條唯讀查詢，交易、`exec`、`prepare` 均不得觸及。

## 5. MySQL 專用帳號 SQL

由 MySQL 管理員在既有測試 schema 所在伺服器執行。將密碼占位值以安全管道替換，使用該帳號專用密碼。先以唯讀查詢判斷伺服器設定，再擇一執行對應的 `GRANT`。

```sql
SELECT @@GLOBAL.partial_revokes;

CREATE USER 'saas_test'@'localhost' IDENTIFIED BY '<專用密碼>';

-- partial_revokes = 0 時執行，反斜線逸出 schema 名稱的底線。
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES
ON `saas\_ecommerce\_test`.* TO 'saas_test'@'localhost';

-- partial_revokes = 1 時執行，伺服器會以字面值解讀底線。
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES
ON `saas_ecommerce_test`.* TO 'saas_test'@'localhost';
```

| 權限 | 用途 |
| --- | --- |
| `SELECT, INSERT, UPDATE, DELETE` | 查詢與資料斷言、建立情境資料、更新或移除資料、維護遷移紀錄。 |
| `CREATE, ALTER, DROP` | 建表、調整結構、移除測試表。MySQL 的 schema 級 `DROP` 也涵蓋該測試 schema 本身。 |
| `INDEX, REFERENCES` | 建立或移除索引，以及建立外鍵。 |

維持直接 schema 授權，帳號不得繼承角色或取得全域權限、`WITH GRANT OPTION`、開發庫及其他 schema 的授權。授權與查核語意見 [MySQL 8.4 的 Partial Revokes 說明](https://dev.mysql.com/doc/refman/8.4/en/partial-revokes.html) 與 [SHOW GRANTS 說明](https://dev.mysql.com/doc/refman/8.4/en/show-grants.html)。

## 6. 使用者手動設定與唯讀驗收

在 `.env.testing` 將 `DB_USERNAME` 改為 `saas_test`，並填入專用 `DB_PASSWORD`。確認 `APP_ENV=testing`、`DB_CONNECTION=mysql`、`DB_DATABASE=saas_ecommerce_test`、主機與連接埠確實指向預定的本機 MySQL，移除或留空 `DB_URL`。確認目前終端機沒有與測試檔衝突的連線覆寫，且預設或自訂的設定快取均未啟用。

用 MySQL 客戶端以 `--password` 參數提示輸入密碼。避免把密碼放入參數值、終端紀錄或報告。登入測試 schema 後執行以下唯讀 SQL。預期兩個布林值均為 1，授權只有全域 `USAGE` 和第 5 節的測試 schema 權限。`SHOW GRANTS` 不顯示密碼，且對目前帳號執行時會包含強制角色。發現額外授權即停止驗收，無須到開發庫試寫。

```sql
SELECT DATABASE() = 'saas_ecommerce_test' AS schema_ok,
       CURRENT_USER() = 'saas_test@localhost' AS account_ok;
SHOW GRANTS;
```

以 PowerShell 執行 Laravel 同路徑預檢。環境變數設定只作用於當前 PowerShell 程序。預期結束碼為 0。

```powershell
$env:Path = "C:\php84;" + $env:Path
& "C:\php84\php.exe" -v
(Get-Command php).Source
php -v
$env:APP_ENV = "testing"
& "C:\php84\php.exe" tests/preflight-database.php
$LASTEXITCODE
```

## 7. 實際驗證結果

| 檢查 | 結果 |
| --- | --- |
| 分支、工作區、工具鏈 | 分支匹配。進場已有 `AGENTS.md` 修改與三份未追蹤 M0 文件。PHP 為 `C:\php84\php.exe` 8.4.27，Composer 2.10.3 使用同一執行檔。 |
| 目前環境唯讀診斷 | Laravel 載入 `.env.testing`，實際 MySQL 8.4.11、PDO 驅動 mysql、`SELECT DATABASE()` 為 `saas_ecommerce_test`。未發現設定快取、非空 `DB_URL` 或已存在的程序級 DB 變數。登入身份不是專用帳號。 |
| 現行正式防護預檢 | 專用帳號尚未設定，啟動在解析資料庫連線前以結束碼 1 拒絕。正確 schema、專用帳號及最小權限組合的唯讀流程已用 PDO 模擬驗證。 |
| 程序覆寫 | 用獨立 PowerShell 程序驗證錯誤 `APP_ENV`、外部開發庫名稱、非預期 `DB_URL`、平行模式，四項均以結束碼 1 中止。 |
| Unit | `vendor/bin/phpunit --do-not-cache-result --testsuite Unit` 通過，13 案例、47 斷言。涵蓋錯誤設定／實際資料庫、錯誤帳號、快取、過寬 schema 授權及遷移前中止。 |
| 語法及差異 | 本次新增或修改的 5 份 PHP 通過 `php -l`，`git diff --check` 通過。 |

獨立唯讀診斷使用已存在的共用帳號，只查詢 `DATABASE()`、`VERSION()` 和 `CURRENT_USER()`。模擬的錯誤目標未連到開發庫。工作期間未執行 Feature、MySQL 帳號管理指令、資料重建或寫入。

## 8. 真實帳號驗收與範圍

使用者已建立 `saas_test`、確認 `partial_revokes=0`、按測試 schema 設定授權、成功登入，並完成 `.env.testing` 的帳號設定。使用者執行 `tests/preflight-database.php` 結束碼為 0。

M1-B 執行前重新預檢，結束碼為 0。實際伺服器為 MySQL 8.4.11，`SELECT DATABASE()` 為 `saas_ecommerce_test`，`CURRENT_USER()` 為 `saas_test@localhost`，`@@GLOBAL.partial_revokes=0`。防護的 `SHOW GRANTS` 查核只接受全域 `USAGE` 及第 5 節測試 schema 權限，已通過。

防護涵蓋 Laravel 測試啟動和 Laravel 平行測試入口。直接手動執行的 Artisan 資料庫管理命令未納入本次驗收。

## 9. M1-B 判定

使用者已確認 M1-A 並授權 M1-B。第 7 節保留帳號配置前的歷史結果，真實帳號驗收以第 8 節為準。完整測試結果見 [M1-B 基準報告](M1B_BASELINE_TEST_REPORT.md)。

## 10. Git diff 摘要

已追蹤差異包括 `bootstrap/app.php`、`phpunit.xml` 及 `tests/TestCase.php`。尚未追蹤的 M1-A 交付包括防護類別、唯讀命令、Unit 測試和本報告。原本未追蹤的 `PROJECT_STATUS.md` 增列 M1-A 狀態。進場前已存在的 `AGENTS.md` 修改與 `AUDIT_REPORT.md`、`ROADMAP.md` 保留。未執行 Git commit、push 或 merge。

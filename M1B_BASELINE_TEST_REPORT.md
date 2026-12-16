# M1-B 既有功能自動化測試基準

2026-12-10（台北）。13 個 Unit 與 93 個 Feature 案例全部通過，共 371 項斷言。前端型別檢查與暫存建置通過，Vite 仍有 Tailwind CSS 指令警告。

## 1. 測試環境與安全預檢

| 項目 | 實際結果 |
| --- | --- |
| Git | `dev/codex-development`，HEAD `c86984e`。執行前已盤點未提交的 M0／M1-A 工作。 |
| 執行環境 | `C:\php84\php.exe`，PHP 8.4.27。Laravel 13.39.0，PHPUnit 12.5.42。 |
| Laravel | `APP_ENV=testing`，載入 `.env.testing`，MySQL 預設連線。M1-A 防護確認無設定快取、連線欄位衝突或非空 `DB_URL`。 |
| MySQL 連線 | MySQL 8.4.11，`SELECT DATABASE()` 對應 `saas_ecommerce_test`，`CURRENT_USER()` 對應 `saas_test@localhost`，`@@GLOBAL.partial_revokes=0`。 |
| MySQL 授權 | 結束碼 0 的防護預檢已用 `SHOW GRANTS` 驗證，只有全域 `USAGE` 與專用測試 schema 的 `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES`。未發現其他 schema、額外全域權限、角色或轉授權。 |

執行測試的同一個 PowerShell 程序重新執行 `tests/preflight-database.php`，結束碼為 0。Unit 與 Feature 依序各執行一次。Feature 透過 M1-A 防護及框架的 `RefreshDatabase` 在專用測試 schema 初始化，未直接執行任何重建命令，也未操作開發資料庫。

## 2. Unit 與 Feature 結果

執行方式為 `C:\php84\php.exe vendor/bin/phpunit --do-not-cache-result --testsuite Unit`，再以同樣方式執行 `--testsuite Feature`。兩次均另外輸出 JUnit XML，並以 PHPUnit 測試清單核對涵蓋的案例數。

| 套件 | 預期 | 實際執行 | 斷言 | 通過 | 失敗 | 錯誤 | 跳過 | 未執行 | 結束碼 | PHPUnit 整體時間 | 命令耗時 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Unit | 13 | 13 | 47 | 13 | 0 | 0 | 0 | 0 | 0 | 0.024 秒 | 0.183 秒 |
| Feature | 93 | 93 | 324 | 93 | 0 | 0 | 0 | 0 | 0 | 15.770 秒 | 15.937 秒 |

`stopOnError` 保持啟用，兩個套件完整執行。PHPUnit 整體時間來自輸出中的 `duration_ms`。下表時間來自 JUnit 的各類別計時，首個 Feature 類別的時間包含首次資料庫初始化。

## 3. 各測試類別

| 套件 | 類別 | 通過／執行 | 斷言 | JUnit 秒數 |
| --- | --- | ---: | ---: | ---: |
| Unit | `ExampleTest` | 1／1 | 1 | 0.000527 |
| Unit | `TestDatabaseGuardTest` | 12／12 | 46 | 0.021415 |
| Feature | `AdminDashboardTest` | 5／5 | 29 | 12.955637 |
| Feature | `AdminSiteCreationTest` | 11／11 | 53 | 0.769146 |
| Feature | `CartIsolationTest` | 5／5 | 16 | 0.225615 |
| Feature | `CartTest` | 9／9 | 31 | 0.248847 |
| Feature | `CheckoutTest` | 11／11 | 62 | 0.596990 |
| Feature | `DatabaseConnectionTest` | 1／1 | 2 | 0.007837 |
| Feature | `DraftShoppingRestrictionTest` | 7／7 | 12 | 0.087657 |
| Feature | `ExampleTest` | 1／1 | 1 | 0.025416 |
| Feature | `OrderManagementTest` | 18／18 | 57 | 0.461166 |
| Feature | `ProductOwnershipTest` | 6／6 | 19 | 0.129386 |
| Feature | `ShopIsolationTest` | 2／2 | 2 | 0.040902 |
| Feature | `SitePolicyTest` | 6／6 | 20 | 0.073012 |
| Feature | `SitePublishTest` | 5／5 | 14 | 0.061368 |
| Feature | `SiteVisibilityTest` | 6／6 | 6 | 0.077161 |

所有類別的失敗、錯誤、跳過及未執行均為 0。

## 4. 失敗案例與保留證據

失敗與錯誤清單均為空，因此沒有需要逐案定位的測試方法、預期與實際差異、根本原因或優先級。沒有觀察到會阻擋本次套件的環境或測試程式問題。

PHPUnit 完整文字輸出、JUnit XML 和案例清單保存在本機 `%TEMP%\m1b-baseline-1796881524098` 下，分別為 `Unit.log`、`Feature.log`、`Unit.xml`、`Feature.xml`、`Unit-list.xml` 與 `Feature-list.xml`。報告記錄結果以供暫存檔清理後查閱。

## 5. 安全性與業務邏輯

- **安全性。** 既有跨商家商品與訂單、跨站購物車、草稿店面與購物限制、訂單成功頁的工作階段測試均通過。M0 所列訂單 props 資料範圍和公開端點限速仍待專門驗證。現況核對位置為 `app/Http/Controllers/OrderController.php:35`、`:87` 與 `routes/web.php:36`、`:186`。
- **資料庫與庫存一致性。** 既有庫存不足、扣庫存、回補、回滾及重送案例均通過。M0 所列規格刪除後取消訂單的回補疑慮仍待重現。定位在 `database/migrations/2026_11_04_061408_create_order_items_table.php:24` 的可空規格外鍵，以及 `app/Http/Controllers/OrderController.php:280` 的回補分支。

## 6. 前端回歸

Node.js 24.21.0，使用專案已安裝的本機命令。

| 指令 | 結果 | 命令耗時 |
| --- | --- | ---: |
| `node_modules/.bin/vue-tsc.cmd --noEmit` | 結束碼 0，無型別診斷。 | 5.731 秒 |
| `node_modules/.bin/vite.cmd build --outDir <暫存目錄>` | 結束碼 0，產生 `manifest.json`，Vite 回報 2.55 秒。Lightning CSS 共回報 6 則未知指令警告，含 `@theme` 3 則、`@tailwind` 1 則、`@source` 2 則。 | 6.362 秒 |

警告與 M0 同類，來源可從 `resources/css/app.css:1` 和 `vite.config.js:6` 的 CSS 建置設定追查。完整前端輸出保存在本機 `%TEMP%\m1b-baseline-1796881524098-frontend` 的 `typecheck.log`、`vite.log`，建置輸出位於同目錄下的 `build`。

## 7. 建議 M1-C 順序與待驗證範圍

本次沒有失敗案例需要修復。下列優先級用於安排尚未覆蓋的風險，實際修復依重現結果決定。

1. **P1** 先驗證規格刪除後取消的庫存回補，再驗證同時結帳、重送及未付款訂單的庫存釋放。依實測結果補回歸案例與修復。
2. **P1** 驗證訂單 props 欄位、登入與公開結帳限速，以及跨租戶未覆蓋的資源動作。依實測結果限縮輸出或補足授權及限速。
3. **P2** 定位 Tailwind 建置警告並以瀏覽器驗證樣式、圖片、行動版與購物／後台操作。

真實金流及退款、真實物流、部署環境設定、瀏覽器互動、圖片和版型視覺、真正並發及完整角色／資源矩陣仍未驗證。此次的成功結果涵蓋現有自動化案例。

## 8. Git 工作區變更

執行前已存在 `AGENTS.md`、`bootstrap/app.php`、`phpunit.xml`、`tests/TestCase.php` 的未提交修改，以及未追蹤的 M0 文件、M1-A 報告、防護程式、Unit 測試及預檢入口。本次新增本報告，並更新 `M1A_TEST_SAFETY_REPORT.md` 與 `PROJECT_STATUS.md`。測試和建置的紀錄位於暫存目錄。環境檔、業務程式、測試預期與安全防護均未修改。

# M0 LaravelVue3 接手與完整稽核

**日期** 2026-12-10，Asia/Taipei  
**基準** `dev/codex-development`，`c86984e`，存在 `origin`。開始時已有 `AGENTS.md` 的本機修改。  
**結論** 單店電商的網站、商品、購物車和訂單流程已有程式骨架與 Feature 案例。正式付款缺少實作，Fashion 尚未建立，多租戶的授權及訂單庫存仍需實測。M0 的通過項目為工具鏈、靜態檢查、路由登錄、唯讀 MySQL 查核及範例 Unit 測試。

## 1. 專案架構

| 範圍 | 掃描結果 |
| --- | --- |
| HTTP | `public/index.php` 啟動 Laravel，`bootstrap/app.php` 註冊 `routes/web.php`、`routes/console.php`、健康檢查與 Inertia middleware。業務請求為 Web 路由。 |
| 程式責任 | `app/Http/Controllers` 管理身分、平台、網站、商品規格、店面、購物車、結帳、訂單。驗證、查詢、交易與畫面資料轉換多直接放在 Controller。 |
| 資料與權限 | `app/Models` 有 User、Site、Product、ProductVariant、Order、OrderItem。唯一現有 Policy 為 `app/Policies/SitePolicy.php`。 |
| 前端 | `resources/views/app.blade.php` 提供 Inertia 根頁，`resources/js/app.ts` 以 eager glob 載入 `Pages/**/*.vue`。`ShopTemplates` 存放店面模板；頁面目前以自身的 scoped CSS 和 Inertia 表單組成。未見專用共享元件、版型或共用型別目錄。 |
| 資料庫與測試 | `database/migrations` 有 13 份遷移；另有 UserFactory、DatabaseSeeder 與本機 SQLite 檔。實際讀取的兩個環境皆為 MySQL。 `tests/Feature` 和 `tests/Unit` 由 `phpunit.xml` 定義。 |
| 工作區 | 盤點了原始碼、設定、公開入口、遷移、測試、版本檔及根目錄文件。 `README.md` 偏 Laravel 預設說明，`CLAUDE.md` 為 Bootstrap 指引，`SaaS_Architecture_Source.txt` 為程式彙整文字；功能以現行入口為準。 `vendor`、`node_modules`、本機日誌和建置輸出視為相依或執行產物。未見版控內 `.github` 工作流，GitHub 遠端狀態未查核。 |

## 2. 版本及實際檢查

| 項目 | 實際結果 |
| --- | --- |
| PHP／Composer | `C:\php84\php.exe` 和調整工作階段 PATH 後的 `php -v` 均為 8.4.27，Composer 2.10.3 同樣使用該執行檔。已載入 PDO、`pdo_mysql` 與 mbstring。 `composer check-platform-reqs` 通過。 |
| Laravel／測試 | Laravel 13.39.0，Inertia Laravel 3.5.2，PHPUnit 12.5.42。 `composer.json` 的 PHP 欄位為 `^8.3`，與專案工作環境要求 8.4.1 以上有落差，M0 保留原值。鎖檔未見 Laravel Boost，文件稽核未安裝。 |
| Node／前端 | Node 24.21.0、npm 11.19.0、Vue 3.5.44、Inertia Vue 3.9.1、TypeScript 5.9.3、vue-tsc 3.3.13、Vite 8.3.5、Tailwind 4.3.3。 `npm ls --depth=0` 顯示可選的 `@laravel/multiplex` 未安裝。 |
| PHP 語法／路由 | `php -l` 檢查 app、bootstrap、config、database、routes、tests 共 67 份 PHP，0 失敗。Artisan 路由清單列出 35 條應用路由，包含本機模擬付款。 |
| 前端型別／建置 | `vue-tsc --noEmit` 結束碼 0。Vite 以系統暫存目錄作為輸出，結束碼 0，產生 manifest。Lightning CSS 對 `@theme`、`@tailwind`、`@source` 發出未識別指令警告。工作區已有 `public/build/manifest.json`、`public/hot` 及 `public/storage`，實際瀏覽器資產與圖片可用性尚待驗證。 |
| MySQL | 開發跟測試皆回報 MySQL 8.4.11。兩者各 14 張資料表，包括 `migrations`；各有 13 筆遷移紀錄，與現行檔名集合相同，遺漏及額外紀錄均為 0。比較 `information_schema` 的 116 筆欄位型別／可空性中繼資料、40 筆索引欄位中繼資料及 7 筆外鍵規則，結果一致。 |
| Git | Git 2.56.0.windows.1。只執行唯讀盤點及差異檢查。 |

## 3. 資料庫結構

以下欄位依 `database/migrations/` 彙整。除表內另述，主要業務表包含 `id` 及建立／更新時間。

| 資料表 | 欄位與關聯 |
| --- | --- |
| `users` | `name`、唯一 `email`、`email_verified_at`、`password`、`remember_token`、`role`（字串，預設 `buyer`）。User 對 Site 一對多。角色由 Model 判斷，未見 DB enum/check 約束。 |
| `sites` | `owner_user_id` 外鍵連到 User，限制刪除仍有站點的使用者。`name`、唯一 `slug`、`site_type`、`status`、可空且唯一 `domain`、可空 JSON `settings`。 |
| `products` | `site_id`、`name`、可空 `description`、`price` decimal(10,2)、無號 `stock`、可空 `image`、`is_active`。站點刪除會級聯刪除商品，但站點若仍有訂單受外鍵限制。 |
| `product_variants` | `product_id`、可空 `sku`、JSON `options`、`price` decimal(10,2)、無號 `stock`、`is_active`。商品刪除級聯規格；`(product_id, sku)` 唯一。規格選項組合的重複由 Controller 檢查。 |
| `orders` | `site_id`（有訂單時限制刪除站點）、唯一 `order_number`、`customer_name/phone/email`、`recipient_name/phone`、`shipping_address/method/company`、`tracking_number`、`shipped_at`、`customer_note`、`subtotal/shipping_fee/discount_amount/total` decimal(12,2)、`payment_method/status`、`order_status`、唯一 `access_token`、可空且唯一 `checkout_token`。索引為 `(site_id, order_status)` 與 `(site_id, created_at)`。未見買家帳號外鍵。 |
| `order_items` | `order_id` 外鍵級聯，`product_id` 與 `product_variant_id` 刪除時設空。保存 `product_name`、JSON `variant_options`、`unit_price`、`quantity`、`subtotal` 快照。 |
| 框架資料表 | `password_reset_tokens` 以 email 為主鍵保存 token 與時間；`sessions` 以 id 保存工作階段、使用者索引及活動時間；`cache`、`cache_locks` 保存鍵值、鎖與期限；`jobs`、`job_batches`、`failed_jobs` 保存佇列、批次與錯誤；`migrations` 記錄遷移批次。 |

角色遷移 `2026_11_11_014722_add_role_to_users_table.php` 實際加欄；`2026_11_11_015806_ensure_role_column_on_users_table.php` 以空操作保留歷史。購物車儲存在 Session，現行遷移沒有購物車、付款事件、出貨明細或模板專表。

## 4. 路由、功能與權限

路由定義見 `routes/web.php`。下表 Controller 相對於 `app/Http/Controllers/`，Vue 頁面相對於 `resources/js/Pages/`。

| 方法與路徑 | Controller／頁面 | 管控及用途 |
| --- | --- | --- |
| GET `/`、GET `/up` | `Home.vue`、Laravel 健康路由 | 公開，首頁目前為 Vue 計數範例；健康路由由 Bootstrap 註冊。 |
| GET／POST `/register`、GET／POST `/login`、POST `/logout` | `Auth/RegisteredUserController.php`、`Auth/AuthenticatedSessionController.php`、`Auth/*.vue` | 註冊與登入為訪客路由、登出需登入，登入會重建 Session ID。公開註冊不接收角色。 |
| GET／POST `/sites`、GET `/sites/create`、PATCH `/sites/{site}/publish` | `SiteController.php`、`Sites/{Index,Create}.vue` | 登入與 Policy。商家建立自有站、列表限本人、只可發布自己的草稿。管理員可替有效商家建立站，平台全站列表另設。 |
| GET `/admin`、GET `/admin/sites` | `Admin/DashboardController.php`、`Admin/SiteController.php`、`Admin/{Dashboard,Sites/Index}.vue` | 路由要求登入，Controller 再判斷管理員。統計商家與站點，網站列表可搜尋及分頁。 |
| GET／POST `/products`、PUT／DELETE `/products/{product}` | `ProductController.php`、`Products/Index.vue` | Gate 核對角色後依網站擁有者限制商品，管理價格、庫存、上架與單圖。 |
| POST `/products/{product}/variants`、PUT／DELETE `/products/{product}/variants/{variant}` | `ProductVariantController.php`、`Products/Index.vue` | 先核對商品所在站點擁有者，修改／刪除再核對規格屬於商品。 |
| GET `/shop/{site}`、GET `/shop/{site}/products/{product}` | `ShopController.php`、`Shop/{Index,Show}.vue` | 已發布站公開，草稿限站主商家，商品須屬同站且啟用，規格只回傳啟用項。 |
| GET／POST `/shop/{site}/cart`、PUT／DELETE `/shop/{site}/cart/{key}` | `CartController.php`、`Shop/Cart.vue` | `EnsureSitePublished` 統一擋草稿，購物車依站點拆 Session key並核對商品、規格及庫存。 |
| GET／POST `/shop/{site}/checkout`、GET `/shop/{site}/orders/{order}/success` | `CheckoutController.php`、`Shop/{Checkout,OrderSuccess}.vue` | 必須已發布，結帳依站點 Session 及 token 校驗。成功頁要求同站且為該 Session 最近的該站訂單。 |
| GET `/seller/orders`、GET `/seller/orders/{order}`、PATCH `/seller/orders/{order}/{動作}` | `OrderController.php`、`Orders/{Index,Show}.vue` | 角色與站主限定，具 `process`、`ship`、`complete`、`cancel`。 `simulate-payment` 在 local/testing 登記並由 Controller 再核對環境。 |

隔離採同資料庫、以 `site_id` 與 `owner_user_id` 作查詢條件。 `SitePolicy` 只允許 seller/admin 進入列表及建立，個別操作限定 seller 擁有者。 `HandleInertiaRequests` 將根視圖設為 `app`，共用 props 沿用框架預設。尚未建立全域 tenant scope 或統一資源 Policy，內部主鍵繫結後仍仰賴各 Controller 的關聯檢查。站點 `slug` 和 `domain` 已入 schema，公開店面目前由 `{site}` 主鍵路由解析。

## 5. 已完成功能、部分完成功能與未驗證範圍

- **已完成並通過 M0 檢查**：PHP／Composer 啟動、Laravel 路由登錄、前端型別檢查、Vite 產物生成、MySQL 有效連線與環境 schema 分離、範例 Unit 測試。業務功能的完成度另依端到端驗證判定。
- **已有實作且待業務驗證**：帳號基本流程，管理員儀表板與建立草稿站，商家建立／發布、商品單圖及規格 CRUD，單店瀏覽和工作階段購物車。訂單結帳會在交易內重新查詢商品及規格、依伺服器價格計算金額、保存快照並扣庫存；使用 checkout token 與唯一索引處理重送。運費固定 60，配送為宅配。商家可將訂單處理、人工登記物流與單號、完成或取消未付款訂單，取消與回補由交易保護。出貨要求已付款且處理中。
- **Default 部分完成**：`Shop/Index.vue` 的模板登錄表只有 Default，`resources/js/ShopTemplates/Default/Home.vue` 具商品格與響應式首頁。 `ShopController` 傳遞 `template_key`、`design_mode` 與 theme 雛形，尚未形成可操作的主題設定或跨頁套用。商品詳細、購物車、結帳和成功頁共用 `Pages/Shop` 元件。沒有商家編輯模板原始碼的路由。
- **Fashion 尚未完成**：前端模板目錄只有 Default，沒有 Fashion 元件、選擇入口或測試。未知模板鍵回退至 Default。
- **尚未完成**：正式付款及回呼、退款、實際物流商串接、買家歷史訂單、跨商家合併結帳、商家邀請／開通、站點停用與自訂網域解析。現行人工出貨及結帳機制具備單站邊界。
- **尚未驗證**：所有業務 Feature 執行結果、瀏覽器購物及後台流程、商品圖片顯示、模板視覺與行動版、同時結帳或互斥操作、正式環境的路由／資產／Session／資料庫帳號權限。

## 6. 測試覆蓋與資料庫隔離

從原始碼及 PHPUnit 測試清單盤點出 14 個 Feature 類別、93 個案例，另有 1 個 Unit 案例。案例數代表測試意圖，無業務覆蓋率百分比。

| 類別（`tests/Feature`） | 案例 | 涵蓋 |
| --- | ---: | --- |
| `AdminDashboardTest`、`AdminSiteCreationTest` | 16 | 管理員與非管理員存取、統計、指定合法賣家、站主發布。 |
| `SitePolicyTest`、`SitePublishTest`、`SiteVisibilityTest`、`DraftShoppingRestrictionTest` | 24 | 角色與站主權限、發布與公開／草稿預覽、草稿禁止交易。 |
| `ProductOwnershipTest`、`ShopIsolationTest` | 8 | 跨站商品／規格操作、買家阻擋、未啟用商品不可瀏覽。 |
| `CartTest`、`CartIsolationTest` | 14 | 加入、累計、數量、移除、庫存、跨站及錯配規格。 |
| `CheckoutTest` | 11 | 建單扣庫存、空車、庫存不足、篡改價錢、token、重複提交、回滾與成功頁。 |
| `OrderManagementTest` | 18 | 跨租戶限制、流程狀態、未付款不能出貨、取消回補及重複取消、成功頁與 Session。 |
| `DatabaseConnectionTest`、`ExampleTest` | 2 | Laravel 連線設定名稱斷言及首頁 HTTP smoke。 |

純 Unit 的 `tests/Unit/ExampleTest.php` 在停用 PHPUnit 設定、停用結果快取的模式下通過，1 測試、1 斷言。未執行 Feature。缺少管理員網站搜尋、登入限制、商品圖片上傳樂觀／異常路徑、刪除歷史規格後回補、全停用規格、真正並發及瀏覽器模板測試。

`phpunit.xml` 強制 `APP_ENV=testing`、MySQL 與專用測試 schema，設定陣列 Session／Cache 及同步 Queue。稽核以 Laravel 在開發與 testing 環境啟動後執行 `SELECT DATABASE()`、`VERSION()` 及中繼資料查詢，確認開發連線與測試 schema 不同，且測試實際 schema 符合 PHPUnit 設定目標。兩份環境檔的主機、連接埠與使用者設定相同；當時未發現設定快取、非空 `DB_URL` 或程序級 DB 變數。資料庫權限範圍未查核。 `DB_URL` 在 PHPUnit XML 的空值未強制覆蓋外部值，仍有環境漂移風險。

12 個 Feature 類別使用 `RefreshDatabase`。已查閱 Laravel 本機框架原始碼，首次初始化會呼叫 `migrate:fresh`。目前的 `DatabaseConnectionTest` 檢查連線設定名稱，本身無法在其他測試初始化之前保證互相隔離。依 M0 限制保留既有資料庫，未觸發該套件。

## 7. 安全性、Bug 與技術風險

| 優先 | 發現、影響與證據 |
| --- | --- |
| 高 | **規格失聯後可能回補錯誤庫存。** `order_items.product_variant_id` 刪除後設空。`OrderController::cancel` 以非空規格 ID 決定回補規格，空值會回補商品，可能把原本扣自規格的數量加到商品；若商品也已刪除則取消被拒絕。見訂單明細遷移、`ProductVariantController::destroy`、`OrderController::cancel`。 |
| 高 | **未付款訂單扣庫存且缺少逾期釋放。** 公開結帳建立 pending 訂單即扣量，現有回補仰賴商家取消，未見自動到期。公開登入及結帳路由未配置專用限速，可能造成登入嘗試或庫存占用。見 `routes/web.php`、`CheckoutController::store`、`OrderController::cancel`。 |
| 高 | **測試拆 schema，帳號仍相同。** 若權限跨 schema 或 `DB_URL`、快取引入錯誤目標，`RefreshDatabase` 有重建錯誤資料庫的風險。見 `phpunit.xml`、`config/database.php`、`tests/TestCase.php`。 |
| 中 | **訂單 props 帶出過多資料。** 商家列表及詳情序列化完整 Order，Model 未隱藏 `access_token` 與 `checkout_token`，列表也可包含完整聯絡／地址資料。當前商家入口有所有權限制，仍應採必要欄位投影。見 `OrderController::{index,show}`、`app/Models/Order.php`。 |
| 中 | **隔離規則分散。** 商品、規格、訂單共用 Site Gate 進門並各自核對擁有者；訂單多數交易在鎖列前先作授權。如果日後新增站主轉移，這些交易要把歸屬核對帶入可原子化的寫入邊界。公開磁碟圖片可透過直接資產路徑提供，草稿頁的存取限制不會延伸到這些檔案。見 `app/Policies/SitePolicy.php`、`ProductController.php`、`OrderController.php`、`config/filesystems.php`。 |
| 中 | **店面、購物車和結帳可能顯示不同結果。** 店面僅載入啟用規格，全停用時 Vue 可能以無規格商品顯示原價與庫存，加入購物車卻被拒。購物車畫面會略過失效品或顯示修剪數量，但不更新 Session；結帳讀到原數量而可能拒絕。見 `ShopController.php`、`Pages/Shop/Show.vue`、`ShopTemplates/Default/Home.vue`、`CartController::index`、`CheckoutController::getCartItems`。 |
| 中 | **結帳冪等及購物車並發有待驗證。** 同 token 的並發請求可能在唯一鍵檢查前因前一筆已扣庫存而走驗證錯誤；結帳 GET 每次覆蓋同站 token，多分頁可使前頁失效。購物車採 Session 讀、改、寫，路由未顯式配置 Session blocking，需驗證同時改車或送單時的資料更新。見 `CheckoutController.php`、`CartController.php`、`routes/web.php`。 |
| 中 | **規格組合只有應用層查重。** 同時新增相同 options 且 SKU 不同或皆空時，資料庫的商品＋SKU 唯一約束不保護 options 組合。見 `ProductVariantController::checkDuplicate` 及規格欄位遷移。 |
| 中 | **正式履約依賴尚未存在。** 目前只有 local/testing 模擬付款能把款項改為 paid，出貨要求 paid。正式流程需先接通付款或定義允許的人工收款流程。見 `CheckoutController.php`、`OrderController.php`。 |
| 中 | **資產接線與建置警告。** `resources/js/app.js` 是舊入口且匯入目前缺少的 `./bootstrap`，實際使用 `app.ts`。`vite.config.js` 同時列 CSS 與 TS 入口，但 Blade 只載 TS，TS 本身未匯入 CSS，Tailwind 插件也未掛入 Vite。現有 `public/hot` 可能使瀏覽器改讀開發伺服器。見 `resources/views/app.blade.php`、`resources/js/app.ts`、`resources/css/app.css`。 |
| 低 | **店面及商品列表缺少分頁、金額規則分散。** `ShopController::index` 與 `ProductController::index` 會讀取整份清單。購物車浮點逐列取整、結帳轉分後計算，固定運費在結帳畫面與寫入流程分開定義。待確認資料量、幣別與精度情境。 |

上述風險來自程式與設定查核。除工具鏈、資料庫與純 Unit 的結果外，沒有用運行中的店面請求或資料變更重現。

## 8. 建議下一步與交付

先依 [ROADMAP.md](ROADMAP.md) 確認測試環境、角色與租戶驗收範圍，再排庫存／商品生命週期與正式結帳履約。模板可在共用契約與購物流程穩定後完成；M1 起點需使用者確認。

本次交付 [AGENTS.md](AGENTS.md)、[PROJECT_STATUS.md](PROJECT_STATUS.md)、[ROADMAP.md](ROADMAP.md) 與本報告。資料庫檢查僅讀取 schema 及遷移中繼資料；套件、環境檔、業務程式與既有資料庫皆未變更。

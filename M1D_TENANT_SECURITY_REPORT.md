# M1-D 多租戶權限補強與安全驗證

2026-12-10（台北）。補上 14 個 Feature 案例、163 項斷言。原始業務程式通過全部新增案例，未重現跨商家寫入或讀取漏洞。圖片直接網址的存取風險保留待決。

## 1. 開發前基準與資料庫安全

- M0、M1-A、M1-B 已驗收。M1-B 為 Unit 13、Feature 93，合計 106 案例及 371 項斷言。M1-C 因沒有既有失敗案例而跳過。
- 分支 `dev/codex-development`，基準 `c86984e`，使用 `C:\php84\php.exe` 8.4.27。開發前已盤點 M0 至 M1-B 未提交文件及 M1-A 防護程式。
- 開發前、首次新增案例執行前及完整回歸前，M1-A 唯讀預檢均通過。預檢確認 testing、MySQL、`saas_ecommerce_test`、`saas_test@localhost` 與專用 schema 最小權限。本次只透過受防護的 `RefreshDatabase` 使用測試資料庫。

## 2. 授權稽核

完整角色與資源矩陣見 [TENANT_PERMISSION_MATRIX.md](TENANT_PERMISSION_MATRIX.md)。

| 入口 | 伺服器端授權與資料範圍 |
| --- | --- |
| 平台及網站 | `routes/web.php` 保護管理路由。平台 Controller 檢查 `isAdmin()`；商家列表限制登入者名下網站；發布由 `SitePolicy::update()` 檢查 Seller、站主及 Controller 檢查草稿狀態。 |
| 商品、規格、圖片管理 | `ProductController` 先套角色 Gate 並依 `sites.owner_user_id` 查站，圖片處理在所有權查核後。新增商品透過網站關聯，更新以驗證欄位白名單寫入。 `ProductVariantController` 另核對規格與路由商品的關聯。 |
| 商家訂單 | `OrderController` 以角色 Gate 及網站所有權限定列表與詳情。搜尋和 `site_id` 疊加在現有範圍上。各狀態寫入先檢查所有權，再由交易及狀態規則處理。模擬付款受路由登記及 Controller 的 local/testing 條件共同限制。 |
| 公開店面、購物與成功頁 | `ShopController` 限制草稿預覽、商品網站歸屬及上架狀態。`EnsureSitePublished` 檢查購物相關路由的發布狀態。`CartController` 與 `CheckoutController` 以站點隔離 Session，結帳再查商品、規格與庫存。成功頁同時核對路由網站及該 Session 的最近訂單。 |
| 模型、繫結與前端 | 查核 `User`、`Site`、`Product`、`ProductVariant`、`Order`、`OrderItem` 的關聯及可批次寫入欄位。專案使用主鍵隱式繫結，各 Controller 執行父子與租戶檢查。`HandleInertiaRequests` 無額外授權功能。已核對 `Sites/Create.vue`、`Products/Index.vue`、`Orders/Index.vue`、`Orders/Show.vue`、店面購物頁使用的識別欄位。 |

## 3. 覆蓋範圍與新增測試

既有 Feature 已覆蓋跨商家商品與規格的修改、刪除，跨商家網站發布，訂單詳情、處理及出貨，Buyer 呼叫商品、規格、網站與訂單管理路由，Guest 存取儀表板與發布路由，以及跨網站購物車、跨 Session／網站成功頁、草稿路由、未上架商品詳情等情境。保留這些案例及原有預期。

新增 `tests/Feature/TenantAuthorizationTest.php`，覆蓋以下缺口。被拒絕的資料庫寫入另外檢查相關資料列及狀態。允許的商品更新案例則驗證多餘歸屬欄位不影響合法更新，也無法轉移資源。

| 測試方法 | 驗證內容 | 案例 |
| --- | --- | ---: |
| `test_seller_catalog_only_includes_owned_sites_products_and_variants` | 商家商品管理頁的 Inertia props 只含自有資料。 | 1 |
| `test_seller_cannot_create_products_or_variants_in_another_tenant` | 外站商品與規格新增請求被拒，資料列維持原狀。 | 1 |
| `test_updates_cannot_reassign_product_or_variant_through_payload` | 商品、規格合法更新忽略額外的網站、擁有者及商品歸屬欄位。 | 1 |
| `test_product_parent_binding_rejects_mismatched_variants` | 本站其他商品及外租戶商品的規格都無法搭配自有商品 ID 修改或刪除。 | 1 |
| `test_order_filters_cannot_widen_seller_scope` | 搜尋相同收件人及直接提供外站 ID 仍受租戶限制。 | 1 |
| `test_seller_cannot_perform_additional_order_actions_in_another_tenant` | 跨商家完成、取消、模擬付款皆被拒，訂單與庫存維持原狀。 | 3 |
| `test_guest_is_redirected_from_commerce_management_routes` | 未登入者無法進入商品或訂單管理，刪除及處理請求未改資料。 | 1 |
| `test_platform_site_listing_and_search_are_admin_only` | Guest、Buyer 和 Seller 無法存取平台網站搜尋。Admin 可依擁有者電郵或網站 slug 搜尋兩家資料，包括草稿。 | 1 |
| `test_platform_admin_cannot_use_merchant_routes_to_modify_seller_resources` | Admin 不會因平台身份取得其他商家商品刪除、訂單詳情或模擬付款權限。 | 1 |
| `test_cross_tenant_image_replacement_and_deletion_leave_original_file_intact` | 跨租戶更新或刪除遭拒，資料列與模擬磁碟原始檔完整。 | 1 |
| `test_cross_site_cart_delete_does_not_touch_either_cart` | 跨站刪除購物車項目無效果。現有 API 對不存在的購物車項目維持冪等重新導向。 | 1 |
| `test_public_catalog_excludes_inactive_products_and_variants` | 公開列表排除下架商品，列表與詳情都排除下架規格。 | 1 |

## 4. 修改前後、發現與回歸

新增案例第一次執行時，所有既有業務程式保持進場狀態，14／14 通過、163 項斷言，耗時 1.932 秒。未發現須以業務程式修正的問題，未改動 Controller、Policy、Model 或前端。完整回歸再次通過同一批新增案例。

| 檢查 | 結果 |
| --- | --- |
| Unit | 13／13 通過，47 項斷言，0.026 秒。 |
| Feature | 107／107 通過，487 項斷言，2.989 秒。 |
| 合計 | 120／120 通過，534 項斷言。失敗、錯誤、跳過、未執行皆為 0。保留既有 106 個案例。 |
| PHP 語法 | `app`、`bootstrap`、`config`、`database`、`routes`、`tests` 中 71 份 PHP 通過。 |
| TypeScript | 本機 `vue-tsc --noEmit` 通過。 |
| Vite | 使用暫存目錄輸出，結束碼 0，產生 manifest，有 6 則既有 Tailwind 指令警告。 |
| Git | `git diff --check` 通過。 |

完整 PHPUnit 預先測試與回歸 JUnit XML、型別檢查及建置輸出留在本機 `%TEMP%\m1d-1796883828361`。

## 5. 商品圖片直接存取

`ProductController.php:55`、`:103` 的圖片上傳使用 `public` 磁碟。 `config/filesystems.php:41` 將該磁碟映射至 `storage/app/public`，本機 `public/storage` 為指向該目錄的 Junction。 `Products/Index.vue:55`、`Shop/Show.vue:103` 及 `ShopTemplates/Default/Home.vue:54` 直接產生 `/storage/` 圖片網址。

| 情境 | 現況 |
| --- | --- |
| 已發布網站的上架商品 | 店面會提供圖片網址，公開瀏覽符合目前流程。 |
| 草稿網站 | 店面只允許站主預覽。知道靜態圖片網址時，如果 Web 伺服器公開映射目錄，直接讀取不會經過草稿授權。 |
| 下架商品 | 商品從公開頁消失，檔案仍留在公開磁碟，已知網址可能繼續有效。 |
| 商家管理頁 | Inertia 商品資料限站主。頁內的圖片仍使用同一公開 URL。新增測試驗證外租戶無法替換或刪除原檔。 |

此處以原始碼、磁碟設定與本機 Junction 查核，未請求部署環境的既有圖片。若確認草稿及下架圖片應視為私有，方案是把新上傳檔案置於私有儲存，改用依網站發布與商品上架狀態或站主身份授權的圖片端點。規劃既有公開網址的切換與快取失效後，再決定是否遷移，並驗證管理端、公開店面及下架後的存取。本次未重新配置、移動或刪除既有圖片。

## 6. 尚未驗證與技術債

- 權限待定：原商家升為 Admin 後保留具名網站、平台跨租戶代管、重新指派站主。若將來新增可併發的站主轉移流程，須補驗證角色及站主歸屬變更與訂單交易的時間差。
- 尚未實測：部署環境對靜態路徑的公開行為、正式環境模擬付款入口的路由與快取部署結果、多個真實瀏覽器的 Session、管理端的瀏覽器互動。
- M1-E：商家訂單敏感 Token 和個資輸出。M1-F：登入及結帳限速。
- M2：刪除規格與庫存回補。M3：未付款逾期、庫存釋放、正式金流及物流。
- Default／Fashion 模板、Tailwind 建置警告及其他架構重構仍待後續里程碑。

## 7. Git 差異與驗收建議

新增測試 `tests/Feature/TenantAuthorizationTest.php`、本報告及 `TENANT_PERMISSION_MATRIX.md`；更新 `PROJECT_STATUS.md`、`ROADMAP.md`。進場前的 M0 至 M1-B 文件及安全防護變更維持原狀。

建議依 120 案例的回歸結果驗收 M1-D，並將圖片可見性及 Admin 保有本站時的權限列為待決項目。M1-E 尚未開始。

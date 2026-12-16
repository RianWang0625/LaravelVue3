# M1-E 訂單敏感資料與個資保護

2026-12-10（台北）。商家列表及詳情已改為依畫面用途輸出欄位。結帳頁保留供同站、同 Session 使用的結帳 Token。完整回歸 126／126 通過，共 619 項斷言。

## 1. 開發前基準

M0、M1-A、M1-B、M1-D 已驗收，M1-C 因無失敗案例而跳過。M1-D 基準為 Unit 13、Feature 107，共 120 案例及 534 項斷言。開發分支為 `dev/codex-development`，使用 `C:\php84\php.exe` 8.4.27。開發前、修改前測試前及完整回歸前的 M1-A 唯讀預檢均通過，驗證對象為 `saas_test@localhost` 及 `saas_ecommerce_test`。

## 2. 輸出入口與欄位對照

| 入口 | 修改前 | 修改後與用途 |
| --- | --- | --- |
| 商家訂單列表。初次 HTML 的 Inertia 頁面資料及 Inertia JSON | 完整 Order 屬性、網站 ID／名稱及明細筆數。包含兩種 Token、客戶及收件人的聯絡資料、配送地址、備註和未使用的履約欄位。畫面直接顯示完整訂購人電話。 | 訂單 ID／編號、客戶姓名、總額、付款與訂單狀態、建立時間、網站 ID／名稱。姓名用於辨識訂單，屬個資。訂單 ID 用於詳情連結。搜尋、網站篩選、分頁皆保留。 |
| 商家訂單詳情。初次 HTML 及 Inertia JSON | 完整 Order、網站 ID／名稱及完整 OrderItem 屬性，包含 Token、內部外鍵、未使用的付款方式及時間戳。 | 保留訂單 ID／編號、網站 ID／名稱、建立時間、付款／訂單狀態、小計、運費、折扣及總額。保留聯繫及出貨所需的訂購人姓名／電話／Email、收件人姓名／電話、配送地址／方式、物流公司／單號、配送備註。明細只含行 ID、商品名稱、規格、單價、數量及小計。 |
| 買家結帳頁 | 網站 ID／名稱、購物車明細（含商品與規格 ID）、金額及 `checkoutToken`。客戶表單初始為空。 | 明細只提供商品名稱、規格、單價、數量及小計。保留站點、總額、運費及 `checkoutToken` 供目前買家的 Inertia 表單提交。 |
| 買家訂單成功頁 | 網站 ID／名稱、訂單 ID／編號、小計、運費、總額、付款／訂單狀態及逐項摘要。 | 保持既有同站、已發布且同 Session 最近訂單的限制。摘要無 Token、聯絡／配送個資或完整關聯物件。 |
| 商家操作、結帳重新導向 | 商家操作回到原頁並附狀態訊息。結帳成功或重送回成功頁，路由帶網站與訂單 ID。 | 維持原導航；後續頁面使用精簡欄位。驗證失敗時 `checkout_token` 不再暫存於舊輸入。 |
| Inertia shared props、JSON 及錯誤 | `HandleInertiaRequests` 沿用框架共享驗證錯誤；無共用訂單或客戶物件。未發現另外回傳 Order 的訂單 JSON 路由。 | HTML 與 Inertia JSON 共用 Controller 的欄位限制。正常 JSON 驗證錯誤只帶錯誤欄位及訊息。測試確認跨 Session／租戶的 404 不回傳訂單物件或測試個資。 |

列表搜尋可繼續比對資料庫中的電話與收件人。使用者主動輸入的搜尋字串仍用於篩選表單與分頁網址，和伺服器序列化訂單個資屬不同路徑。

## 3. Token 用途與保留

- `access_token` 在建單時由後端產生並儲存。未找到現行前端或公開路由以該欄位授權，成功頁依站點及 Session 判斷。保留既有值，從 Model 的預設序列化隱藏。
- `checkout_token` 維持既有結帳冪等行為。已發布網站的結帳頁由伺服器產生 Token，存於該 Session 的站點專屬鍵並透過 `checkoutToken` 提供表單。提交時與該站 Session 值比對，以 Token 及網站辨識既有訂單，保留唯一性約束及原有重送流程。訂單的 Model 序列化、商家頁與成功頁無須提供此欄位。

## 4. 實際重現與修復

| 問題 | 修復位置 |
| --- | --- |
| 商家列表的 HTML 與 Inertia JSON 含兩種 Token 及不必要的完整個資。 | `app/Http/Controllers/OrderController.php:50` 只查詢列表欄位及必要網站關聯；不輸出僅供連接關聯的網站外鍵。 `resources/js/Pages/Orders/Index.vue` 移除完整電話顯示及多餘型別，搜尋欄保留。 |
| 商家詳情 Inertia JSON 含 Token，完整明細含未使用欄位。 | `app/Models/Order.php:11` 隱藏兩種 Token，`app/Http/Controllers/OrderController.php:97` 另外使用訂單及明細白名單。 `resources/js/Pages/Orders/Show.vue` 移除未用型別。 |
| 結帳 JSON 的明細暴露未使用的商品及規格 ID。 | `app/Http/Controllers/CheckoutController.php:158` 明列顯示用欄位並同步更新 `resources/js/Pages/Shop/Checkout.vue` 的型別。伺服器內部仍使用完整品項資料。 |
| 結帳驗證失敗後，Laravel 將提交的 Token 暫存為舊輸入。此情況未發現驗證 JSON 直接回傳 Token 值。 | `bootstrap/app.php:25` 在 Laravel 例外設定中排除 `checkout_token` 的舊輸入暫存。M1-A 防護仍使用原有入口及檢查。 |

資料庫欄位、既有 Token 值、租戶授權、計價、庫存異動及付款狀態規則均維持原行為。

## 5. 新增測試與修改前後結果

`tests/Feature/OrderPrivacyTest.php` 使用 HTTP 回應、Inertia props、JSON 及重新導向後的 Session 狀態驗證。所有測試資料均為合成資料。

| 案例 | 修改前 | 修改後 |
| --- | --- | --- |
| 商家列表白名單，初次 HTML 與 Inertia JSON（2 案例） | 皆失敗，含額外欄位。 | 皆通過，驗證電話搜尋結果及有限欄位。 |
| 商家詳情保留必要出貨資料、隱藏 Token 並縮減明細 | 失敗，含 Token。 | 通過，出貨所需欄位與精簡明細正確。 |
| 從實際結帳 JSON 取得 Token，完成建單及重送，檢查成功頁和另一 Session | 結帳、重送、成功頁及跨 Session 拒絕已通過，最終因結帳明細含未使用的 ID 而失敗。 | 通過，只新增一張訂單且庫存只扣一次。 |
| 跨租戶 JSON 訂單錯誤 | 通過，404 且無訂單個資及 Token 值。 | 通過。 |
| 無效 Token 的 JSON／重新導向 | JSON 錯誤不回顯 Token，重新導向仍保留舊輸入 Token，故失敗。 | 通過，錯誤訊息保留並排除 Token 舊輸入。 |

修改前 6 案例、80 項斷言，5 失敗、1 通過、0 錯誤。修改後同一批案例 6／6 通過、85 項斷言。首次建置測試時修正了 Inertia 測試請求的資產版本標頭，再以原始業務程式重跑取得上述修改前基準。

## 6. 完整回歸

| 項目 | 結果 |
| --- | --- |
| Unit | 13／13，47 項斷言，JUnit 0.023 秒。 |
| Feature | 113／113，572 項斷言，JUnit 3.263 秒。 |
| 合計 | 126／126、619 項斷言，無失敗、錯誤、跳過或未執行。依前次 JUnit 的類別與方法名稱比對確認全部 120 個原案例仍在。 |
| PHP 語法 | 72 份 PHP 通過。 |
| TypeScript 與 Vite | `vue-tsc --noEmit` 通過。Vite 暫存建置結束碼 0，產生 manifest，保留 6 則既有 Tailwind 警告。 |
| Git | `git diff --check` 通過。 |

本次 JUnit 與前端紀錄位於本機 `%TEMP%\m1e-1796886907816`。沒有操作開發資料庫。

## 7. 尚未解決的風險與驗收建議

- 商家詳情因履約仍提供聯絡及配送個資；留存期限、遮罩、存取紀錄及瀏覽器或代理的快取政策待後續驗證。電話搜尋詞會存在本來的 GET URL，反向代理、瀏覽紀錄與站點紀錄的政策也待確認。
- 本次驗證常規頁面、驗證錯誤、重新導向及拒絕存取。部署環境的除錯錯誤頁、例外查詢參數與日誌遮罩未納入此回歸。正式環境的錯誤及紀錄設定列入 M1-G 檢查。
- 登入與結帳限速留至 M1-F；整體安全性回歸留至 M1-G；草稿及下架商品圖片直接網址留至 M1-H。原 Seller 升級 Admin 後保留網站的權限及平台代管留至 M2。

建議依欄位白名單、完整回歸及出貨／結帳重送結果驗收 M1-E。M1-F 尚未開始。

## 8. Git 差異摘要

修改 `app/Models/Order.php`、`app/Http/Controllers/OrderController.php`、`app/Http/Controllers/CheckoutController.php`、`bootstrap/app.php` 例外設定、三份 Vue 頁面。新增 `tests/Feature/OrderPrivacyTest.php` 和本報告，更新 `PROJECT_STATUS.md`、`ROADMAP.md`。保留進場時既有的程式與文件變更。

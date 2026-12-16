# M1-G 整體安全性回歸驗證

2026-12-11（台北）。完成回歸與部署前檢查清單，待使用者驗收。

## 開發前基準

使用者已驗收 M0、M1-A、M1-B、M1-D、M1-E、M1-F。M1-C 因無失敗案例而跳過。M1-F 基準為 Unit 13／13、Feature 119／119，合計 132 個案例與 830 項斷言，76 份 PHP 語法、TypeScript 及 Vite 暫存建置通過，Vite 有 6 則既有 Tailwind CSS 警告。

分支為 `dev/codex-development`，HEAD 為 `c86984e`，進場已有前序里程碑的程式及文件差異。使用 `C:\php84\php.exe` 8.4.27。開發前、新增案例執行前及完整回歸前的 M1-A 預檢均通過，Feature 使用受防護的專用 MySQL 環境及 array Cache、array Session。

## 路由與權限

`route:list --json` 在 testing 登錄 38 條路由。下表包含應用程式與框架路由。GET 路由同時支援 HEAD。Web 路由經過 Session、CSRF 與 Inertia middleware。

| HTTP 方法及路徑 | Middleware 與伺服器端授權 |
| --- | --- |
| GET `/` | Web，公開首頁。 |
| GET、POST `/login` 與 `/register` | Web、訪客，POST 另有限速及欄位驗證，註冊角色由程式及資料庫預設為 Buyer。 |
| POST `/logout` | Web、登入。清除認證，廢止 Session ID 並重發 CSRF Token。 |
| GET `/admin`、`/admin/sites` | Web、登入、Controller 檢查 Admin。 |
| GET `/sites`、`/sites/create`，POST `/sites` | Web、登入、SitePolicy。列表限登入者名下，Seller 只能為自己建立草稿，Admin 只能替有效 Seller 建立草稿。 |
| PATCH `/sites/{site}/publish` | Web、登入、SitePolicy 限 Seller 站主與草稿狀態。 |
| GET、POST `/products`，PUT、DELETE `/products/{product}` | Web、登入、角色 Gate 及網站所有權。 |
| POST `/products/{product}/variants`，PUT、DELETE `/products/{product}/variants/{variant}` | Web、登入、角色 Gate 及網站所有權。修改、刪除再檢查規格與路由商品關聯。 |
| GET `/seller/orders`、`/seller/orders/{order}` | Web、登入、角色 Gate 及站主查詢範圍。 |
| PATCH `/seller/orders/{order}/{process,ship,complete,cancel,simulate-payment}` | Web、登入、角色 Gate、站主及狀態條件。模擬付款另受路由與 Controller 的 local/testing 條件限制。 |
| GET `/shop/{site}`、`/shop/{site}/products/{product}` | Web。已發布店面公開；草稿僅網站 Seller 站主可預覽。商品需屬同站且上架。 |
| GET、POST `/shop/{site}/cart`，PUT、DELETE `/shop/{site}/cart/{key}` | Web、網站已發布、站點 Session 購物車、商品及規格歸屬檢查。 |
| GET、POST `/shop/{site}/checkout`，GET `/shop/{site}/orders/{order}/success` | Web、網站已發布。結帳 POST 另經兩層限速與 Session Token 驗證。成功頁限同站及該 Session 最近訂單。 |
| GET `/up` | 框架公開健康端點。 |
| GET、PUT `/storage/{path}` | Laravel 私有本機磁碟路由，無 Web middleware。程式檢查有效相對簽章，PUT 另需上傳旗標。此路由與 Web 伺服器直接供應的 `public/storage` 圖片分開。 |

未見公開 GET 能改變網站、商品或訂單資料。購物車和結帳 GET 可更新 Session 狀態。多租戶角色、跨站存取、草稿限制及合法管理流程沿用 M1-D 至 M1-F 的回歸。Admin 原持有的網站及平台代管政策留至 M2。

## CSRF、Session 與正式環境模擬

- 獨立 PHP 子程序設定 production 與 debug off，以合成應用程式金鑰、array Cache／Session 和獨立快取路徑載入原應用程式。程序不載入專案環境檔，移除子程序的資料庫連線設定，並檢查無任何資料庫連線建立。受 M1-A 防護的 Feature 測試入口維持原樣。
- 原 Web pipeline 實際拒絕少了 CSRF Token 或 Token 錯誤的 POST，回傳 419。正確的 Session Cookie 與 CSRF Token 組合抵達註冊欄位驗證並回傳 422。未發現例外路徑。Laravel 亦支援有效的同來源 Fetch Metadata，正式瀏覽器的 Inertia 表單及跨來源情境需在部署驗收。
- 模擬付款在隔離 production 的路由表缺席，直接呼叫 Controller 同樣回傳 404。需在部署使用正式設定重新產生路由快取後再次確認。
- 既有登入案例驗證 Session regeneration，新增案例驗證註冊也會重建 Session，且請求欄位不能將 Buyer 提升為 Seller。M1-F 既有案例同時涵蓋偽造 Admin 欄位。登出後使用原登入 Cookie 重新存取商家管理會被要求登入。
- `config/session.php` 預設 HttpOnly、SameSite=Lax、120 分鐘、未指定 Domain，Secure 由環境設定。隔離測試以 HTTPS 與指定設定實測 Session Cookie 的 Secure、HttpOnly、SameSite、主機範圍及期限。Laravel 的 XSRF-TOKEN Cookie 需要供前端讀取，與 HttpOnly 的 Session Cookie 用途不同。本機 HTTP 可使用非 Secure Cookie，正式 HTTPS 必須明確啟用 Secure 並驗證代理後的行為。

## 敏感資料、HTTP 錯誤與快取

- Order 預設隱藏兩種 Token，商家列表及詳情另按用途輸出。OrderItem 的內部關聯鍵在商家訂單詳情由明細白名單濾除。User 隱藏密碼雜湊和 remember token，Admin 的網站及 Seller 名單只取識別及聯絡欄位。Inertia shared props 沿用框架驗證錯誤，無共用的訂單或認證憑證物件。
- M1-E 的 HTTP 回歸涵蓋商家列表 HTML 與 Inertia JSON、訂單詳情、結帳、成功頁、跨租戶與跨 Session 404，以及無效結帳 Token。結帳頁依需要向同站同 Session 提供結帳 Token，成功頁只提供訂單摘要。
- 403 角色拒絕、404 資源拒絕、422 驗證及 429 限速均有 HTTP 回歸。新增案例確認 429 JSON 只含等待訊息。新增模型繫結 JSON 404 使用通用訊息。隔離 production 在 debug off 時對合成 SQL 例外產生通用 500 HTML 與 JSON，未輸出查詢、綁定參數及例外內容。
- 本輪驗證重現三項缺口並修復。敏感頁、個人化購物流程及草稿預覽原先沒有 `no-store`，現在由 `app/Http/Middleware/PreventSensitiveResponseCaching.php` 設定 `Cache-Control: private, no-store`。新增案例涵蓋頁面、結帳重新導向及 422／429。公開上架商品頁仍沿用原有快取標頭。
- `bootstrap/app.php` 排除結帳個資及備註的舊輸入暫存，維持既有 Token 與密碼排除。原表單錯誤及導向保留。相同檔案將模型不存在的 JSON 404 改為通用訊息。
- 電話搜尋詞仍可能進入 GET URL、頁面篩選狀態、瀏覽歷史與代理日誌。應用程式保留 Laravel 例外記錄，`config/logging.php` 未見專案級個資與 SQL 綁定參數遮罩。正式日誌遮罩、權限與留存期限尚待建立及驗證。

## 限速回歸

M1-F 的 6 個 Feature 全數通過。登入成功只清除該帳號與 IP 的失敗計數。未受信的轉送 IP 標頭無法變更測試中的限速識別。註冊及結帳拒絕後使用者、訂單及庫存均無額外異動，結帳保留購物車、Token 及既有冪等重送。新增案例核對超額 JSON 只含通用等待訊息及 HTTP 限速標頭。

原生 RateLimiter 分開檢查與遞增，同時請求可能越過門檻。序列測試只證明依序請求的行為。部署前可在自有隔離環境跨程序／節點同時送出合成請求，核對實際拒絕率與 Cache 可用性。並發建單及交易結果留至 M3。

## Git 與憑證

| 路徑或範圍 | 唯讀檢查結果與處理 |
| --- | --- |
| `.env` | 目前未追蹤且被忽略，所查本機 Git refs 歷史未發現該路徑。 |
| `.env.testing` | 目前未追蹤且被忽略。本機 Git refs 歷史曾追蹤此檔，歷史版本有非空的應用程式金鑰與資料庫密碼欄位。應視為可能暴露，輪替受影響憑證，確認是否跨環境重用，按團隊流程評估歷史及既有複本清理。 |
| `.gitignore`、工作區 | 忽略現行環境檔、`.env.production`、`.env.backup`、根目錄 `auth.json` 及 `storage/*.key`。`.env.local`、`.env.staging` 未被這些規則涵蓋。以常見憑證檔名與有限文字特徵檢查可提交檔案，未另外辨識出疑似秘密。此檢查沒有掃描所有 Git 物件或歷史格式。 |
| `public`、`public/storage` | 未發現常見環境設定檔、金鑰或備份檔名。本機有被忽略的 `public/hot`，正式建置不得帶入。 |

## 新增案例與完整回歸

修改前使用原應用程式執行 6 個新增案例，3 通過、3 失敗、44 項斷言。通過的為正式環境隔離驗證、註冊 Session 與角色、登出舊 Cookie。失敗的為敏感回應快取、結帳個資舊輸入及 JSON 404 模型細節。

| 新增案例 | 修改後斷言 |
| --- | ---: |
| 隔離 production 的模擬付款、CSRF、HTTPS Session Cookie、通用 500、無資料庫連線 | 2 |
| 敏感回應禁止儲存、公開商品頁標頭與 429 回應 | 18 |
| 結帳個資及 Token 不暫存 | 12 |
| 通用 JSON 404 | 5 |
| 登出後原登入 Cookie 失效 | 10 |
| 註冊重建 Session 及 Buyer 權限 | 6 |
| 合計 6／6 | 53 |

| 項目 | 結果 |
| --- | --- |
| Unit | 14／14、49 項斷言。 |
| Feature | 124／124、834 項斷言。 |
| 合計 | 138／138、883 項斷言，無失敗、錯誤、跳過或未執行。與 M1-F JUnit 逐一比對，132 個既有案例全數保留。 |
| PHP 語法、TypeScript | 80 份 PHP 與本機 `vue-tsc --noEmit` 通過。 |
| Vite 暫存建置 | 通過，產生 manifest。保留 6 則 Tailwind CSS 警告，Vite 另提示暫存輸出位於專案外。 |
| Git | `git diff --check` 通過。 |

JUnit 及建置產物位於 `%TEMP%\m1g-1796967799524`。新增快取 Middleware、兩個測試類別與一個隔離探針，修改 `bootstrap/app.php`，新增本報告、部署清單並更新 `PROJECT_STATUS.md` 與 `ROADMAP.md`。商家及結帳業務程式、M1-A 防護和環境檔沿用原有版本。

## M1-G 驗收建議

依 138 案例回歸、三項 HTTP 修復及隔離正式環境結果驗收。正式部署前需處理歷史測試憑證，並依清單實測 HTTPS、Cookie、網站根目錄、代理、共用 Cache／Session、資產、快取及錯誤觀測。草稿與下架圖片的公開直接網址留至 M1-H，備份還原、套件公告、日誌遮罩及正式拓樸尚無部署實測。M1-H 尚未開始。

[正式部署安全檢查清單](PRODUCTION_SECURITY_CHECKLIST.md)

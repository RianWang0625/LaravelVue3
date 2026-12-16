# M1-F 登入、註冊與結帳限速

2026-12-11（台北）。開發與回歸完成，待使用者驗收。

## 開發前基準

M0、M1-A、M1-B、M1-D、M1-E 已由使用者驗收，M1-C 因無失敗案例而跳過。M1-E 基準為 Unit 13／13、Feature 113／113，合計 126 案例、619 項斷言，無失敗、錯誤或跳過。72 份 PHP 語法、TypeScript 型別與 Vite 暫存建置通過，Vite 有 6 則既有 Tailwind CSS 警告。

核對分支為 `dev/codex-development`，保留進場時 M0 至 M1-E 的未提交修改。以 `C:\php84\php.exe` 8.4.27 執行。依 M1-A 報告在測試程序設置 `APP_ENV=testing`，並使用 array Cache 與 array Session。開發前、修改前測試及完整回歸前均通過 M1-A 唯讀預檢。測試只透過受防護的測試初始化使用專用 schema。

## 現有機制

| 稽核位置 | 修改前的行為 |
| --- | --- |
| `routes/web.php`、`bootstrap/app.php`、`app/Providers/AppServiceProvider.php` | 登入與註冊屬 Web 訪客路由，結帳受網站發布 middleware 管制。專案未替這三個 POST 設置限速。Web middleware 包含 Session、CSRF 與 Inertia。 |
| `AuthenticatedSessionController.php` | 驗證 Email 與密碼，認證失敗提供共用訊息，成功後重建 Session ID。 |
| `RegisteredUserController.php` | 驗證 Email 唯一性及密碼確認，建立預設 Buyer、登入並重建 Session ID。 |
| `CheckoutController.php` | 依路由網站及 Session 驗證 Token，先查同站既有訂單，交易內核對庫存並更新，另以 Token 唯一約束處理重複建單。 |
| `config/cache.php`、`config/session.php` | 兩者程式設定皆預設使用資料庫，實際部署可覆寫。本次測試兩者均使用 array。購物車及結帳 Token 依站點放在 Session。 |
| 登入、註冊、購物車及結帳 Vue 頁面 | Inertia 表單既有欄位錯誤區可顯示登入／註冊的 `email` 及結帳的 `cart` 錯誤。購物車可顯示共享錯誤。 |
| 本機 Laravel `RateLimiter`、`ThrottleRequests`、`TrustProxies` | RateLimiter 用快取保存計數與到期時間。具名限速使用主體鍵的雜湊，先查額度再計入請求。使用既有 `Request::ip()` 解析來源，由框架的信任代理規則決定是否採用轉送標頭。 |

## 路由與識別範圍

| POST 入口 | 限制 | 限速識別依據 |
| --- | --- | --- |
| `/login` | 每分鐘 30 次提交 | 具名 `login-ip`，框架解析的來源 IP。 |
| `/login` | 每分鐘 5 次認證失敗 | 正規化 Email 去除首尾空白並轉小寫，與來源 IP 合併後使用應用程式金鑰做 HMAC。前置欄位驗證不通過仍計入 IP 提交額度。 |
| `/register` | 每分鐘 5 次提交 | 具名 `register-ip`，來源 IP。請求在驗證及新增帳號前即受此限制。 |
| `/shop/{site}/checkout` | 每分鐘 30 次提交 | 具名 `checkout-ip`，來源 IP。已發布網站的提交先經 IP 檢查，再經個別額度，包含後續被個別額度拒絕的提交。 |
| `/shop/{site}/checkout` | 每分鐘 5 次提交 | 具名 `checkout-site-session`，路由繫結的網站主鍵與伺服器 Session ID。 |

數值集中在 `config/submission_limits.php`。每個計數的 60 秒視窗由首筆計數開始。JSON 超額回應為 HTTP 429，含 `Retry-After`。一般表單與 Inertia 使用 HTTP 303 回到可顯示既有錯誤的頁面，保留等待秒數且不暫存提交資料。回應不包含限速鍵或帳號存在資訊。

## 登入、結帳及重送

登入先經過 IP 額度，再驗證欄位並檢查個別失敗額度。認證失敗才增加個別計數；認證成功清除該 Email 與 IP 的失敗計數，保留 IP 提交計數與既有 Session regeneration。個別失敗額度用完時，正確密碼也需等待視窗到期。

已發布網站的結帳 POST 在 Controller 之前經過兩層限速。超額時不進入訂單交易，也不清除購物車或結帳 Token。表單返回結帳頁時沿用該站 Session 的原 Token，購物車已清空時則將等待訊息顯示於購物車頁。正常瀏覽商品、購物車、結帳 GET 與訂單成功頁照常執行。

首次建單及冪等重送共用結帳額度。重送受限時不執行建單；期限過後，同站同 Session 的有效原 Token 仍指向原訂單。測試核對訂單只新增一張、庫存只扣一次，且同一 Token 搭配其他站點會被拒絕。原付款、計價、庫存交易及 Token 唯一索引維持既有行為。

## 修改範圍與 Git 差異

| 檔案 | M1-F 變更 |
| --- | --- |
| `routes/web.php` | 只在三個提交路由掛載 middleware。 |
| `app/Providers/AppServiceProvider.php`、`config/submission_limits.php` | 登記具名限速與集中設定。 |
| `app/Http/Middleware/ThrottleCheckout.php` | 在發布與路由繫結檢查後，依序套用 IP 與站點 Session 額度。 |
| `app/Http/Responses/SubmissionThrottled.php` | 共用 JSON 和表單錯誤回應。 |
| `app/Http/Controllers/Auth/AuthenticatedSessionController.php` | 記錄、阻擋及清除個別認證失敗。 |
| `app/Http/Controllers/CheckoutController.php` | 限速重新導向後的結帳 GET 會沿用既有 Session Token。 |
| `tests/Feature/SubmissionRateLimitTest.php` | 新增六個 HTTP 情境。 |
| `PROJECT_STATUS.md`、`ROADMAP.md`、本報告 | 記錄 M1-E 驗收與 M1-F 回歸。 |

## 修改前後測試

新增測試先於原始程式執行，6 案例皆因超額請求未被攔截而失敗，共 97 項斷言，0 錯誤。登入超額仍可通過正確帳密登入；註冊超額仍可建立帳號；結帳超額仍可建單或進入欄位驗證。修改後的測試明確帶入 Session Cookie 以模擬同一瀏覽器及分開的瀏覽器，並檢查重新導向後的 Inertia 錯誤 props。

| 新增情境 | 修改後斷言 |
| --- | ---: |
| 五次登入失敗、Email 正規化、JSON 與表單回應、到期登入及 Session 重建 | 29 |
| 帳號／IP 隔離，登入成功只清除自己的失敗計數 | 25 |
| 成功登入不清除 IP 額度，未受信來源的轉送標頭無法改變 IP 計數 | 40 |
| 正常註冊仍為 Buyer，超額無法新增帳號 | 20 |
| 結帳超額保留購物車、庫存及 Token，合法重送不重複扣庫存，商品、購物車與成功頁可繼續使用 | 64 |
| 站點與 Session 額度隔離、IP 總額度、未發布站仍拒絕 | 33 |
| 合計 6／6 | 211 |

測試使用 Laravel 測試時間控制跨越期限，所有帳號與訂單內容均為合成資料。

## 完整回歸

| 驗證 | 結果 |
| --- | --- |
| Unit | 13／13，47 項斷言。 |
| Feature | 119／119，783 項斷言。 |
| 合計 | 132／132，830 項斷言。無失敗、錯誤、跳過或未執行。與 M1-E JUnit 比對，原有 126 個案例全數保留。 |
| PHP 語法 | 76 份 PHP 通過。 |
| TypeScript | 本機 `vue-tsc --noEmit` 通過。 |
| Vite | 暫存建置通過，產生 manifest，保留 6 則 Tailwind CSS 警告。Vite 另提示暫存輸出目錄位於專案外且不會自動清空。 |
| Git | `git diff --check` 通過。 |

JUnit 與建置產物位於本機暫存目錄 `%TEMP%\m1f-1796964629917`。表單行為已驗證至 HTTP 重新導向與 Inertia props，未實際操作瀏覽器或部署環境。

## Cache、代理與剩餘風險

- 多程序與多主機部署須使用各實例共用的 RateLimiter Cache，且維持一致的 Cache 前綴與應用程式金鑰。Laravel 可使用既有共用資料庫 Cache；買家跨節點請求也需要共用 Session 儲存，以延續購物車、Token 和站點 Session 額度。
- 部署於反向代理後，須核對 Web 應用程式接收的來源 IP、代理信任範圍、代理覆寫轉送標頭的方式與應用程式的網路可達範圍。本次沿用既有 Laravel 代理行為，未新增信任網段。直接連線時，Feature 測試確認偽造 `X-Forwarded-For` 不會改變計數。
- 原生 Cache 限速分開檢查與遞增，高並發下可能有少量同時請求越過門檻。本次驗證序列請求；資料庫唯一索引仍約束同 Token 重複建單。共用 IP、來源輪替及正式多節點壓力行為待驗證。
- 未付款訂單逾期與庫存釋放留在既定里程碑。M1-G 尚未開始。

## M1-F 驗收建議

依 132 個案例的完整回歸、不同 IP／網站／Session 的額度範圍、超額回應及結帳重送結果驗收。正式部署驗證需使用部署拓樸實測共用 Cache、Session 和代理來源 IP。

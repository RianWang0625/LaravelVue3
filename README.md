# LaravelVue3｜SaaS 多租戶電商平台

以 **Laravel、Vue 3、TypeScript、Inertia.js 與 MySQL** 開發的 SaaS 電商平台，提供平台管理員、商家與買家不同的操作介面，並以多租戶資料隔離、商品管理、購物車、訂單及固定模板為核心。

![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Vue](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)
![TypeScript](https://img.shields.io/badge/TypeScript-5.9-3178C6?logo=typescript&logoColor=white)
![Inertia](https://img.shields.io/badge/Inertia.js-Frontend%20Bridge-9553E9)
![MySQL](https://img.shields.io/badge/MySQL-8.4-4479A1?logo=mysql&logoColor=white)

**開發者：** 王日安（Rian Wang）  
**開發方式：** 個人開發，使用 AI 工具輔助設計、程式實作、除錯與測試  
**專案狀態：** MVP 核心流程已實作，持續進行安全強化、功能驗收及正式部署準備  
**測試紀錄：** 2026-12-11，M1-G 回歸報告記錄 138 個測試案例全數通過、883 項斷言。

> 本專案仍在開發中，並非已正式上線營運的電商服務。測試數量來自上述日期的專案報告，不代表所有功能皆已驗證或已達正式營運安全標準。

## 1. 專案介紹

本專案希望讓平台管理者能透過同一套系統建立及管理多個商家網站，而每個商家具有自己的商品、庫存、購物車及訂單資料。買家可進入特定商店挑選商品並完成單店結帳。

有別於為每個客戶複製一套獨立網站的做法，本專案採用共用程式架構及資料庫，透過角色授權、網站所有權、資源關聯與商店識別碼區分不同租戶的資料。

商店設計採固定標準模板與平台方付費客製化的規劃，商家可管理業務內容，但不提供商家直接修改模板原始碼的功能。付費客製化機制尚未實作。

## 2. 角色及功能

| 角色 | 功能 |
| --- | --- |
| 平台管理員 Admin | 查看平台儀表板、查詢及分頁瀏覽網站、替有效商家建立草稿網站 |
| 商家 Seller | 建立及發布自己的網站、管理商品及規格、維護價格庫存與圖片、處理所屬訂單 |
| 買家 Buyer／訪客 | 瀏覽已發布商店、選擇商品規格、操作購物車、提交訂單及查看授權的成功頁 |

### 功能開發狀態

| 模組 | 功能 | 狀態 |
| --- | --- | --- |
| 帳號 | 註冊、登入、登出、角色判斷、登入與註冊限速 | 已實作，相關測試通過 |
| 平台管理 | 儀表板、網站列表及搜尋、替商家建立網站 | 基本功能已實作 |
| 網站管理 | 建立網站、草稿、商家發布、草稿預覽限制 | 已實作，相關測試通過 |
| 商品管理 | 商品 CRUD、單張圖片、價格、庫存、上下架 | 基本功能已實作 |
| 商品規格 | SKU、規格選項、規格價格及庫存、CRUD | 基本功能已實作 |
| 店面 | 商品列表、詳細頁、已發布店面及商品可見性 | 已實作 |
| 購物車 | 加入、修改數量、移除、依店隔離 Session | 已實作，相關測試通過 |
| 結帳 | 單店多商品結帳、重新計價、交易扣庫存、防重送 | 核心流程已實作 |
| 訂單管理 | 列表、詳細、處理、人工出貨、完成、取消及回補庫存 | 核心流程已實作 |
| 付款 | 本機及測試環境模擬付款 | 尚未串接正式金流 |
| Default 模板 | 響應式首頁、商品展示、模板鍵回退機制 | 首頁已實作，完整主題流程待完成 |
| Fashion 模板 | 第二套商店視覺模板 | 尚未實作（依最新專案紀錄） |
| 正式部署 | 網域、HTTPS、監控、備份、正式付款與物流 | 尚待驗收及完成 |

## 3. 技術選型

下列為 M0／M1 稽核期間使用的版本，實際相依版本以專案鎖檔為準。

| 層級 | 技術 |
| --- | --- |
| 後端 | PHP 8.4.27、Laravel 13 |
| 前端 | Vue 3、TypeScript 5.9.3 |
| 前後端整合 | Inertia.js |
| 資料庫 | MySQL 8.4.11、Eloquent ORM |
| 前端建置 | Vite 8、CSS、Tailwind CSS（現有建置警告待處理） |
| 安全與授權 | Session、CSRF、Middleware、Gate、Policy、Rate Limiting |
| 測試 | PHPUnit、Laravel Feature Test、Unit Test、vue-tsc |
| 開發工具 | VS Code、PowerShell、Composer、npm、Git、GitHub、Codex |

### 系統架構圖

```mermaid
flowchart TD
    A[平台管理員] --> D[Vue 3 + TypeScript]
    B[商家] --> D
    C[買家 / 訪客] --> D
    D <-->|Inertia / HTTP| E[Laravel Web Routes]
    E --> F[Middleware / Session / CSRF]
    F --> G[Controller]
    G --> H[Gate / Policy / 資源所有權檢查]
    G --> I[Model / Eloquent ORM]
    H --> I
    I <--> J[(MySQL)]
    G --> K[圖片儲存]
    D --> L[商店模板]
```

## 4. 多租戶設計

採同一資料庫、依網站識別碼與擁有者執行邏輯資料隔離，而非為每個商家建立獨立資料庫。

- `sites.owner_user_id`：連結網站與商家帳號。
- `products.site_id`：確認商品所屬網站。
- `product_variants.product_id`：確認規格所屬商品。
- `orders.site_id`：限制商家只能存取具備授權的網站訂單。
- Session 購物車按網站分開儲存。
- Gate、SitePolicy 及 Controller 檢查角色、所有權與父子資源關聯。
- 網站草稿僅允許擁有者預覽，未發布網站不能進行購物交易。

### 商店生命週期

```mermaid
flowchart TD
    A[管理員替商家建立網站 / 商家建立自有網站] --> B[draft 草稿]
    B --> C[商家管理商品及預覽網站]
    C --> D{發布權限及狀態檢查}
    D -->|通過| E[published 正式發布]
    D -->|拒絕| B
    E --> F[訪客瀏覽商品]
    F --> G[單店購物車及結帳]
```

### 資料庫 ER 圖

以下圖示僅列出主要業務資料表與關鍵欄位，完整結構以 Migration 為準。

```mermaid
erDiagram
    USERS ||--o{ SITES : owns
    SITES ||--o{ PRODUCTS : contains
    PRODUCTS ||--o{ PRODUCT_VARIANTS : has
    SITES ||--o{ ORDERS : receives
    ORDERS ||--o{ ORDER_ITEMS : includes
    PRODUCTS o|--o{ ORDER_ITEMS : references
    PRODUCT_VARIANTS o|--o{ ORDER_ITEMS : references
    USERS {
        bigint id PK
        string name
        string email UK
        string password
        string role
    }
    SITES {
        bigint id PK
        bigint owner_user_id FK
        string name
        string slug UK
        string site_type
        string status
        string domain
        json settings
    }
    PRODUCTS {
        bigint id PK
        bigint site_id FK
        string name
        decimal price
        int stock
        string image
        boolean is_active
    }
    PRODUCT_VARIANTS {
        bigint id PK
        bigint product_id FK
        string sku
        json options
        decimal price
        int stock
        boolean is_active
    }
    ORDERS {
        bigint id PK
        bigint site_id FK
        string order_number UK
        decimal subtotal
        decimal shipping_fee
        decimal total
        string payment_status
        string order_status
    }
    ORDER_ITEMS {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        bigint product_variant_id FK
        string product_name
        json variant_options
        decimal unit_price
        int quantity
        decimal subtotal
    }
```

訂單明細保存商品名稱、購買時價格與規格快照，以保留歷史交易內容。商品刪除後的庫存回補一致性仍列入後續強化。

## 5. 結帳與訂單流程

```mermaid
flowchart TD
    A[瀏覽已發布商店] --> B[選擇商品及規格]
    B --> C[加入該商店購物車]
    C --> D[填寫結帳資料]
    D --> E{商品歸屬、庫存及 Token 驗證}
    E -->|失敗| F[回傳錯誤，不建立訂單]
    E -->|通過| G[資料庫交易：重新計價、建立訂單明細、扣除庫存]
    G --> H[pending 待處理]
    H --> I[processing 處理中]
    I --> J{是否已付款}
    J -->|是| K[shipped 已出貨]
    K --> L[completed 已完成]
    H -->|未付款取消| M[cancelled 已取消並回補庫存]
    I -->|未付款取消| M
    J -->|否| N[等待付款]
```

目前付款成功僅可透過本機及 testing 模擬機制驗證。正式金流、退款、物流商 API、逾期取消及並發交易需完成後續里程碑。跨店合併結帳不屬於目前已實作功能。

## 6. 主要 Web 路由

本專案以 Inertia.js 的 Laravel Web 路由為主，而不是獨立的 SPA REST API 服務。

| 方法 | 路徑 | 功能 |
| --- | --- | --- |
| GET/POST | `/login`、`/register` | 登入與註冊 |
| POST | `/logout` | 登出 |
| GET | `/admin`、`/admin/sites` | 平台儀表板、網站列表 |
| GET/POST | `/sites` | 網站列表、建立網站 |
| GET | `/sites/create` | 建立網站畫面 |
| PATCH | `/sites/{site}/publish` | 發布網站 |
| GET/POST | `/products` | 商品列表與新增 |
| PUT/DELETE | `/products/{product}` | 商品修改與刪除 |
| POST | `/products/{product}/variants` | 新增商品規格 |
| PUT/DELETE | `/products/{product}/variants/{variant}` | 修改與刪除規格 |
| GET | `/shop/{site}` | 商店首頁 |
| GET | `/shop/{site}/products/{product}` | 商品詳細 |
| GET/POST | `/shop/{site}/cart` | 購物車與加入商品 |
| PUT/DELETE | `/shop/{site}/cart/{key}` | 修改購物數量、移除商品 |
| GET/POST | `/shop/{site}/checkout` | 結帳 |
| GET | `/shop/{site}/orders/{order}/success` | 授權訂單成功頁 |
| GET | `/seller/orders`、`/seller/orders/{order}` | 商家訂單列表與明細 |
| PATCH | `/seller/orders/{order}/{action}` | process、ship、complete、cancel |

完整路由請使用 `php artisan route:list` 查閱。測試付款路由受環境限制，不是正式收款介面。

## 7. 固定模板設計

```text
resources/js/
├── Pages/
│   └── Shop/               # 商店入口及共用交易頁面
└── ShopTemplates/
    └── Default/
        └── Home.vue         # Default 商店首頁
```

網站設定以 JSON `settings` 保存模板與主題設定雛形，包括 `template_key`、`design_mode` 及 `theme`。目前 Default 首頁已建立，詳情、購物車與結帳等頁面共用交易邏輯。

未來規劃由平台維護不同標準模板（如 Fashion），商家使用授權的設定調整品牌視覺，額外客製化由開發者維護。此模式可避免各客戶複製並分歧共用電商業務程式。

## 8. 專案目錄

```text
LaravelVue3/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/
│   │   │   ├── Auth/
│   │   │   ├── SiteController.php
│   │   │   ├── ProductController.php
│   │   │   ├── ProductVariantController.php
│   │   │   ├── ShopController.php
│   │   │   ├── CartController.php
│   │   │   ├── CheckoutController.php
│   │   │   └── OrderController.php
│   │   └── Middleware/
│   ├── Models/
│   └── Policies/
├── database/
│   ├── factories/
│   ├── migrations/
│   └── seeders/
├── resources/
│   ├── css/
│   ├── js/
│   │   ├── Pages/
│   │   ├── ShopTemplates/
│   │   └── app.ts
│   └── views/
├── routes/web.php
├── tests/
│   ├── Feature/
│   ├── Unit/
│   ├── Support/
│   └── preflight-database.php
├── composer.json
├── package.json
├── tsconfig.json
├── vite.config.js
└── README.md
```

## 9. 安全性及自動化測試

開發過程不只驗證正常操作，也增加跨租戶越權、未授權資源、草稿交易限制、錯誤結帳、重複請求及安全回應的負面案例。

已實作及驗證的重點：

- 角色與網站所有權判斷、跨商家資源限制。
- 獨立 MySQL 測試庫與最小權限專用帳號。
- Feature Test 啟動前的唯讀資料庫安全檢查。
- 訂單輸出欄位縮減、敏感 Token 隱藏及 Session 存取限制。
- 登入、註冊與結帳限速。
- CSRF、Session 重新產生、禁止敏感回應快取及通用錯誤訊息。
- 資料庫交易、列鎖、結帳重送及取消庫存還原的相關測試。

### 測試基準及回歸結果

依 2026-12-11 M1-G 報告：

| 測試類型 | 通過案例 | 斷言 |
| --- | ---: | ---: |
| Unit Test | 14 / 14 | 49 |
| Feature Test | 124 / 124 | 834 |
| **合計** | **138 / 138** | **883** |

PHP 語法檢查、TypeScript 型別檢查、Vite 暫存建置皆通過。Vite 尚有 6 則既有 Tailwind CSS 指令警告，並發、正式環境與瀏覽器端到端驗收仍需補足。

### 開發紀錄

| 階段 | 測試案例 | 斷言 |
| --- | ---: | ---: |
| M1-B 基準 | 106 | 371 |
| M1-D 租戶權限 | 120 | 534 |
| M1-E 訂單隱私 | 126 | 619 |
| M1-F 限速 | 132 | 830 |
| M1-G 安全回歸 | 138 | 883 |

草稿與下架商品的圖片直接存取規則、正式環境設定、歷史憑證輪替及更完整的安全驗收仍列入後續處理。測試案例數不是程式碼覆蓋率，也不是安全性保證。

## 10. 本機安裝與執行

### 開發環境

請準備 PHP 8.4.1 以上（建議維持已驗證的 PHP 8.4 版本）、Composer、Node.js（稽核時使用 24.x）、npm、MySQL 與 Git。安裝相依套件時保留鎖檔。

### 下載與安裝

```powershell
git clone https://github.com/RianWang0625/LaravelVue3.git
cd LaravelVue3
php -v
composer install
npm ci
```

若 Windows 同時安裝 XAMPP 的 PHP 8.2 與 PHP 8.4，請確認 `where.exe php` 及 `php -v` 使用正確版本。例如已將 PHP 8.4 安裝在 `C:\php84`：

```powershell
$env:Path = "C:\php84;" + $env:Path
php -v
composer check-platform-reqs
```

### 設定本機開發資料庫

僅於新環境且尚無 `.env` 時，由範例建立：

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
```

於 MySQL 建立專用開發 schema 與帳號，在 `.env` 手動填入實際連線資料。不要提交真實環境檔、APP_KEY、密碼或資料庫備份。

以下僅為欄位範例：

```dotenv
APP_ENV=local
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=saas_ecommerce
DB_USERNAME=your_local_user
DB_PASSWORD=your_local_password
```

新建環境、確認 APP_KEY 尚未設定時才執行 `php artisan key:generate`。先確認實際連線目標是新建或已備份的開發庫，再執行 Migration。勿對既有資料使用重建指令。

```powershell
php artisan db:show
php artisan migrate
```

現有公開圖片儲存設計若需要 storage link，且尚未建立時，執行 `php artisan storage:link`。後續圖片授權方案以實際版本為準。

### 啟動服務

終端機一：

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

終端機二（同一專案根目錄）：

```powershell
npm run dev
```

開啟 <http://127.0.0.1:8000>。開發展示所需的管理員與商家帳號須由授權管理者建立，公開註冊預設為 buyer，勿在 README 公開密碼。

### 測試及建置

```powershell
npx vue-tsc --noEmit
npm run build
```

測試必須設定獨立的 `.env.testing`，資料庫為專用測試 schema `saas_ecommerce_test`，帳號為 `saas_test` 且僅有該 schema 的必要權限。依 M1-A 報告配置及檢查帳號，不得共用開發或正式資料庫帳號。測試前先執行唯讀預檢：

```powershell
$env:APP_ENV = "testing"
php tests/preflight-database.php
if ($LASTEXITCODE -eq 0) {
    php artisan test
} else {
    Write-Error "測試資料庫預檢失敗，停止測試。"
}
Remove-Item Env:APP_ENV
```

Feature Test 可能重建測試 schema 內的資料表。未通過預檢、未取得專用帳號或未確認環境隔離時，不得執行。現行防護不支援平行測試。

## 11. 作品展示

建議以三種角色依序展示核心系統流程：

1. **管理員：** 查看平台儀表板、網站列表，替商家建立草稿網站。
2. **商家：** 新增商品、規格、圖片、價格、庫存，預覽並發布商店。
3. **買家：** 查看發布後的商店，選擇規格、加入購物車、提交訂單。
4. **商家：** 查看新訂單並處理；本機可演示測試付款及人工出貨。
5. **工程展示：** 操作權限隔離、展示資料庫結構與自動化測試報告。

<!-- 加入實際截圖與影片後，請取消下列註解並確認檔案路徑。
### 平台管理員後台
![管理員後台](docs/images/admin-dashboard.png)

### 商家商品管理
![商品管理](docs/images/seller-products.png)

### 買家商店
![商店首頁](docs/images/shop-home.png)

### 購物車與訂單管理
![購物車](docs/images/cart.png)
![訂單管理](docs/images/order-management.png)

### 操作影片
[觀看專案操作影片](請替換為實際影片網址)
-->

## 12. 我在這個專案學到了什麼（What I Learned）

### 12.1 Laravel 後端與 MVC 架構

- 理解 Route、Controller、Model、Middleware 與 Policy 的責任與協作。
- 練習使用 Eloquent ORM 資料查詢、關聯、分頁及 CRUD。
- 理解請求驗證、HTTP 狀態碼、例外處理與 Session 管理。
- 學習透過 Migration 管理資料庫結構及版本。

### 12.2 Vue 3、TypeScript 與 Inertia.js

- 練習 Vue 元件、響應式狀態、表單、computed 與事件處理。
- 建立 TypeScript 介面，理解資料型別與前後端參數契約。
- 理解 Laravel 如何透過 Inertia 傳遞頁面資料及表單驗證結果。
- 練習處理商品列表、動態規格、購物車與訂單管理畫面。
- 學習固定模板與共用交易頁面分離的設計概念。

### 12.3 MySQL 與資料庫設計

- 理解一對多關聯、主鍵、外鍵、索引及唯一限制。
- 以商品、規格、訂單與訂單明細設計電商資料模型。
- 學習交易、列鎖、庫存扣除及取消回補的基本原理。
- 理解訂單快照、金額精度與防重複提交的重要性。
- 練習讀取資料表欄位與索引，排查資料庫連線問題。

### 12.4 SaaS 與多租戶權限

- 理解 Admin、Seller、Buyer 的角色職責與授權邊界。
- 學習透過網站識別碼、資料歸屬與 Policy 避免跨商家越權。
- 理解身分驗證與資源授權的差異，以及不能只依賴前端隱藏按鈕。
- 理解共用系統架構與固定模板對維護成本的影響。

### 12.5 軟體測試與安全工程

- 練習撰寫 Feature Test、Unit Test 與負面測試。
- 學習用測試重現問題、修正缺口及進行回歸驗證。
- 理解測試資料庫與開發資料庫隔離的重要性。
- 學習 CSRF、Session、限速、敏感欄位輸出與最小權限等基本安全觀念。
- 學習區分測試通過、功能驗收及正式部署就緒，不以測試數量代替完整安全評估。

### 12.6 Git、AI 輔助開發與專案管理

- 練習使用 Git 管理變更、確認差異並維護 GitHub 版本紀錄。
- 使用 AI 工具協助需求拆解、程式設計、除錯及測試案例整理。
- 理解 AI 產生的程式不一定正確，需以實際程式碼、資料庫、型別檢查及測試結果驗證。
- 學習以稽核、里程碑、專案狀態文件及驗收報告管理長期開發進度。
- 建立從功能實作走向安全性、可維護性與部署準備的工程思維。

### 12.7 個人學習心得

透過這個 SaaS 專案，我從一般商品 CRUD 的開發，逐步理解多角色、多商家電商系統的整體架構。我開始思考如何設計資料表關聯、管理使用者權限、維持不同商家的資料隔離，以及處理訂單與庫存之間的一致性。

開發過程中，我也學習利用測試和文件驗證系統行為，而不只依靠畫面是否能正常操作。尤其是測試資料庫隔離、跨租戶權限與安全性回歸，讓我了解軟體工程除了完成需求，還需要降低錯誤風險並考慮後續維護。

未來希望將這些前後端整合、資料庫設計、測試及問題排查經驗應用於實際軟體開發工作，並持續提升獨立開發與團隊協作能力。

## 13. 後續開發里程碑

| 階段 | 內容 | 狀態 |
| --- | --- | --- |
| M0 | 專案接手與完整稽核 | 已驗收 |
| M1-A 至 M1-F | 測試安全、資料隔離、訂單隱私及限速（M1-C 無失敗案例而跳過） | 已驗收 |
| M1-G | 整體安全性回歸與部署檢查 | 完成回歸，待驗收 |
| M1-H | 商品圖片存取安全 | 待處理 |
| M2 | 商家管理、商品及庫存一致性 | 規劃中 |
| M3 | 正式結帳、金流、訂單履約 | 規劃中 |
| M4 | 固定模板、Fashion、行動版與店面驗收 | 部分已有基礎 |
| M5 | 正式部署、資產、監控與發布驗收 | 規劃中 |

以上依最近一份專案狀態與 Roadmap（2026-12-11）整理。後續以最新程式碼與驗收紀錄為準。

## 14. 作者

**王日安（Rian Wang）**

開發方向：前端工程、後端工程、全端開發與 AI 應用整合。

- GitHub：[RianWang0625](https://github.com/RianWang0625)
- 專案儲存庫：[LaravelVue3](https://github.com/RianWang0625/LaravelVue3)

# LaravelVue3 專案開發規範

本專案是開發中的 SaaS 多租戶電商平台，使用 Laravel 13、Vue 3、TypeScript、Inertia、MySQL 與 Vite。接手時先讀取 `PROJECT_STATUS.md`、`ROADMAP.md` 和 `AUDIT_REPORT.md`，並核對現有程式與工作區修改。M0 只整理文件，後續里程碑須等使用者確認後再開始。對外說明與必要的新程式碼註解使用繁體中文。

## Windows PHP 與 Composer

專案工作環境要求 PHP 8.4.1 以上。Windows 的既有 PATH 可能優先找到 XAMPP PHP 8.2.12。每次建立需要使用 PHP 或 Composer 的 PowerShell 工作階段，先執行：

```powershell
$env:Path = "C:\php84;" + $env:Path
& "C:\php84\php.exe" -v
(Get-Command php).Source
```

確認版本至少為 8.4.1，且 `Get-Command php` 指向 `C:\php84\php.exe` 後，執行 `php -v` 核對版本。PHP 指令優先指定完整路徑。Artisan 使用：

```powershell
& "C:\php84\php.exe" artisan
```

執行 Composer 作業前，使用 `composer -V` 驗證 Composer 採用 `C:\php84\php.exe` 的 PHP 8.4，且版本至少為 8.4.1。不得降低 Laravel 或 Composer 的 PHP 需求，也不得修改 `composer.json` 來規避版本限制。保留 XAMPP，PATH 調整只作用於目前 PowerShell 程序，禁止修改 Windows 系統環境變數。

macOS 或 Linux 作業先以 `php -v` 與 `composer -V` 核對版本。原有缺少環境時的安裝來源為 `php.new/install/mac/8.5` 或 `php.new/install/linux/8.5`。若安裝後命令路徑尚未刷新，請使用者重新開啟終端機。

## Laravel Boost

沿用原有初始化規範，於具備相依套件變更授權的應用程式開發階段，在專案根目錄安裝 Boost，再讀取產生的規範。Windows 依上節完成 Composer 執行環境確認後使用：

```powershell
composer require laravel/boost --dev
& "C:\php84\php.exe" artisan boost:install
```

Boost 重新產生指引後，確認本檔的專案規範仍存在，必要時恢復。M0 的稽核與文件範圍無須安裝 Boost。

## 多租戶與模板

- 以 `sites.id` 為租戶範圍，以 `sites.owner_user_id` 核對商家身分。資源寫入與查詢都須檢查角色、租戶與父子資源關聯。網站、商品、規格與訂單的路由模型繫結須搭配資料歸屬檢查。
- 草稿瀏覽限網站商家擁有者。購物車、結帳、訂單成功頁須遵守網站發布及工作階段限制。訂單應由伺服器重新計價、驗證庫存並在交易內更新。
- 平台維護固定模板和模板白名單。商家的調整應限於平台明確支援、經驗證的設定。模板原始碼及客製化開發由平台管理。

## 資料、驗證與交付

- 不修改 `.env` 或輸出密碼、金鑰及連線憑證。查核環境時使用遮罩或布林結果。
- 在任何會寫入資料的測試前，先核對執行環境的實際資料庫、設定快取及 `DB_URL` 覆寫，並確認目標為經授權的專用測試環境。現有 Feature 測試多使用 `RefreshDatabase`，會在初始化時呼叫 `migrate:fresh`。M0 禁止執行這些測試與 `migrate:fresh`、`db:wipe`，也禁止修改、刪除或重建既有資料庫。
- 驗證報告區分原始碼已實作、實際檢查通過及尚未驗證的業務行為。前端型別檢查使用本機的 `vue-tsc --noEmit`，測試與建置需記錄結果及限制。
- 只變更受託範圍內的檔案。未經授權不進行套件升級、重構或 Git commit、push、merge。

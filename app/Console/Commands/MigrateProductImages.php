<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Support\ProductImages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MigrateProductImages extends Command
{
    protected $signature = 'products:migrate-images
        {--phase=audit : audit、copy、switch 或 cleanup}
        {--apply : 明確授權指定階段寫入}
        {--target-env= : 確認目標 APP_ENV}
        {--target-db= : 確認實際 MySQL schema}';

    protected $description = '盤點商品圖片，或分階段複製、切換及清理舊公開圖片';

    public function handle(): int
    {
        $phase = $this->option('phase');
        if (! in_array($phase, ['audit', 'copy', 'switch', 'cleanup'], true)
            || ($phase !== 'audit') !== $this->option('apply')) {
            $this->error('預設為唯讀盤點。寫入階段必須指定 --apply。');

            return self::FAILURE;
        }

        try {
            if ($phase !== 'audit' && ! $this->confirmedTarget()) {
                $this->error('環境、實際資料庫、磁碟隔離或維護狀態未通過。');

                return self::FAILURE;
            }

            return $this->migrateImages($phase);
        } catch (Throwable) {
            $this->error('圖片遷移未完成。請先執行唯讀盤點，再檢查部分完成的項目。');

            return self::FAILURE;
        }
    }

    private function confirmedTarget(): bool
    {
        $environment = app()->environment();
        $connection = DB::connection();
        if ($this->option('target-env') !== $environment
            || $this->option('target-db') !== $connection->getDatabaseName()
            || $connection->getDriverName() !== 'mysql') {
            return false;
        }

        $database = $connection->selectOne('SELECT DATABASE() AS schema_name', [], false)?->schema_name;
        if ($database !== $this->option('target-db')) {
            return false;
        }

        if ($environment === 'testing') {
            $fakeRoot = str_replace('\\', '/', storage_path('framework/testing/disks')).'/';

            return $database === 'saas_ecommerce_test'
                && str_replace('\\', '/', Storage::disk('public')->path('')) === $fakeRoot.'public/'
                && str_replace('\\', '/', Storage::disk(ProductImages::DISK)->path('')) === $fakeRoot.ProductImages::DISK.'/';
        }

        return in_array($environment, ['local', 'staging', 'production'], true)
            && $database !== 'saas_ecommerce_test' && app()->isDownForMaintenance();
    }

    private function migrateImages(string $phase): int
    {
        $pending = $migrated = $missing = $conflicts = 0;
        $groups = [];
        $names = [];
        foreach (Product::query()->useWritePdo()->select('id', 'image')->whereNotNull('image')->lazyById() as $product) {
            $path = $product->image;
            if (ProductImages::isLegacy($path)) {
                $pending++;
                $groups[$path]['pending'][] = $product->id;
            } elseif (($source = ProductImages::publicSource($path)) !== null) {
                $migrated++;
                $groups[$source]['migrated'][] = $product->id;
            } elseif (! ProductImages::isPrivate($path)) {
                $conflicts++;
                $this->warn("商品 {$product->id} 的圖片格式不合法。");
            } elseif (ProductImages::findFile(ProductImages::DISK, $path) === null) {
                $missing++;
                $this->warn("商品 {$product->id} 缺少私有圖片。");
            }
        }

        foreach ($groups as $source => &$group) {
            $normalized = strtolower($source);
            $target = 'product-images/legacy/'.basename($source);
            $publicFile = ProductImages::findFile('public', $source);
            $privateFile = ProductImages::findFile(ProductImages::DISK, $target);
            $group['target'] = $target;
            $group['public'] = $publicFile;
            $group['private'] = $privateFile;
            $group['hash'] = $publicFile === null ? null : hash_file('sha256', $publicFile);
            $hasPending = isset($group['pending']);
            $hasMigrated = isset($group['migrated']);
            $productId = ($group['pending'] ?? $group['migrated'])[0];

            if (($hasPending && $publicFile === null)
                || ($hasMigrated && $privateFile === null)
                || ($phase === 'switch' && $privateFile === null)) {
                $missing++;
                $this->warn("商品 {$productId} 的遷移群組缺少來源或目標檔案。");
            }

            if (isset($names[$normalized])
                || ($publicFile !== null && ($group['hash'] === false || ProductImages::mime($publicFile) === null))
                || ($privateFile !== null && ProductImages::mime($privateFile) === null)
                || ($publicFile !== null && $privateFile !== null && $group['hash'] !== hash_file('sha256', $privateFile))
                || ($privateFile === null && file_exists(Storage::disk(ProductImages::DISK)->path($target)))
                || ($publicFile === null && file_exists(Storage::disk('public')->path($source)))) {
                $conflicts++;
                $this->warn("商品 {$productId} 的遷移群組有路徑或內容衝突。");
            }
            $names[$normalized] = true;
        }
        unset($group);

        $this->line("待遷移商品：{$pending}");
        $this->line("已遷移商品：{$migrated}");
        $this->line("遺失檔案：{$missing}");
        $this->line("路徑衝突或不合法：{$conflicts}");
        if ($missing || $conflicts || ($phase === 'cleanup' && $pending)) {
            $this->error('盤點有缺漏、衝突或待切換項目，未開始此階段寫入。');

            return self::FAILURE;
        }

        foreach ($groups as $source => $group) {
            if ($phase === 'copy' && isset($group['pending']) && $group['private'] === null) {
                $this->copyVerified($group['public'], $group['target'], $group['hash']);
            } elseif ($phase === 'switch' && isset($group['pending'])) {
                $this->verifyPair($source, $group['target'], $group['hash']);
                DB::transaction(function () use ($group, $source): void {
                    foreach (array_chunk($group['pending'], 500) as $ids) {
                        $updated = Product::whereKey($ids)->where('image', $source)->update(['image' => $group['target']]);
                        if ($updated !== count($ids)) {
                            throw new \RuntimeException('圖片引用在切換時變更。');
                        }
                    }
                });
            } elseif ($phase === 'cleanup' && $group['public'] !== null) {
                $this->verifyPair($source, $group['target'], $group['hash']);
                if (Product::query()->useWritePdo()->where('image', $source)->exists() || ! Storage::disk('public')->delete($source)) {
                    throw new \RuntimeException('來源仍使用中或無法清理。');
                }
            }
        }

        return self::SUCCESS;
    }

    private function verifyPair(string $source, string $target, string $hash): void
    {
        $public = ProductImages::findFile('public', $source);
        $private = ProductImages::findFile(ProductImages::DISK, $target);
        if ($public === null || $private === null || @hash_file('sha256', $public) !== $hash || @hash_file('sha256', $private) !== $hash) {
            throw new \RuntimeException('來源與目標完整性驗證失敗。');
        }
    }

    private function copyVerified(string $source, string $target, string $hash): void
    {
        $disk = Storage::disk(ProductImages::DISK);
        foreach (['', 'product-images', 'product-images/legacy'] as $directory) {
            $path = rtrim($disk->path($directory), '/\\');
            if (! is_dir($path) && ! $disk->makeDirectory($directory)) {
                throw new \RuntimeException('無法建立私有目錄。');
            }
            $parent = realpath(dirname($path));
            if (is_link($path) || $parent === false || realpath($path) !== $parent.DIRECTORY_SEPARATOR.basename($path)) {
                throw new \RuntimeException('私有目錄不合法。');
            }
        }

        $input = @fopen($source, 'rb');
        if ($input === false) {
            throw new \RuntimeException('無法讀取來源圖片。');
        }
        try {
            $output = @fopen($disk->path($target), 'xb');
            if ($output === false) {
                throw new \RuntimeException('目標已存在或無法建立。');
            }
            try {
                $copied = @stream_copy_to_stream($input, $output);
            } finally {
                fclose($output);
            }
            $file = ProductImages::findFile(ProductImages::DISK, $target);
            if ($copied === false || $file === null || @hash_file('sha256', $file) !== $hash
                || ! $disk->setVisibility($target, 'private')) {
                $disk->delete($target);
                throw new \RuntimeException('私有副本完整性驗證失敗。');
            }
        } finally {
            fclose($input);
        }
    }
}

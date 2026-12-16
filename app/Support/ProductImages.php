<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductImages
{
    public const DISK = 'product-images';

    public static function isLegacy(?string $path): bool
    {
        return $path !== null && preg_match('~\Aproducts/[A-Za-z0-9][A-Za-z0-9_-]*\.(?:jpe?g|png|webp)\z~', $path) === 1;
    }

    public static function isPrivate(?string $path): bool
    {
        return $path !== null && (preg_match('~\Aproduct-images/[a-f0-9-]{36}\.(?:jpg|png|webp)\z~', $path) === 1
            || self::publicSource($path) !== null);
    }

    public static function publicSource(string $path): ?string
    {
        if (! str_starts_with($path, 'product-images/legacy/')) {
            return null;
        }

        $source = 'products/'.basename($path);

        return self::isLegacy($source) && $path === 'product-images/legacy/'.basename($source) ? $source : null;
    }

    public static function findFile(string $disk, string $path): ?string
    {
        $storage = Storage::disk($disk);
        $root = realpath($storage->path(''));
        $candidate = $storage->path($path);
        $file = realpath($candidate);

        if ($root === false || $file === false || is_link($candidate) || ! is_file($file) || ! is_readable($file)) {
            return null;
        }

        $expected = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);

        return $file === $expected ? $file : null;
    }

    public static function mime(string $file): ?string
    {
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($file);

        return in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true)
            && (@getimagesize($file)['mime'] ?? null) === $type ? $type : null;
    }

    public function store(UploadedFile $image): string
    {
        $extension = match (self::mime($image->getPathname())) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => throw ValidationException::withMessages(['image' => '僅接受有效的 JPG、PNG 或 WebP 圖片。']),
        };

        $name = Str::uuid().'.'.$extension;
        $path = $image->storeAs('product-images', $name, self::DISK);
        if ($path === false) {
            $this->deleteUnreferenced('product-images/'.$name);
            throw ValidationException::withMessages(['image' => '圖片儲存失敗，請稍後再試。']);
        }

        return $path;
    }

    public function deleteUnreferenced(?string $path): void
    {
        // 舊公開檔只由獨立遷移清理階段處理。
        if (self::isPrivate($path) && ! Product::where('image', $path)->exists()
            && self::findFile(self::DISK, $path) !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }
}

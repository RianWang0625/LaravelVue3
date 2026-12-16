<?php

namespace App\Models;

use App\Support\ProductImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $hidden = ['image'];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute(): ?string
    {
        return ProductImages::isPrivate($this->image) || ProductImages::isLegacy($this->image)
            ? route('shop.products.image', [
                'site' => $this->site_id,
                'product' => $this->id,
                'v' => substr(hash('sha256', $this->image), 0, 16),
            ], absolute: false)
            : null;
    }

    // 商品可批次寫入的欄位
    protected $fillable = [
        'site_id',
        'name',
        'description',
        'price',
        'stock',
        'image',
        'is_active',
    ];

    // 商品所屬網站
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    // 商品多規格關聯
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }
}

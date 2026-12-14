<?php

namespace App\Models;

use App\Support\ProductServices;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_service_id', 'label', 'price', 'product_ids', 'position'])]
class ProductServicePrice extends Model
{
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'product_ids' => 'array',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => ProductServices::flush());
        static::deleted(fn () => ProductServices::flush());
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ProductService::class, 'product_service_id');
    }
}

<?php

namespace App\Models;

use App\Support\ProductServices;
use Database\Factories\ProductServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'price', 'price_note', 'position', 'is_active'])]
class ProductService extends Model
{
    /** @use HasFactory<ProductServiceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'price_note' => 'array',
            'price' => 'decimal:2',
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => ProductServices::flush());
        static::deleted(fn () => ProductServices::flush());
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(ProductServicePrice::class)->orderBy('position')->orderBy('id');
    }
}

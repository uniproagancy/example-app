<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['first_id', 'second_id', 'score', 'differences', 'dismissed_at'])]
class ProductDuplicate extends Model
{
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'differences' => 'array',
            'dismissed_at' => 'datetime',
        ];
    }

    public function firstProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'first_id');
    }

    public function secondProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'second_id');
    }

    public function scopeOpen(Builder $query): void
    {
        $query
            ->whereHas('firstProduct', fn (Builder $product) => $product->whereNull('merged_into_id'))
            ->whereHas('secondProduct', fn (Builder $product) => $product->whereNull('merged_into_id'));
    }

    public function scopePending(Builder $query): void
    {
        $query->open()->whereNull('dismissed_at');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

#[Fillable(['product_id', 'supplier_id', 'external_id', 'cost_price', 'old_cost_price', 'stock', 'synced_at', 'external_category', 'external_brand'])]
class ProductOffer extends Model
{
    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'old_cost_price' => 'decimal:2',
            'stock' => 'integer',
            'synced_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function sellingPrice(): float
    {
        $cost = (float) $this->cost_price;

        return $this->supplier ? $this->supplier->sellingPrice($cost) : $cost;
    }

    public function fromWorkingSupplier(): bool
    {
        return $this->supplier !== null && $this->supplier->is_active && ! $this->supplier->trashed();
    }

    /**
     * @param  Collection<int, ProductOffer>  $offers
     * @return Collection<int, ProductOffer>
     */
    public static function usable(Collection $offers): Collection
    {
        $working = $offers->filter(fn (ProductOffer $offer) => $offer->fromWorkingSupplier())->values();

        return $working->isNotEmpty() ? $working : $offers;
    }

    /**
     * @param  Collection<int, ProductOffer>  $offers
     * @return Collection<int, ProductOffer>
     */
    public static function forPurchase(Collection $offers): Collection
    {
        return $offers->sortBy([
            fn (ProductOffer $a, ProductOffer $b) => ($b->stock > 0 && $b->fromWorkingSupplier()) <=> ($a->stock > 0 && $a->fromWorkingSupplier()),
            fn (ProductOffer $a, ProductOffer $b) => (float) $a->cost_price <=> (float) $b->cost_price,
            fn (ProductOffer $a, ProductOffer $b) => $a->id <=> $b->id,
        ])->values();
    }
}

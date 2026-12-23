<?php

namespace App\Services\Import\Drivers\Alta;

use App\Models\Product;
use App\Models\ProductOffer;
use App\Models\Supplier;
use App\Services\Import\ProductImporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AltaStockSynchronizer
{
    public const HIDDEN_BY = 'alta';

    public function sync(Supplier $supplier, ?AltaDriver $driver = null): array
    {
        $driver ??= new AltaDriver($supplier);
        $rows = $driver->stockRows();

        return DB::transaction(function () use ($supplier, $driver, $rows) {
            $driver->refreshStock();
            $changed = 0;
            $products = [];
            $missing = [];
            $listed = [];

            foreach (ProductOffer::where('supplier_id', $supplier->id)->lazyById(200) as $offer) {
                if (isset($rows[$offer->external_id])) {
                    $listed[$offer->product_id] = true;
                } else {
                    $missing[$offer->product_id] = true;
                }

                $quantity = max(0, (int) ($rows[$offer->external_id]['quantity'] ?? 0));

                if ($offer->stock !== $quantity) {
                    $offer->update(['stock' => $quantity, 'synced_at' => now()]);
                    $products[$offer->product_id] = true;
                    $changed++;
                }
            }

            foreach (Product::whereIn('id', array_keys($products))->get() as $product) {
                $quantity = (int) $product->offers()->whereHas('supplier', fn ($query) => $query->where('is_active', true))->sum('stock');

                $product->update(['stock' => $quantity]);

                if ($product->offers()->count() > 1) {
                    app(ProductImporter::class)->refreshFromOffers($product);
                }
            }

            return [
                'rows' => count($rows),
                'offers_changed' => $changed,
                'products_changed' => count($products),
                'products_disabled' => $this->disable($supplier, array_keys(array_diff_key($missing, $listed))),
                'products_restored' => $this->restore(array_keys($listed)),
            ];
        });
    }

    protected function disable(Supplier $supplier, array $productIds): int
    {
        $products = Product::whereIn('id', $productIds)
            ->where('is_active', true)
            ->whereDoesntHave('offers', fn (Builder $query) => $query
                ->where('supplier_id', '!=', $supplier->id)
                ->where('stock', '>', 0)
                ->whereHas('supplier', fn (Builder $query) => $query->where('is_active', true)))
            ->get();

        foreach ($products as $product) {
            $product->forceFill(['is_active' => false, 'hidden_by' => self::HIDDEN_BY])->save();
        }

        return $products->count();
    }

    protected function restore(array $productIds): int
    {
        $products = Product::whereIn('id', $productIds)
            ->where('is_active', false)
            ->where('hidden_by', self::HIDDEN_BY)
            ->get();

        foreach ($products as $product) {
            $product->forceFill(['is_active' => true, 'hidden_by' => null])->save();
        }

        return $products->count();
    }
}

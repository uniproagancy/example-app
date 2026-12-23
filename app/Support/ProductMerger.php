<?php

namespace App\Support;

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductOffer;
use App\Models\ProductReview;
use App\Services\Import\ProductImporter;
use DomainException;
use Illuminate\Support\Facades\DB;

class ProductMerger
{
    public const HIDDEN_BY = 'merge';

    public function __construct(protected ProductImporter $importer) {}

    /**
     * @param  iterable<Product>  $duplicates
     */
    public function merge(Product $main, iterable $duplicates): int
    {
        $ids = collect($duplicates)->map(fn (Product $product) => $product->id)->unique()->reject(fn (int $id) => $id === $main->id)->values();

        $merged = DB::transaction(function () use ($main, $ids): int {
            $products = Product::query()->whereKey([$main->id, ...$ids])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $main = $products->get($main->id);

            if (! $main || $main->merged_into_id || $ids->isEmpty() || $products->count() !== $ids->count() + 1) {
                throw new DomainException(__('admin.product_duplicates.invalid'));
            }

            foreach ($products as $product) {
                if ($product->merged_into_id) {
                    throw new DomainException(__('admin.product_duplicates.invalid'));
                }

                if (! $product->offers()->exists()) {
                    throw new DomainException(__('admin.product_duplicates.no_offers', ['sku' => $product->sku]));
                }
            }

            $wasVisible = $products->contains(fn (Product $product) => $product->is_active);

            foreach ($products->except($main->id) as $duplicate) {
                $this->move($duplicate, $main);
            }

            $main->unsetRelation('offers');

            if ($wasVisible && ! $main->is_active) {
                $main->is_active = true;
            }

            $this->importer->refreshFromOffers($main);

            return $ids->count();
        });

        $this->flush([$main->id, ...$ids]);

        return $merged;
    }

    public function split(Product $duplicate): void
    {
        $mainId = $duplicate->merged_into_id;

        if (! $mainId) {
            throw new DomainException(__('admin.product_duplicates.invalid'));
        }

        DB::transaction(function () use ($duplicate, $mainId): void {
            foreach ([ProductOffer::class, OrderItem::class, ProductReview::class] as $model) {
                $model::query()->toBase()
                    ->where('product_id', $mainId)
                    ->where('merged_from_id', $duplicate->id)
                    ->update(['product_id' => $duplicate->id, 'merged_from_id' => null]);
            }

            $duplicate->merged_into_id = null;

            if ($duplicate->hidden_by === self::HIDDEN_BY) {
                $duplicate->is_active = true;
            }

            $duplicate->save();
            $this->importer->refreshFromOffers($duplicate);

            if ($main = Product::withTrashed()->find($mainId)) {
                $this->importer->refreshFromOffers($main);
            }
        });

        $this->flush([$mainId, $duplicate->id]);
    }

    protected function move(Product $duplicate, Product $main): void
    {
        foreach ([ProductOffer::class, OrderItem::class] as $model) {
            $model::query()->toBase()
                ->where('product_id', $duplicate->id)
                ->update(['product_id' => $main->id, 'merged_from_id' => DB::raw("coalesce(merged_from_id, {$duplicate->id})")]);
        }

        ProductReview::query()->toBase()
            ->where('product_id', $duplicate->id)
            ->whereNotIn('user_id', ProductReview::query()->where('product_id', $main->id)->pluck('user_id')->all())
            ->update(['product_id' => $main->id, 'merged_from_id' => DB::raw("coalesce(merged_from_id, {$duplicate->id})")]);

        Product::withTrashed()->where('merged_into_id', $duplicate->id)->update(['merged_into_id' => $main->id]);

        $duplicate->merged_into_id = $main->id;

        if ($duplicate->is_active) {
            $duplicate->is_active = false;
            $duplicate->hidden_by = self::HIDDEN_BY;
        }

        $duplicate->stock = 0;
        $duplicate->save();
    }

    /**
     * @param  list<int>  $productIds
     */
    protected function flush(array $productIds): void
    {
        foreach ($productIds as $id) {
            ProductReview::flush($id);
        }

        Catalog::flush();
    }
}

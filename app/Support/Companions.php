<?php

namespace App\Support;

use App\Http\Middleware\CacheGuestPages;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Companions
{
    public const CACHE_KEY = 'catalog.companions';

    public const LIMIT = 10;

    public const IN_CART = 3;

    public const MINUTES = 10;

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        CacheGuestPages::flush();
    }

    /**
     * @return array<int, array<int, int>>
     */
    public static function map(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn (): array => DB::table('category_companions')
                ->orderBy('position')
                ->orderBy('id')
                ->get(['category_id', 'companion_id'])
                ->groupBy('category_id')
                ->map(fn (Collection $rows) => $rows->pluck('companion_id')->map(fn ($id) => (int) $id)->all())
                ->all());
        } catch (QueryException) {
            return [];
        }
    }

    /**
     * @return array<int, int>
     */
    public static function categoriesFor(int $categoryId): array
    {
        $map = static::map();

        if ($map === []) {
            return [];
        }

        $lineage = [$categoryId, ...CategoryTree::ancestors($categoryId)->pluck('id')->reverse()->all()];

        foreach ($lineage as $id) {
            if (isset($map[$id])) {
                return $map[$id];
            }
        }

        return [];
    }

    /**
     * @param  array<int, int>  $except
     */
    public static function forProduct(array $product, int $limit = self::LIMIT, array $except = []): Collection
    {
        $categories = static::categoriesFor((int) $product['categoryId']);

        if ($categories === []) {
            return collect();
        }

        $ids = Cache::remember(
            'companions:'.$product['id'].':'.md5($product['name'].implode(',', $categories)),
            now()->addMinutes(self::MINUTES),
            fn (): array => static::pick($product, $categories),
        );

        $ids = array_values(array_diff($ids, $except));

        return Catalog::findMany($ids)
            ->sortBy(fn (array $item) => array_search($item['id'], $ids, true))
            ->take($limit)
            ->values();
    }

    public static function forCart(array $lines): Collection
    {
        if ($lines === [] || static::map() === []) {
            return collect();
        }

        $inCart = array_column($lines, 'id');

        return collect($lines)
            ->map(fn (array $line) => Catalog::find($line['id']))
            ->filter()
            ->sortByDesc('price')
            ->flatMap(fn (array $product) => static::forProduct($product, self::IN_CART, $inCart))
            ->unique('id')
            ->take(self::IN_CART)
            ->values();
    }

    /**
     * @param  array<int, int>  $categories
     * @return array<int, int>
     */
    protected static function pick(array $product, array $categories): array
    {
        $models = DeviceModels::in($product['name']);
        $products = Catalog::products();

        $groups = collect($categories)
            ->map(fn (int $id) => CategoryTree::find($id))
            ->filter()
            ->map(fn (array $node) => $products
                ->filter(fn (array $item) => $item['id'] !== $product['id'] && in_array($item['categoryId'], $node['subtree'], true))
                ->map(fn (array $item) => ['id' => $item['id'], 'score' => static::score($item, $product, $models), 'sold' => $item['sold']])
                ->filter(fn (array $item) => $item['score'] !== null)
                ->sortBy([['score', 'desc'], ['sold', 'desc']])
                ->pluck('id')
                ->values()
                ->all())
            ->values();

        $picked = [];

        for ($row = 0; $row < self::LIMIT * 2; $row++) {
            foreach ($groups as $group) {
                if (isset($group[$row])) {
                    $picked[] = $group[$row];
                }
            }
        }

        return array_slice(array_values(array_unique($picked)), 0, self::LIMIT * 2);
    }

    /**
     * @param  array<int, string>  $models
     */
    protected static function score(array $item, array $product, array $models): ?int
    {
        $itemModels = DeviceModels::in($item['name']);

        if ($itemModels !== []) {
            return array_intersect($itemModels, $models) !== [] ? 2 : null;
        }

        return $item['brand'] !== '' && $item['brand'] === $product['brand'] ? 1 : 0;
    }
}

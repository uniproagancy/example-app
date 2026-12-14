<?php

namespace App\Support;

use App\Http\Middleware\CacheGuestPages;
use App\Models\ProductService;
use Illuminate\Support\Facades\Cache;

class ProductServices
{
    public const CACHE_KEY = 'catalog.services';

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        CacheGuestPages::flush();
    }

    /**
     * @return array<int, array{id: int, name: array<string, string>, description: array<string, string>, price: float, categories: array<int, int>}>
     */
    public static function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => ProductService::query()
            ->where('is_active', true)
            ->with('categories:id')
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (ProductService $service) => [
                'id' => $service->id,
                'name' => array_filter((array) $service->name),
                'description' => array_filter((array) $service->description),
                'price' => (float) $service->price,
                'categories' => $service->categories->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ])
            ->filter(fn (array $service) => $service['name'] !== [] && $service['categories'] !== [])
            ->values()
            ->all());
    }

    /**
     * @param  array{categoryId: int|null}  $product
     * @return array<int, array{id: int, name: string, description: string|null, price: float, priceLabel: string}>
     */
    public static function forProduct(array $product): array
    {
        $categoryId = (int) ($product['categoryId'] ?? 0);

        if ($categoryId === 0) {
            return [];
        }

        $services = static::all();

        if ($services === []) {
            return [];
        }

        $lineage = [$categoryId, ...CategoryTree::ancestors($categoryId)->pluck('id')->map(fn ($id) => (int) $id)->all()];

        return collect($services)
            ->filter(fn (array $service) => array_intersect($service['categories'], $lineage) !== [])
            ->map(fn (array $service) => [
                'id' => $service['id'],
                'name' => static::localized($service['name']),
                'description' => static::localized($service['description']) ?: null,
                'price' => $service['price'],
                'priceLabel' => Catalog::money($service['price']),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int>  $serviceIds
     * @return array{ids: array<int, int>, labels: array<int, string>, price: float}
     */
    public static function resolve(array $product, array $serviceIds): array
    {
        $chosen = collect(static::forProduct($product))
            ->filter(fn (array $service) => in_array($service['id'], $serviceIds, true))
            ->sortBy('id')
            ->values();

        return [
            'ids' => $chosen->pluck('id')->all(),
            'labels' => $chosen->map(fn (array $service) => __('shop.services.line', ['name' => $service['name'], 'price' => $service['priceLabel']]))->all(),
            'price' => (float) $chosen->sum('price'),
        ];
    }

    /**
     * @param  array<string, string>  $values
     */
    protected static function localized(array $values): string
    {
        return (string) ($values[app()->getLocale()] ?? $values[Locales::default()] ?? reset($values) ?: '');
    }
}

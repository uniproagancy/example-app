<?php

namespace App\Support;

use App\Http\Middleware\CacheGuestPages;
use App\Models\ProductService;
use App\Models\ProductServicePrice;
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
     * @return array<int, array{id: int, name: array<string, string>, description: array<string, string>, price: float|null, prices: array<int, array{price: float, label: string}>, categories: array<int, int>}>
     */
    public static function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => ProductService::query()
            ->where('is_active', true)
            ->with(['categories:id', 'prices'])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn (ProductService $service) => [
                'id' => $service->id,
                'name' => array_filter((array) $service->name),
                'description' => array_filter((array) $service->description),
                'price' => $service->price === null ? null : (float) $service->price,
                'prices' => static::pricesByProduct($service),
                'categories' => $service->categories->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ])
            ->filter(fn (array $service) => $service['name'] !== [] && $service['categories'] !== [])
            ->values()
            ->all());
    }

    /**
     * @param  array{categoryId: int|null}  $product
     * @return array<int, array{id: int, name: string, description: string|null, tier: string|null, price: float, priceLabel: string}>
     */
    public static function forProduct(array $product): array
    {
        $categoryId = (int) ($product['categoryId'] ?? 0);
        $productId = (int) ($product['id'] ?? 0);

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
            ->map(function (array $service) use ($productId) {
                $tier = $service['prices'][$productId] ?? null;
                $price = $tier['price'] ?? $service['price'];

                if ($price === null) {
                    return null;
                }

                return [
                    'id' => $service['id'],
                    'name' => static::localized($service['name']),
                    'description' => static::localized($service['description']) ?: null,
                    'tier' => $tier['label'] ?? null,
                    'price' => $price,
                    'priceLabel' => Catalog::money($price),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int>  $serviceIds
     * @return array{ids: array<int, int>, labels: array<int, string>, items: array<int, array{name: string, price: float}>, price: float}
     */
    public static function resolve(array $product, array $serviceIds): array
    {
        $chosen = collect(static::forProduct($product))
            ->filter(fn (array $service) => in_array($service['id'], $serviceIds, true))
            ->sortBy('id')
            ->values();

        return [
            'ids' => $chosen->pluck('id')->all(),
            'items' => $chosen->map(fn (array $service) => ['name' => $service['name'], 'price' => $service['price']])->all(),
            'labels' => $chosen->map(fn (array $service) => __('shop.services.line', ['name' => $service['name'], 'price' => $service['priceLabel']]))->all(),
            'price' => (float) $chosen->sum('price'),
        ];
    }

    /**
     * @return array<int, array{price: float, label: string}>
     */
    protected static function pricesByProduct(ProductService $service): array
    {
        $prices = [];

        $service->prices->each(function (ProductServicePrice $tier) use (&$prices): void {
            foreach ($tier->product_ids ?? [] as $productId) {
                $prices[(int) $productId] ??= ['price' => (float) $tier->price, 'label' => $tier->label];
            }
        });

        return $prices;
    }

    /**
     * @param  array<int, int|string>|null  $categoryIds
     * @return array<int, int>
     */
    public static function categoryScope(?array $categoryIds): array
    {
        $nodes = CategoryTree::nodes();

        return collect($categoryIds ?? [])
            ->flatMap(fn ($id) => $nodes->get((int) $id)['subtree'] ?? [(int) $id])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, string>  $values
     */
    protected static function localized(array $values): string
    {
        return (string) ($values[app()->getLocale()] ?? $values[Locales::default()] ?? reset($values) ?: '');
    }
}

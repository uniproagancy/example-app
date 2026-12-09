<?php

namespace App\Services\Import\Drivers\Gldg;

use App\Models\Supplier;
use App\Services\Import\ImageDownloader;
use App\Services\Import\ProductPayload;
use App\Services\Import\TaxonomyResolver;
use App\Support\Figure;

class GldgJson
{
    public const STOCK_LEVELS = ['gt10' => 20, 'le10' => 5];

    protected const SKIPPED_SPECS = ['brand', 'product type'];

    public function __construct(protected Supplier $supplier) {}

    /**
     * @return array{payload: ?ProductPayload, errors: list<string>, seen: array<string, mixed>}
     */
    public function read(string $json): array
    {
        $product = json_decode(trim($json), true);

        if (! is_array($product)) {
            return $this->no(__('admin.import.json_not_json'));
        }

        $code = trim((string) ($product['sku'] ?? ''));

        if (! isset($product['id']) || $code === '') {
            return $this->no(__('admin.import.json_no_product'));
        }

        $name = trim((string) ($product['name'] ?? ''));
        [$price, $previous] = $this->prices($product);
        $errors = [];

        if ($name === '') {
            $errors[] = __('admin.import.json_no_name');
        }

        if ($price <= 0) {
            $errors[] = __('admin.import.json_no_price');
        }

        $general = (array) ($product['attributes']['General information'] ?? []);
        $category = (array) ($product['category'] ?? []);
        $images = $this->images($product);
        $stock = $this->stock($product);

        $seen = [
            'code' => $code,
            'sku' => $this->supplier->code.'-'.$code,
            'name' => $name,
            'category' => trim((string) ($category['name'] ?? '')) ?: null,
            'price' => $price,
            'stock' => $stock,
            'images' => $images,
        ];

        if ($errors !== []) {
            return ['payload' => null, 'errors' => $errors, 'seen' => $seen];
        }

        $locale = $this->supplier->config['locale'] ?? 'ka';

        $payload = new ProductPayload(
            externalId: $code,
            sku: $seen['sku'],
            costPrice: $price,
            oldCostPrice: $previous > $price ? $previous : null,
            stock: $stock,
            brandName: trim((string) ($general['Brand'] ?? '')) ?: null,
            categoryName: TaxonomyResolver::trail($seen['category']),
            translations: [$locale => ['name' => $name]],
            specs: $this->specs($product, $locale),
            images: $images,
        );

        return ['payload' => $payload, 'errors' => [], 'seen' => $seen];
    }

    /**
     * @return array{0: float, 1: float}
     */
    protected function prices(array $product): array
    {
        $dealer = Figure::amount($product['price'] ?? null, Figure::DOT);
        $dealerBefore = Figure::amount($product['price_old'] ?? null, Figure::DOT);

        if (($this->supplier->config['price_from'] ?? 'retail') !== 'retail') {
            return [$dealer, $dealerBefore];
        }

        $retail = Figure::amount($product['rrp'] ?? null, Figure::DOT)
            ?: Figure::amount($product['iapi_price'] ?? null, Figure::DOT)
            ?: round($dealer * (1 + (float) ($this->supplier->config['retail_markup'] ?? 25) / 100), 2);

        return [$retail, Figure::amount($product['rrp_old'] ?? null, Figure::DOT)];
    }

    protected function stock(array $product): int
    {
        $levels = array_replace(self::STOCK_LEVELS, (array) ($this->supplier->config['stock_levels'] ?? []));

        return (int) ($levels[$product['stock_level'] ?? ''] ?? 0);
    }

    /**
     * @return list<string>
     */
    protected function images(array $product): array
    {
        $urls = [];

        foreach ((array) ($product['images'] ?? []) as $image) {
            $sizes = (array) ($image['src'] ?? []);
            krsort($sizes, SORT_NUMERIC);
            $url = trim((string) (reset($sizes) ?: ''));

            if (str_starts_with($url, 'https://') && ! in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        if ($urls === [] && str_starts_with((string) ($product['image_url'] ?? ''), 'https://')) {
            $urls[] = $product['image_url'];
        }

        return array_slice($urls, 0, ImageDownloader::MAX_IMAGES);
    }

    /**
     * @return list<array{name: string, value: string, locale: string, key: bool, filterable: bool, color: null}>
     */
    protected function specs(array $product, string $locale): array
    {
        $specs = [];
        $seen = [];

        foreach ((array) ($product['attributes'] ?? []) as $group) {
            foreach ((array) $group as $name => $value) {
                $name = trim((string) $name);
                $value = is_scalar($value) ? trim((string) $value) : '';
                $key = mb_strtolower($name);

                if ($name === '' || $value === '' || isset($seen[$key]) || in_array($key, self::SKIPPED_SPECS, true)) {
                    continue;
                }

                $seen[$key] = true;
                $specs[] = [
                    'name' => $name,
                    'value' => $value,
                    'locale' => $locale,
                    'key' => false,
                    'filterable' => true,
                    'color' => null,
                ];
            }
        }

        return $specs;
    }

    /**
     * @return array{payload: null, errors: list<string>, seen: array<string, mixed>}
     */
    protected function no(string $why): array
    {
        return ['payload' => null, 'errors' => [$why], 'seen' => []];
    }
}

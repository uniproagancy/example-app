<?php

namespace App\Support;

use Illuminate\Support\Collection;

class Conditioner
{
    public const SIZES = [7000, 9000, 12000, 18000, 24000, 30000, 36000, 48000, 60000];

    public const SUN = ['shade' => 30, 'normal' => 35, 'sunny' => 40];

    public const BTU_PER_WATT = 3.412;

    public const BTU_PER_SQUARE_METER = 330;

    public const TOLERANCE = 0.95;

    public const SMALLEST_COMMON = 9500;

    public const POWER_FILTER = 'gagrilebis-simdzlavre-btu';

    protected const KILOWATT_BRANDS = '/panasonic|daikin|mitsubishi|toshiba|fujitsu/i';

    public static function need(float $area, float $height, string $sun, int $people, bool $topFloor): int
    {
        $watts = $area * $height * (self::SUN[$sun] ?? self::SUN['normal']);
        $watts += max(0, $people - 2) * 100;

        if ($topFloor) {
            $watts *= 1.1;
        }

        return (int) (round($watts * self::BTU_PER_WATT / 100) * 100);
    }

    public static function sizeFor(int $need): ?int
    {
        foreach (self::SIZES as $size) {
            if ($size >= $need * self::TOLERANCE) {
                return $size;
            }
        }

        return null;
    }

    public static function categories(): Collection
    {
        return CategoryTree::nodes()->filter(fn (array $node) => preg_match('/^(?!.*თმ)(?:\S+\s+)?კონდიციონერ/u', $node['title']) === 1);
    }

    public static function isCategory(?int $categoryId): bool
    {
        return $categoryId !== null && static::categories()->contains(fn (array $node) => in_array($categoryId, $node['subtree'], true));
    }

    public static function products(): Collection
    {
        $ids = static::categories()->flatMap(fn (array $node) => $node['subtree'])->unique()->all();

        if ($ids === []) {
            return collect();
        }

        return Catalog::products()
            ->filter(fn (array $product) => in_array($product['categoryId'], $ids, true))
            ->map(fn (array $product) => [...$product, 'btu' => static::capacity($product)])
            ->filter(fn (array $product) => $product['btu'] !== null)
            ->values();
    }

    /**
     * @return array{size: int|null, products: Collection}
     */
    public static function recommend(int $need, int $limit = 12): array
    {
        $size = static::sizeFor($need);

        if ($size === null) {
            return ['size' => null, 'products' => collect()];
        }

        $suitable = static::products()->filter(fn (array $product) => $product['btu'] >= $need * self::TOLERANCE && $product['btu'] <= max($size * 1.2, $need * 2, self::SMALLEST_COMMON));
        $exact = $suitable->filter(fn (array $product) => $product['btu'] <= $size * 1.2);

        return [
            'size' => $size,
            'products' => ($exact->isNotEmpty() ? $exact->sortBy('price') : $suitable->sortBy([['btu', 'asc'], ['price', 'asc']]))->take($limit)->values(),
        ];
    }

    public static function capacity(array $product): ?int
    {
        $candidates = [
            static::fromServices($product['id']),
            static::fromBtu($product['name']),
            static::fromFilter($product),
            static::fromArea($product['name']),
            static::fromModel($product['name'], (string) $product['brand']),
        ];

        foreach ($candidates as $btu) {
            if ($btu !== null && $btu >= 5000 && $btu <= 100000) {
                return $btu;
            }
        }

        return null;
    }

    protected static function fromServices(int $productId): ?int
    {
        foreach (ProductServices::all() as $service) {
            if ($btu = static::fromBtu($service['prices'][$productId]['label'] ?? '')) {
                return $btu;
            }
        }

        return null;
    }

    protected static function fromBtu(string $text): ?int
    {
        return preg_match('/(?<!\d)(\d{1,3})[\s.,]?(\d{3})\s*btu/iu', $text, $match) ? (int) ($match[1].$match[2]) : null;
    }

    protected static function fromFilter(array $product): ?int
    {
        $value = (string) ($product['filters'][self::POWER_FILTER][0] ?? '');

        return preg_match('/^\D*(\d{1,3})[\s.,-]?(\d{3})(?!\d)/', $value, $match) ? (int) ($match[1].$match[2]) : null;
    }

    protected static function fromArea(string $name): ?int
    {
        if (! preg_match('/(?<!\d)(\d{2,3})\s*[-–]\s*(\d{2,3})\s*(?:m²|m2|მ²|მ2|კვ)/iu', $name, $match)) {
            return null;
        }

        $btu = ((int) $match[1] + (int) $match[2]) / 2 * self::BTU_PER_SQUARE_METER;

        return collect(self::SIZES)->sortBy(fn (int $size) => abs($size - $btu))->first();
    }

    protected static function fromModel(string $name, string $brand): ?int
    {
        if (! preg_match_all('/(?<=[A-Z\-\s])(07|09|12|18|20|22|24|25|28|30|35|36|42|48|50|60|70|71)(?=[A-Z\-\/\s]|$)/', mb_strtoupper($name), $matches)) {
            return null;
        }

        $kilowatts = preg_match(self::KILOWATT_BRANDS, $brand.' '.$name) === 1;

        foreach ($matches[1] as $code) {
            $number = (int) $code;

            if (in_array($number, [20, 25, 35, 42, 50, 70, 71], true) || ($kilowatts && $number === 60)) {
                return (int) (round($number * 100 * self::BTU_PER_WATT / 100) * 100);
            }

            return $number * 1000;
        }

        return null;
    }
}

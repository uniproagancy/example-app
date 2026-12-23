<?php

namespace App\Services\Import\Drivers\Icity;

use App\Models\Product;
use App\Models\ProductOffer;
use App\Models\Supplier;
use App\Models\SupplierStock;
use App\Services\Import\HasStockFeed;
use App\Services\Import\ImportsEmptyRows;
use App\Services\Import\ProductImporter;
use App\Services\Import\ProductPayload;
use App\Services\Import\SupplierDriver;
use App\Services\Import\TaxonomyResolver;
use App\Support\Text;
use Illuminate\Support\Str;

class IcityDriver implements HasStockFeed, ImportsEmptyRows, SupplierDriver
{
    protected const BRAND = 'მწარმოებელი';

    protected const BRANDS = ['Jlab Audio' => 'JLab', 'Bang Olufsen' => 'Bang & Olufsen', 'PS5' => 'Sony'];

    protected const APPLE = '/^(?:Apple |iPhone|iPad|iMac|MacBook|AirPods|AirTag|Magic (?:Keyboard|Mouse|Trackpad)|Smart (?:Folio|Keyboard)|MagSafe|Thunderbolt|Lightning|(?:\d+W )?USB.C )/iu';

    protected const NOT_SPECS = ['ლიკვიდაცია', 'აუთლეტი'];

    protected const OUTLET = 'აუთლეტი';

    protected const EVERYTHING = ['ყველა პროდუქცია', 'სხვა'];

    protected const COLORS = ['ფერი', 'სამაჯურის ფერი'];

    protected const SIM = 'სიმ ბარათის ტიპი';

    protected const PROCESSOR = 'პროცესორი';

    protected IcityClient $client;

    public function __construct(public Supplier $supplier)
    {
        $this->client = new IcityClient($supplier->config ?? []);
    }

    public function ids(): iterable
    {
        $items = $this->items(fresh: true);

        $this->syncRows($items);

        return array_map('strval', array_keys($items));
    }

    public function importsEmptyRows(): bool
    {
        return ! ($this->supplier->config['require_stock'] ?? config('import.require_stock', false));
    }

    public function refreshStock(): int
    {
        $items = $this->items(fresh: true);

        $this->syncRows($items);

        $changed = [];

        ProductOffer::where('supplier_id', $this->supplier->id)->chunkById(300, function ($offers) use ($items, &$changed): void {
            foreach ($offers as $offer) {
                $item = $items[(int) $offer->external_id] ?? null;
                $offer->stock = $item ? $this->stock($item) : 0;

                if ($item && $prices = $this->prices($item)) {
                    [$offer->cost_price, $offer->old_cost_price] = $prices;
                }

                if (! $offer->isDirty()) {
                    continue;
                }

                $offer->synced_at = now();
                $offer->save();
                $changed[$offer->product_id] = true;
            }
        });

        foreach (array_chunk(array_keys($changed), 300) as $chunk) {
            foreach (Product::whereIn('id', $chunk)->get() as $product) {
                app(ProductImporter::class)->refreshFromOffers($product);
            }
        }

        return count($items);
    }

    public function fetch(string $externalId): ?ProductPayload
    {
        $feed = $this->client->feed();
        $id = (int) $externalId;
        $item = $feed['variations'][$id] ?? $feed['products'][$id] ?? null;

        if (! $item || ($item['type'] ?? null) === 'variable') {
            return null;
        }

        $parent = $feed['products'][(int) ($item['parent'] ?? 0)] ?? $item;
        $prices = $this->prices($item);

        if (! $prices || $this->isService($parent)) {
            return null;
        }

        $locale = $this->supplier->config['locale'] ?? 'ka';
        $chosen = $this->chosen($parent, $id);
        $description = IcityDescription::read($parent['description'] ?? null);

        return new ProductPayload(
            externalId: $externalId,
            sku: $this->supplier->code.'-'.$externalId,
            costPrice: $prices[0],
            oldCostPrice: $prices[1],
            stock: $this->stock($item),
            brandName: $this->brand($parent),
            categoryName: $this->category($parent),
            translations: [$locale => array_filter([
                'name' => $this->name($parent, $chosen),
                'summary' => IcityDescription::summary($parent['short_description'] ?? null),
                'description' => $description['html'],
            ])],
            specs: $this->specs($parent, $chosen, $description['specs'], $locale),
            images: ($item['images'] ?? []) ?: ($parent['images'] ?? []),
            variantGroup: count($parent['variations'] ?? []) > 1 ? $this->supplier->code.'-'.$parent['id'] : null,
        );
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public function payloadFromRecord(array $record): ?ProductPayload
    {
        $product = (array) $record['product'];
        $variation = is_array($record['variation'] ?? null) ? $record['variation'] : null;

        $this->client->hold([
            'products' => [(int) $product['id'] => $product],
            'variations' => $variation ? [(int) $variation['id'] => $variation] : [],
            'categories' => array_filter((array) ($record['categories'] ?? []), is_array(...)),
            'brands' => array_filter((array) ($record['brands'] ?? []), is_string(...)),
        ]);

        return $this->fetch((string) ($variation['id'] ?? $product['id']));
    }

    /**
     * @param  array<int, int|string>  $listed
     */
    public function retireMissing(array $listed): int
    {
        $listed = array_flip(array_map('strval', $listed));

        $gone = ProductOffer::where('supplier_id', $this->supplier->id)
            ->where('stock', '>', 0)
            ->with('product')
            ->get()
            ->reject(fn (ProductOffer $offer) => isset($listed[$offer->external_id]));

        foreach ($gone as $offer) {
            $offer->update(['stock' => 0, 'synced_at' => now()]);

            if ($offer->product) {
                app(ProductImporter::class)->refreshFromOffers($offer->product);
            }
        }

        return $gone->count();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function items(bool $fresh = false): array
    {
        $feed = $this->client->feed($fresh);
        $products = array_filter($feed['products'], fn (array $product) => ! $this->isService($product));
        $simple = array_filter($products, fn (array $product) => ($product['type'] ?? null) !== 'variable');
        $variations = array_filter($feed['variations'], fn (array $variation) => isset($products[(int) $variation['parent']]));

        return $simple + $variations;
    }

    protected function syncRows(array $items): void
    {
        $products = $this->client->feed()['products'];
        $now = now();
        $rows = [];

        foreach ($items as $id => $item) {
            $parent = $products[(int) ($item['parent'] ?? 0)] ?? $item;

            $rows[] = [
                'supplier_id' => $this->supplier->id,
                'external_id' => (string) $id,
                'quantity' => $this->stock($item),
                'data' => json_encode(array_filter([
                    'category' => $this->category($parent),
                    'code' => $item['sku'] ?? null,
                ]), JSON_UNESCAPED_UNICODE),
                'synced_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            SupplierStock::upsert($chunk, ['supplier_id', 'external_id'], ['quantity', 'data', 'synced_at', 'updated_at']);
        }

        $listed = array_flip(array_map('strval', array_keys($items)));

        ProductOffer::where('supplier_id', $this->supplier->id)->pluck('external_id')
            ->merge(SupplierStock::where('supplier_id', $this->supplier->id)->pluck('external_id'))
            ->unique()
            ->reject(fn ($id) => isset($listed[(string) $id]))
            ->chunk(500)
            ->each(fn ($chunk) => SupplierStock::upsert(
                $chunk->map(fn ($id) => [
                    'supplier_id' => $this->supplier->id,
                    'external_id' => (string) $id,
                    'quantity' => 0,
                    'synced_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->all(),
                ['supplier_id', 'external_id'],
                ['quantity', 'synced_at', 'updated_at'],
            ));
    }

    protected function stock(array $item): int
    {
        return ($item['is_in_stock'] ?? false) && $this->prices($item) ? (int) ($this->supplier->config['stock_units'] ?? 5) : 0;
    }

    /**
     * @return array{0: float, 1: ?float}|null
     */
    protected function prices(array $item): ?array
    {
        $divisor = 10 ** (int) ($item['prices']['currency_minor_unit'] ?? 0);
        $price = (float) ($item['prices']['price'] ?? 0) / $divisor;
        $regular = (float) ($item['prices']['regular_price'] ?? 0) / $divisor;

        return $price > 0 ? [$price, $regular > $price ? $regular : null] : null;
    }

    /**
     * @return array<string, string>
     */
    protected function chosen(array $parent, int $variationId): array
    {
        $variation = collect($parent['variations'] ?? [])->firstWhere('id', $variationId);
        $terms = collect($parent['attributes'] ?? [])->keyBy('name');
        $chosen = [];

        foreach ($variation['attributes'] ?? [] as $attribute) {
            $value = (string) ($attribute['value'] ?? '');
            $term = collect($terms[$attribute['name']]['terms'] ?? [])
                ->first(fn (array $term) => in_array($value, [$term['slug'] ?? null, $term['name'] ?? null], true));
            $value = IcityDescription::text($term['name'] ?? rawurldecode($value));

            if ($value !== '') {
                $chosen[$this->label($attribute['name'])] = $value;
            }
        }

        return $chosen;
    }

    protected function label(string $name): string
    {
        return preg_replace('/^აირჩიე /u', '', rtrim(IcityDescription::text($name), ' :'));
    }

    /**
     * @param  array<string, string>  $chosen
     */
    protected function name(array $parent, array $chosen): string
    {
        $name = IcityDescription::text($parent['name'] ?? '');

        $rank = fn (string $label) => match (true) {
            in_array($label, self::COLORS, true) => 1,
            $label === self::SIM => 2,
            default => 0,
        };

        uksort($chosen, fn (string $a, string $b) => $rank($a) <=> $rank($b));

        foreach ($chosen as $label => $value) {
            $words = $label === self::PROCESSOR ? preg_replace('/\b(?:apple|chip|bionic)\b/iu', '', $value) : $value;
            $words = Text::words($words);

            if ($words !== '' && ! str_contains(' '.Text::words($name).' ', ' '.$words.' ')) {
                $name .= ' '.$value;
            }
        }

        return $this->isOutlet($parent) ? $name.' ('.self::OUTLET.')' : $name;
    }

    /**
     * @param  array<string, string>  $chosen
     * @param  array<int, array{name: string, value: string}>  $described
     * @return array<int, array<string, mixed>>
     */
    protected function specs(array $parent, array $chosen, array $described, string $locale): array
    {
        $pairs = [];

        foreach ($parent['attributes'] ?? [] as $attribute) {
            $label = $this->label($attribute['name']);

            if ($label === self::BRAND || in_array($label, self::NOT_SPECS, true) || ($attribute['has_variations'] ?? false)) {
                continue;
            }

            $pairs[$label] = implode(', ', array_map(fn (array $term) => IcityDescription::text($term['name']), $attribute['terms'] ?? []));
        }

        $pairs = [...$pairs, ...$chosen];
        $rows = [];

        foreach ($pairs as $label => $value) {
            foreach ($this->capacity($label, $value) as $name => $meaning) {
                $rows[$name] = ['value' => $meaning, 'key' => true];
            }
        }

        foreach ($described as $spec) {
            $rows[$spec['name']] ??= ['value' => $spec['value'], 'key' => false];
        }

        return collect($rows)
            ->filter(fn (array $row) => $row['value'] !== '')
            ->map(fn (array $row, string $name) => [
                'name' => $name,
                'value' => $row['value'],
                'locale' => $locale,
                'key' => $row['key'],
                'filterable' => $row['key'],
                'color' => null,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    protected function capacity(string $label, string $value): array
    {
        if (preg_match('~^(\d+)\s*GB\s*/\s*(\d+)\s*(GB|TB)$~i', $value, $match)) {
            return ['ოპერატიული მეხსიერება' => $match[1].' GB', 'შიდა მეხსიერება' => $match[2].' '.strtoupper($match[3])];
        }

        if (preg_match('~^(\d+)\s*(GB|TB)$~i', $value, $match)) {
            return ['შიდა მეხსიერება' => $match[1].' '.strtoupper($match[2])];
        }

        return [$label => $value];
    }

    protected function brand(array $product): ?string
    {
        $named = collect($product['attributes'] ?? [])->firstWhere('name', self::BRAND)['terms'][0]['name'] ?? null;

        if ($named) {
            return $this->brandName($named);
        }

        $name = IcityDescription::text($product['name'] ?? '');

        foreach ($this->knownBrands() as $brand) {
            if (Str::startsWith(mb_strtolower($name), mb_strtolower($brand).' ')) {
                return $brand;
            }
        }

        return preg_match(self::APPLE, $name) ? 'Apple' : null;
    }

    protected function brandName(string $name): string
    {
        $name = IcityDescription::text($name);

        return self::BRANDS[$name] ?? preg_replace('/^By /i', '', $name);
    }

    /**
     * @return array<int, string>
     */
    protected function knownBrands(): array
    {
        $feed = $this->client->feed();

        return collect($feed['products'])
            ->flatMap(fn (array $product) => $product['attributes'] ?? [])
            ->where('name', self::BRAND)
            ->flatMap(fn (array $attribute) => array_column($attribute['terms'] ?? [], 'name'))
            ->merge($feed['brands'] ?? [])
            ->unique()
            ->map($this->brandName(...))
            ->values()
            ->all();
    }

    protected function category(array $product): ?string
    {
        $best = [];

        foreach ($product['categories'] ?? [] as $id) {
            $path = array_values(array_diff($this->path((int) $id), self::EVERYTHING));

            if (count($path) > count($best)) {
                $best = $path;
            }
        }

        return TaxonomyResolver::trail(...array_slice($best, 0, (int) ($this->supplier->config['category_depth'] ?? 3)));
    }

    /**
     * @return array<int, string>
     */
    protected function path(int $id): array
    {
        $categories = $this->client->feed()['categories'];
        $path = [];

        while (isset($categories[$id]) && count($path) < 10) {
            array_unshift($path, IcityDescription::text($categories[$id]['name']));
            $id = $categories[$id]['parent'];
        }

        return $path;
    }

    protected function isOutlet(array $product): bool
    {
        return $this->under($product, [self::OUTLET]);
    }

    protected function isService(array $product): bool
    {
        return $this->under($product, (array) ($this->supplier->config['skip_categories'] ?? ['სერვისი', 'პროგრამული მომსახურება']));
    }

    protected function under(array $product, array $names): bool
    {
        foreach ($product['categories'] ?? [] as $id) {
            if (array_intersect($this->path((int) $id), $names)) {
                return true;
            }
        }

        return false;
    }
}

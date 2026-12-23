<?php

namespace App\Services\Import\Drivers\Icity;

use App\Services\Import\SourceUnavailable;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class IcityClient
{
    protected const CACHE_KEY = 'import:icity:feed';

    protected const PER_PAGE = 100;

    protected const AT_ONCE = 6;

    protected const MEMO_SECONDS = 300;

    protected const FIELDS = 'id,name,parent,type,sku,description,short_description,prices,images,categories,attributes,variations,is_in_stock';

    protected ?array $memo = null;

    protected int $memoAt = 0;

    protected bool $held = false;

    public function __construct(protected array $config = []) {}

    public function hold(array $feed): void
    {
        $this->memo = $feed;
        $this->held = true;
    }

    /**
     * @return array{products: array<int, array<string, mixed>>, variations: array<int, array<string, mixed>>, categories: array<int, array{name: string, parent: int}>}
     */
    public function feed(bool $fresh = false): array
    {
        if ($this->held) {
            return $this->memo;
        }

        if (! $fresh && $this->memo !== null && now()->timestamp - $this->memoAt < self::MEMO_SECONDS) {
            return $this->memo;
        }

        $feed = $fresh ? null : $this->cached();

        if ($feed === null) {
            $feed = $this->download();

            Cache::put(self::CACHE_KEY, base64_encode(gzcompress(json_encode($feed, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))), now()->addHours(12));
        }

        $this->memoAt = now()->timestamp;

        return $this->memo = $feed;
    }

    protected function cached(): ?array
    {
        $packed = Cache::get(self::CACHE_KEY);

        if (! is_string($packed)) {
            return null;
        }

        $json = @gzuncompress((string) base64_decode($packed, true));

        return $json === false ? null : json_decode($json, true);
    }

    protected function download(): array
    {
        $products = $this->all('products', ['catalog_visibility' => 'catalog', 'orderby' => 'id', 'order' => 'asc', '_fields' => self::FIELDS]);
        $variations = $this->all('products', ['type' => 'variation', 'orderby' => 'id', 'order' => 'asc', '_fields' => self::FIELDS]);
        $categories = $this->all('products/categories', ['_fields' => 'id,name,parent']);

        if ($products === []) {
            throw new SourceUnavailable('iCity returned an empty catalogue.');
        }

        return [
            'products' => $products,
            'variations' => $variations,
            'categories' => array_map(fn (array $category) => [
                'name' => (string) ($category['name'] ?? ''),
                'parent' => (int) ($category['parent'] ?? 0),
            ], $categories),
        ];
    }

    protected function slim(array $item): array
    {
        if (! isset($item['prices'])) {
            return $item;
        }

        $item['images'] = array_values(array_filter(array_column((array) ($item['images'] ?? []), 'src')));
        $item['categories'] = array_column((array) ($item['categories'] ?? []), 'id');
        $item['prices'] = array_intersect_key((array) ($item['prices'] ?? []), array_flip(['price', 'regular_price', 'currency_minor_unit']));

        return $item;
    }

    protected function all(string $path, array $query): array
    {
        $first = $this->request()->get($this->address($path), [...$query, 'per_page' => self::PER_PAGE, 'page' => 1]);
        $items = $this->items($first);
        $pages = (int) $first->header('X-WP-TotalPages');
        $total = (int) $first->header('X-WP-Total');

        foreach (array_chunk($pages > 1 ? range(2, $pages) : [], self::AT_ONCE) as $chunk) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn (int $page) => $this->configure($pool->as((string) $page))
                    ->get($this->address($path), [...$query, 'per_page' => self::PER_PAGE, 'page' => $page]),
                $chunk,
            ));

            foreach ($chunk as $page) {
                $items += $this->items($responses[(string) $page] ?? null);
            }
        }

        if (count($items) < $total) {
            throw new SourceUnavailable('iCity returned '.count($items)." of {$total} rows. Nothing was changed.");
        }

        return $items;
    }

    protected function items(mixed $response): array
    {
        if (! $response instanceof Response) {
            throw new SourceUnavailable('iCity did not answer.');
        }

        if (! $response->successful() || ! is_array($response->json())) {
            throw new SourceUnavailable('iCity refused the request (HTTP '.$response->status().').', $response->status());
        }

        return array_map($this->slim(...), array_column($response->json(), null, 'id'));
    }

    protected function address(string $path): string
    {
        return rtrim((string) ($this->config['base_url'] ?? 'https://icity.ge'), '/').'/wp-json/wc/store/v1/'.$path;
    }

    protected function request(): mixed
    {
        return $this->configure(Http::createPendingRequest());
    }

    protected function configure(mixed $request): mixed
    {
        return $request
            ->timeout((int) ($this->config['timeout'] ?? 60))
            ->connectTimeout(10)
            ->retry(2, 1500, throw: false)
            ->acceptJson()
            ->withHeaders(['User-Agent' => (string) config('import.user_agent')]);
    }
}

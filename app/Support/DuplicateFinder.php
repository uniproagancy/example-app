<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductDuplicate;
use App\Services\Import\VariantKey;
use Illuminate\Support\Facades\DB;

class DuplicateFinder
{
    public const MIN_SCORE = 60;

    protected const MODEL_WORDS = ['pro', 'max', 'plus', 'ultra', 'mini', 'lite', 'fe', 'air', 'se', 'edge', 'fold', 'flip', 'slim', 'xl'];

    protected const NOISE = ['3g', '4g', '5g', 'lte', 'smartphone', 'phone', 'mobile', 'laptop', 'notebook', 'tablet', 'tv', 'new', 'with', 'and', 'the', 'for'];

    protected const COLOURS = [
        'შავი' => 'black', 'თეთრი' => 'white', 'ნაცრისფერი' => 'gray', 'ვერცხლისფერი' => 'silver', 'ოქროსფერი' => 'gold',
        'ლურჯი' => 'blue', 'ცისფერი' => 'blue', 'მწვანე' => 'green', 'წითელი' => 'red', 'ვარდისფერი' => 'pink', 'იისფერი' => 'purple',
        'ყვითელი' => 'yellow', 'ნარინჯისფერი' => 'orange', 'ყავისფერი' => 'brown', 'შინდისფერი' => 'burgundy', 'ბეჟი' => 'beige',
        'shavi' => 'black', 'tetri' => 'white', 'nacrisperi' => 'gray', 'vertskhlisperi' => 'silver', 'okrosperi' => 'gold',
        'lurji' => 'blue', 'mtsvane' => 'green', 'tsiteli' => 'red', 'shindisperi' => 'burgundy',
        'grey' => 'gray', 'golden' => 'gold', 'violet' => 'purple', 'titan' => 'titanium',
    ];

    public function scan(): int
    {
        $found = $this->pairs();

        DB::transaction(function () use ($found): void {
            $now = now();
            $keep = [];

            foreach (array_chunk($found, 200) as $chunk) {
                ProductDuplicate::query()->upsert(array_map(fn (array $pair) => [
                    'first_id' => $pair['first'],
                    'second_id' => $pair['second'],
                    'score' => $pair['score'],
                    'differences' => json_encode($pair['differences'], JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk), ['first_id', 'second_id'], ['score', 'differences', 'updated_at']);
            }

            foreach ($found as $pair) {
                $keep[$pair['first'].'-'.$pair['second']] = true;
            }

            $stale = ProductDuplicate::query()->whereNull('dismissed_at')->get(['id', 'first_id', 'second_id'])
                ->reject(fn (ProductDuplicate $row) => isset($keep[$row->first_id.'-'.$row->second_id]))
                ->modelKeys();

            foreach (array_chunk($stale, 500) as $chunk) {
                ProductDuplicate::query()->whereKey($chunk)->delete();
            }
        });

        return ProductDuplicate::query()->pending()->count();
    }

    /**
     * @return list<array{first: int, second: int, score: int, differences: list<string>}>
     */
    public function pairs(): array
    {
        $suppliers = [];

        foreach (DB::table('product_offers')->select('product_id', 'supplier_id')->distinct()->cursor() as $row) {
            $suppliers[$row->product_id][$row->supplier_id] = true;
        }

        $buckets = [];

        $rows = Product::query()
            ->toBase()
            ->join('product_translations as names', fn ($join) => $join->on('names.product_id', '=', 'products.id')->where('names.locale', 'ka'))
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->whereNull('products.merged_into_id')
            ->orderBy('products.id')
            ->select('products.id', 'names.name', 'brands.name as brand')
            ->cursor();

        foreach ($rows as $row) {
            if (! isset($suppliers[$row->id])) {
                continue;
            }

            $signature = $this->signature((string) $row->name, $row->brand);

            if ($signature) {
                $buckets[$signature['bucket']][(int) $row->id] = $signature;
            }
        }

        $pairs = [];

        foreach ($buckets as $products) {
            $ids = array_keys($products);

            foreach ($ids as $index => $first) {
                foreach (array_slice($ids, $index + 1) as $second) {
                    if (array_intersect_key($suppliers[$first], $suppliers[$second])) {
                        continue;
                    }

                    if ($match = $this->compare($products[$first], $products[$second])) {
                        $pairs[] = ['first' => $first, 'second' => $second, ...$match];
                    }
                }
            }
        }

        return $pairs;
    }

    /**
     * @return array{bucket: string, tokens: list<string>, storage: list<string>, colours: list<string>}|null
     */
    public function signature(string $name, ?string $brand): ?array
    {
        $name = mb_strtolower($name);
        $name = (string) preg_replace('/(\d+)\s*(?:gb)?\s*[\/+]\s*(\d+)\s*(gb|tb)\b/u', '$1gb $2$3', $name);
        $name = VariantKey::normalise($name);
        $name = (string) preg_replace('/(?<=^|\s)(\d+)\s(gb|tb|mm)(?=\s|$)/u', '$1$2', $name);
        $brandTokens = explode(' ', VariantKey::normalise((string) $brand));

        $tokens = [];
        $storage = [];
        $colours = [];

        foreach (array_unique(explode(' ', $name)) as $token) {
            $token = self::COLOURS[$token] ?? $token;

            if (in_array($token, VariantKey::COLOURS, true)) {
                $colours[] = $token;
            } elseif (preg_match('/^\d+(?:gb|tb)$/', $token)) {
                $storage[] = $token;
            } elseif ($token !== '' && ! preg_match('/\p{Georgian}/u', $token) && ! in_array($token, $brandTokens, true) && ! in_array($token, self::NOISE, true)) {
                $tokens[] = $token;
            }
        }

        sort($tokens);
        sort($storage);
        sort($colours);

        if ($tokens === [] || mb_strlen(implode('', $tokens)) < 3) {
            return null;
        }

        $strict = array_values(array_filter($tokens, fn (string $token) => preg_match('/\d/', $token) || in_array($token, self::MODEL_WORDS, true)));
        $hasNumber = (bool) preg_match('/\d/', implode('', $strict));

        return [
            'bucket' => implode(' ', $brandTokens).'|'.implode(' ', $hasNumber ? $strict : $tokens),
            'tokens' => $tokens,
            'storage' => $storage,
            'colours' => array_values(array_unique($colours)),
        ];
    }

    /**
     * @param  array{tokens: list<string>, storage: list<string>, colours: list<string>}  $a
     * @param  array{tokens: list<string>, storage: list<string>, colours: list<string>}  $b
     * @return array{score: int, differences: list<string>}|null
     */
    public function compare(array $a, array $b): ?array
    {
        if ($a['colours'] && $b['colours'] && ! array_intersect($a['colours'], $b['colours'])) {
            return null;
        }

        if ($a['storage'] && $b['storage'] && array_diff($a['storage'], $b['storage']) && array_diff($b['storage'], $a['storage'])) {
            return null;
        }

        $left = [...$a['tokens'], ...$a['storage'], ...$a['colours']];
        $right = [...$b['tokens'], ...$b['storage'], ...$b['colours']];
        $differences = array_values(array_unique([...array_diff($left, $right), ...array_diff($right, $left)]));
        $score = (int) round(100 * count(array_intersect($left, $right)) / max(1, count(array_unique([...$left, ...$right]))));

        return $score >= self::MIN_SCORE ? ['score' => $score, 'differences' => $differences] : null;
    }
}

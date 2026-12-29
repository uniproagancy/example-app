<?php

namespace App\Support;

class DeviceModels
{
    protected const VARIANT = '(pro\s*max|pro\s*plus|pro\+|pro|plus|\+|ultra|mini|lite|fe|edge|max|air|e(?![a-z0-9]))?';

    protected const OTHERS = 'redmi\s*note|redmi|poco|xiaomi|pixel|honor|huawei|tecno|infinix|realme|oneplus|nothing\s*phone|motorola|oppo|vivo';

    /**
     * @return array<int, string>
     */
    public static function in(?string $name): array
    {
        $text = mb_strtolower((string) $name);
        $variant = self::VARIANT;
        $found = [];

        if (preg_match_all('/iphone\s*(?:\d{1,2}|xs|xr|x|se|air)(?![0-9]).*/u', $text, $tails)) {
            foreach ($tails[0] as $tail) {
                preg_match_all('/(?:iphone\s*|\G\s*[\/,&]\s*)(\d{1,2}|xs|xr|x|se|air)(?![0-9])\s*'.$variant.'/u', $tail, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $found[] = static::key('iphone', $match[1], $match[2] ?? '');
                }
            }
        }

        preg_match_all('/(?:galaxy|samsung)\s*(?:galaxy\s*)?(?:z\s*)?(fold|flip|[a-z]{1,2})\s*-?(\d{1,3})(?![a-z0-9]*\d)\s*'.$variant.'/u', $text, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $found[] = static::key('galaxy', $match[1].$match[2], $match[3] ?? '');
        }

        preg_match_all('/('.self::OTHERS.')\s*([a-z]{0,2}\d{1,3}[a-z]?)(?![a-z0-9])\s*'.$variant.'/u', $text, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $found[] = static::key($match[1], $match[2], $match[3] ?? '');
        }

        preg_match_all('/ipad\s*(pro|air|mini)?\s*(\d{1,2}(?:\.\d)?)?/u', $text, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $found[] = static::key('ipad', $match[1] ?? '', $match[2] ?? '');
        }

        return array_values(array_unique($found));
    }

    protected static function key(string ...$parts): string
    {
        return (string) preg_replace('/\s+/', '', str_replace('+', 'plus', implode('', $parts)));
    }
}

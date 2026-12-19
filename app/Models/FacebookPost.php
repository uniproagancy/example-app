<?php

namespace App\Models;

use Database\Factories\FacebookPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'position', 'last_posted_at', 'posts_count', 'last_post_id', 'last_error'])]
class FacebookPost extends Model
{
    /** @use HasFactory<FacebookPostFactory> */
    use HasFactory;

    public const ENABLED = 'facebook_autopost_enabled';

    public const PER_DAY = 'facebook_autopost_per_day';

    public const TIME = 'facebook_autopost_time';

    public const LAST_RUN = 'facebook_autopost_last_run';

    public const MAX_PER_DAY = 10;

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'last_posted_at' => 'datetime',
            'posts_count' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public static function isEnabled(): bool
    {
        return Setting::get(self::ENABLED) === '1';
    }

    public static function perDay(): int
    {
        return max(1, min(self::MAX_PER_DAY, (int) Setting::get(self::PER_DAY, '1')));
    }

    public static function postingTime(): string
    {
        $time = (string) Setting::get(self::TIME, '12:00');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) ? $time : '12:00';
    }
}

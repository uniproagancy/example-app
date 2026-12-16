<?php

namespace App\Models;

use App\Http\Middleware\CacheGuestPages;
use Database\Factories\ProductReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

#[Fillable(['product_id', 'user_id', 'rating', 'body', 'is_approved', 'approved_at'])]
class ProductReview extends Model
{
    /** @use HasFactory<ProductReviewFactory> */
    use HasFactory;

    public const MAX_BODY = 1500;

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_approved' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProductReview $review): void {
            if ($review->isDirty('is_approved')) {
                $review->approved_at = $review->is_approved ? now() : null;
            }
        });

        static::saved(fn (ProductReview $review) => static::flush($review->product_id));
        static::deleted(fn (ProductReview $review) => static::flush($review->product_id));
    }

    public static function flush(int $productId): void
    {
        Cache::forget(static::summaryKey($productId));
        CacheGuestPages::flush();
    }

    public static function summaryKey(int $productId): string
    {
        return "reviews.summary.$productId";
    }

    /**
     * @return array{count: int, average: float}
     */
    public static function summaryFor(int $productId): array
    {
        return Cache::rememberForever(static::summaryKey($productId), function () use ($productId): array {
            $row = static::query()->approved()->where('product_id', $productId)
                ->selectRaw('count(*) as total, avg(rating) as average')
                ->first();

            return ['count' => (int) $row?->total, 'average' => round((float) $row?->average, 1)];
        });
    }

    public static function canReview(?User $user, int $productId): bool
    {
        if (! $user) {
            return false;
        }

        return $user->orders()
            ->where('status', 'completed')
            ->whereHas('items', fn (Builder $query) => $query->where('product_id', $productId))
            ->exists();
    }

    public function scopeApproved(Builder $query): void
    {
        $query->where('is_approved', true);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function authorName(): string
    {
        $parts = preg_split('/\s+/u', trim((string) $this->user?->name)) ?: [];
        $first = $parts[0] ?? '';
        $last = isset($parts[1]) ? mb_substr($parts[1], 0, 1).'.' : '';

        return trim($first.' '.$last) ?: __('product.reviews.anonymous');
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Support\HomeContent;
use App\Support\Html;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

#[Fillable(['slug', 'title', 'text', 'body', 'button_label', 'button_url', 'image', 'position', 'is_active', 'starts_at', 'ends_at'])]
class Offer extends Model
{
    use HasFactory;
    use LogsActivity;
    use SoftDeletes;

    public const CACHE_KEY = 'offers.all';

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'text' => 'array',
            'body' => 'array',
            'button_label' => 'array',
            'position' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    /**
     * @return Collection<int, array{id: int, slug: string, title: ?string, text: ?string, body: string, image: ?string, url: string, dates: ?string, isEnded: bool, buttonLabel: string, buttonUrl: ?string}>
     */
    public static function listing(): Collection
    {
        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn () => static::query()
                ->where('is_active', true)
                ->orderBy('position')
                ->orderByDesc('id')
                ->toBase()
                ->get(['id', 'slug', 'title', 'text', 'body', 'button_label', 'button_url', 'image', 'starts_at', 'ends_at'])
                ->map(fn ($row) => (array) $row)
                ->all());
        } catch (QueryException) {
            return collect();
        }

        return collect($rows)
            ->reject(fn (array $row) => $row['starts_at'] && Carbon::parse($row['starts_at'])->isFuture())
            ->map(fn (array $row) => static::present($row))
            ->sortBy('isEnded')
            ->values();
    }

    public static function findVisible(string $slug): ?array
    {
        return static::listing()->firstWhere('slug', $slug);
    }

    public static function dates(?string $startsAt, ?string $endsAt): ?string
    {
        $format = fn (string $date): string => Carbon::parse($date)->locale(app()->getLocale())->translatedFormat('j M Y');

        return match (true) {
            $startsAt && $endsAt => $format($startsAt).' – '.$format($endsAt),
            (bool) $endsAt => __('pages.promotions.until', ['date' => Carbon::parse($endsAt)->format('d.m.Y')]),
            (bool) $startsAt => __('pages.offers.from', ['date' => $format($startsAt)]),
            default => null,
        };
    }

    protected static function present(array $row): array
    {
        $url = $row['button_url'];

        return [
            'id' => (int) $row['id'],
            'slug' => $row['slug'],
            'title' => HomeContent::localized($row['title']),
            'text' => HomeContent::localized($row['text']),
            'body' => Html::clean(HomeContent::localized($row['body'])),
            'image' => $row['image'] ? Storage::disk('public')->url($row['image']) : null,
            'url' => route('offers.show', ['offer' => $row['slug']]),
            'dates' => static::dates($row['starts_at'], $row['ends_at']),
            'isEnded' => $row['ends_at'] && Carbon::parse($row['ends_at'])->isPast(),
            'buttonLabel' => HomeContent::localized($row['button_label']) ?: __('pages.offers.button'),
            'buttonUrl' => $url && str_starts_with($url, '/') ? LaravelLocalization::localizeUrl($url) : ($url ?: null),
        ];
    }
}

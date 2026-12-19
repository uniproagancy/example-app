<?php

namespace App\Services\Facebook;

use App\Models\FacebookPost;
use App\Models\Setting;
use App\Support\Catalog;
use App\Support\Redact;
use GdImage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class PagePublisher
{
    public const TIMEOUT = 60;

    public const MAX_UPLOAD_BYTES = 4_000_000;

    public function pageId(): ?string
    {
        return trim((string) config('services.facebook.page_id')) ?: null;
    }

    public function configured(): bool
    {
        return $this->pageId() !== null && filled(config('services.facebook.page_token'));
    }

    public function isDue(?Carbon $now = null): bool
    {
        $now ??= now();

        return FacebookPost::isEnabled()
            && $this->configured()
            && Setting::get(FacebookPost::LAST_RUN) !== $now->toDateString()
            && $now->format('H:i') >= FacebookPost::postingTime();
    }

    public function nextPostAt(?Carbon $now = null): Carbon
    {
        $now ??= now();
        [$hour, $minute] = array_map('intval', explode(':', FacebookPost::postingTime()));
        $today = $now->copy()->setTime($hour, $minute);

        return Setting::get(FacebookPost::LAST_RUN) === $now->toDateString() ? $today->addDay() : $today;
    }

    /**
     * @return array{posted: int, failed: int, skipped: int}
     */
    public function runDaily(bool $force = false): array
    {
        if (! $force && ! $this->isDue()) {
            return ['posted' => 0, 'failed' => 0, 'skipped' => 0];
        }

        Setting::put(FacebookPost::LAST_RUN, now()->toDateString());

        return $this->postNext(FacebookPost::perDay());
    }

    /**
     * @return array{posted: int, failed: int, skipped: int}
     */
    public function postNext(int $count): array
    {
        $result = ['posted' => 0, 'failed' => 0, 'skipped' => 0];

        $queue = FacebookPost::query()
            ->orderByRaw('last_posted_at is not null')
            ->orderBy('last_posted_at')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        foreach ($queue as $entry) {
            if ($result['posted'] >= $count) {
                break;
            }

            $product = Catalog::find($entry->product_id);

            if (! $product || ! $product['inStock']) {
                $result['skipped']++;

                continue;
            }

            $this->post($entry) ? $result['posted']++ : $result['failed']++;
        }

        return $result;
    }

    public function post(FacebookPost $entry): bool
    {
        try {
            $postId = $this->publish($entry->product_id);
        } catch (Throwable $e) {
            $entry->update(['last_error' => mb_substr(Redact::secrets($e->getMessage()), 0, 1000)]);
            Log::warning('facebook page post failed', ['product_id' => $entry->product_id, 'error' => Redact::secrets($e->getMessage())]);

            return false;
        }

        $entry->update([
            'last_posted_at' => now(),
            'posts_count' => $entry->posts_count + 1,
            'last_post_id' => $postId,
            'last_error' => null,
        ]);

        return true;
    }

    public function publish(int $productId): string
    {
        if (! $this->configured()) {
            throw new RuntimeException(__('admin.facebook_posts.not_configured'));
        }

        $product = Catalog::find($productId) ?? throw new RuntimeException(__('admin.facebook_posts.unavailable'));
        $message = $this->message($product);
        $photo = $this->photo($productId);
        $request = Http::timeout(self::TIMEOUT);
        $token = (string) config('services.facebook.page_token');

        $response = $photo
            ? $request->attach('source', $photo['bytes'], $photo['name'])->post($this->endpoint('photos'), ['caption' => $message, 'access_token' => $token])
            : $request->asForm()->post($this->endpoint('feed'), ['message' => $message, 'link' => $product['url'], 'access_token' => $token]);

        $postId = $response->json('post_id') ?? $response->json('id');

        if (! $response->successful() || ! $postId) {
            throw new RuntimeException((string) ($response->json('error.message') ?? 'HTTP '.$response->status()));
        }

        return (string) $postId;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    public function message(array $product): string
    {
        $title = Catalog::productTitle($product['brand'] ?? null, $product['name'] ?? null);
        $price = $product['oldLabel']
            ? __('admin.facebook_posts.caption_sale', ['price' => $product['priceLabel'], 'old' => $product['oldLabel']])
            : __('admin.facebook_posts.caption_price', ['price' => $product['priceLabel']]);

        return implode("\n\n", array_filter([
            $title,
            $product['subtitle'] ?? null,
            $price,
            __('admin.facebook_posts.caption_link', ['url' => $product['url']]),
        ]));
    }

    public function endpoint(string $edge): string
    {
        return sprintf('https://graph.facebook.com/%s/%s/%s', config('services.facebook.api_version'), $this->pageId(), $edge);
    }

    /**
     * @return array{bytes: string, name: string}|null
     */
    public function photo(int $productId): ?array
    {
        $path = DB::table('product_images')->where('product_id', $productId)->orderBy('position')->orderBy('id')->value('path');
        $disk = Storage::disk('public');

        if (! $path || ! $disk->exists($path)) {
            return null;
        }

        $bytes = (string) $disk->get($path);
        $mime = @getimagesizefromstring($bytes)['mime'] ?? null;

        if (in_array($mime, ['image/jpeg', 'image/png'], true) && strlen($bytes) <= self::MAX_UPLOAD_BYTES) {
            return ['bytes' => $bytes, 'name' => $mime === 'image/png' ? 'product.png' : 'product.jpg'];
        }

        $jpeg = $this->toJpeg($bytes);

        return $jpeg !== null ? ['bytes' => $jpeg, 'name' => 'product.jpg'] : null;
    }

    protected function toJpeg(string $bytes): ?string
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return null;
        }

        $source = @imagecreatefromstring($bytes);

        if (! $source instanceof GdImage) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

        ob_start();
        $written = imagejpeg($canvas, null, 90);
        $jpeg = (string) ob_get_clean();

        imagedestroy($source);
        imagedestroy($canvas);

        return $written && $jpeg !== '' ? $jpeg : null;
    }
}

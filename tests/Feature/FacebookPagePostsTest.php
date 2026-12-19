<?php

namespace Tests\Feature;

use App\Filament\Resources\FacebookPosts\Pages\ManageFacebookPosts;
use App\Models\FacebookPost;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Facebook\PagePublisher;
use App\Support\Catalog;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FacebookPagePostsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected array $graphReply = [['id' => '555_1'], 200];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.facebook.page_id' => '555',
            'services.facebook.page_token' => 'page-token',
            'services.facebook.api_version' => 'v24.0',
        ]);

        Http::preventStrayRequests();
        Http::fake(['graph.facebook.com/*' => fn () => Http::response(...$this->graphReply)]);
    }

    protected function queue(string ...$skus): array
    {
        return collect($skus)->values()->map(fn (string $sku, int $index) => FacebookPost::query()->create([
            'product_id' => Product::query()->where('sku', $sku)->value('id'),
            'position' => $index + 1,
        ]))->all();
    }

    protected function postedProductIds(): array
    {
        return collect(Http::recorded())
            ->map(fn (array $pair) => $pair[0])
            ->map(fn (Request $request) => $request->data()['link'] ?? null)
            ->all();
    }

    public function test_the_daily_run_posts_the_set_number_in_order_once_a_day_and_starts_over(): void
    {
        [$phone, $speaker, $tablet] = $this->queue('ip16', 'jbl', 's25');
        Setting::put(FacebookPost::ENABLED, '1');
        Setting::put(FacebookPost::PER_DAY, '2');
        Setting::put(FacebookPost::TIME, '10:00');

        $this->travelTo(now()->setTime(9, 45));
        $this->artisan('facebook:post')->assertSuccessful();
        Http::assertNothingSent();

        $this->travelTo(now()->setTime(10, 0));
        $this->artisan('facebook:post')->expectsOutput('posted 2, failed 0, skipped 0')->assertSuccessful();
        $this->artisan('facebook:post')->expectsOutput('posted 0, failed 0, skipped 0')->assertSuccessful();

        $this->assertNotNull($phone->fresh()->last_posted_at);
        $this->assertNotNull($speaker->fresh()->last_posted_at);
        $this->assertNull($tablet->fresh()->last_posted_at);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://graph.facebook.com/v24.0/555/feed'
            && $request['access_token'] === 'page-token'
            && str_contains($request['message'], 'ფასი:')
            && str_contains($request['message'], $request['link']));

        $this->travelTo(now()->addDay()->setTime(10, 15));
        $this->artisan('facebook:post')->assertSuccessful();

        $this->assertSame(1, $tablet->fresh()->posts_count);
        $this->assertSame(2, $phone->fresh()->posts_count);
        $this->assertSame(1, $speaker->fresh()->posts_count);
    }

    public function test_nothing_is_posted_while_disabled_and_out_of_stock_products_are_skipped(): void
    {
        [$phone, $speaker] = $this->queue('ip16', 'jbl');
        Setting::put(FacebookPost::TIME, '00:00');

        $this->artisan('facebook:post')->assertSuccessful();
        Http::assertNothingSent();

        Setting::put(FacebookPost::ENABLED, '1');
        Product::query()->whereKey($phone->product_id)->update(['stock' => 0]);
        Catalog::flush();

        $this->artisan('facebook:post')->expectsOutput('posted 1, failed 0, skipped 1')->assertSuccessful();

        $this->assertNull($phone->fresh()->last_posted_at);
        $this->assertNotNull($speaker->fresh()->last_posted_at);
    }

    public function test_a_failed_post_keeps_the_error_and_stays_first_in_line(): void
    {
        $this->graphReply = [['error' => ['message' => 'Invalid OAuth access token.']], 400];
        [$phone] = $this->queue('ip16');

        $this->artisan('facebook:post', ['--now' => true])->assertFailed();

        $phone->refresh();
        $this->assertNull($phone->last_posted_at);
        $this->assertSame('Invalid OAuth access token.', $phone->last_error);
    }

    public function test_a_webp_photo_is_uploaded_as_jpeg_with_the_caption(): void
    {
        Storage::fake('public');
        $image = imagecreatetruecolor(20, 20);
        ob_start();
        imagewebp($image);
        Storage::disk('public')->put('products/test.webp', (string) ob_get_clean());

        [$phone] = $this->queue('ip16');
        DB::table('product_images')->where('product_id', $phone->product_id)->delete();
        DB::table('product_images')->insert(['product_id' => $phone->product_id, 'path' => 'products/test.webp', 'position' => 0]);

        $this->assertTrue(app(PagePublisher::class)->post($phone));

        Http::assertSent(function (Request $request) {
            $parts = collect($request->data())->keyBy('name');

            return $request->url() === 'https://graph.facebook.com/v24.0/555/photos'
                && $parts['source']['filename'] === 'product.jpg'
                && str_starts_with($parts['source']['contents'], "\xFF\xD8")
                && str_contains($parts['caption']['contents'], 'ფასი:');
        });
        $this->assertSame('555_1', $phone->fresh()->last_post_id);
    }

    public function test_admins_add_products_and_change_the_schedule(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->admin()->create());
        $ids = Product::query()->whereIn('sku', ['ip16', 'jbl'])->pluck('id')->all();

        Livewire::test(ManageFacebookPosts::class)
            ->assertSee('ავტომატური დადება გამორთულია')
            ->callAction('add', ['product_ids' => $ids])
            ->assertHasNoActionErrors()
            ->callAction('add', ['product_ids' => $ids])
            ->callAction('settings', ['enabled' => true, 'per_day' => 3, 'time' => '18:30'])
            ->assertHasNoActionErrors();

        $this->assertSame(2, FacebookPost::query()->count());
        $this->assertSame('1', Setting::get(FacebookPost::ENABLED));
        $this->assertSame(3, FacebookPost::perDay());
        $this->assertSame('18:30', FacebookPost::postingTime());

        $this->get(ManageFacebookPosts::getUrl())->assertOk()->assertSee('ყოველდღე 3 პოსტი');
    }
}

<?php

namespace Tests\Feature;

use App\Filament\Resources\TextPages\Pages\CreateTextPage;
use App\Filament\Resources\TextPages\Pages\EditTextPage;
use App\Filament\Resources\TextPages\TextPageResource;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class TextPagesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_seeded_pages_render_and_the_footer_links_to_them(): void
    {
        $this->refreshApplicationWithLocale('ka');

        $this->get('/ka/info/delivery')
            ->assertOk()
            ->assertSee('<title>მიწოდების პირობები — ELIO.GE</title>', false)
            ->assertSee('<h3>ვადები და ღირებულება</h3>', false)
            ->assertSee('<td>უფასო</td>', false)
            ->assertSee('რეგიონში მიწოდება დამოკიდებულია ნივთზე და მდებარეობაზე')
            ->assertDontSee('3–7 სამუშაო დღე')
            ->assertDontSee('ნებისმიერ ქალაქსა და სოფელში')
            ->assertSee(url('/ka/info/warranty'), false)
            ->assertDontSee(url('/ka/info/returns'), false)
            ->assertSee(url('/ka/info/terms'), false);

        $this->get('/ka/info/nope')->assertNotFound();

        Setting::put('company_name', 'შპს „ელიო“');
        Setting::put('company_code', '405123456');
        Setting::put('company_address', 'თბილისი, ვაჟა-ფშაველას 1');

        foreach (['/ka/info/terms', '/ka/info/privacy', '/ka/contact'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee(__('shop.company.title'))
                ->assertSee('405123456')
                ->assertSee('თბილისი, ვაჟა-ფშაველას 1');
        }

        $this->get('/ka')->assertSee('შპს „ელიო“ · ს/კ 405123456');

        Page::query()->where('slug', 'warranty')->update(['is_active' => false]);
        $this->get('/ka/info/warranty')->assertNotFound();
    }

    public function test_legal_pages_migration_replaces_old_texts_and_keeps_other_pages(): void
    {
        $this->refreshApplicationWithLocale('ka');

        Page::query()->where('slug', 'privacy')->sole()->saveTranslations(['ka' => ['title' => 'ძველი', 'body' => '<p>ძველი ტექსტი</p>']]);
        Page::query()->where('slug', 'installments')->sole()->saveTranslations(['ka' => ['title' => 'ჩემი განვადება']]);
        Page::query()->where('slug', 'terms')->forceDelete();

        (require database_path('migrations/2026_11_15_143507_update_legal_pages_content.php'))->up();

        $this->assertSame('კონფიდენციალურობის პოლიტიკა', Page::query()->where('slug', 'privacy')->sole()->translate('ka')->title);
        $this->assertSame('ჩემი განვადება', Page::query()->where('slug', 'installments')->sole()->translate('ka')->title);

        $this->get('/ka/info/terms')->assertOk()->assertSee('წესები და პირობები')->assertSee('<h3>5. გადახდა</h3>', false);
        $this->get('/ka/info/warranty')->assertOk()->assertSee('გარანტია და დაბრუნება')->assertSee('ნივთი, რომლის ფასი 30 ₾-ს არ აღემატება');
        $this->get('/ka/info/privacy')->assertOk()->assertSee('კონფიდენციალურობის პოლიტიკა')->assertSee('პერსონალურ მონაცემთა დაცვის სამსახურს');
        $this->assertStringNotContainsString('ძველი ტექსტი', Page::query()->where('slug', 'privacy')->sole()->translate('ka')->body);
    }

    public function test_admin_edits_a_page_and_adds_a_new_one(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $this->actingAs(User::factory()->admin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $delivery = Page::query()->where('slug', 'delivery')->sole();

        $this->get(TextPageResource::getUrl())->assertOk()->assertSee('მიწოდების პირობები');

        Livewire::test(EditTextPage::class, ['record' => $delivery->getRouteKey()])
            ->fillForm([
                'kaTranslation' => [
                    'title' => 'მიწოდება და ტარიფები',
                    'intro' => 'ახალი შესავალი',
                    'body' => '<p>ტარიფი <strong>5 ₾</strong>.</p><script>alert(1)</script>',
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('მიწოდება და ტარიფები', $delivery->fresh('translations')->translate('ka')->title);

        Livewire::test(CreateTextPage::class)
            ->fillForm([
                'slug' => 'about-delivery-zones',
                'is_active' => true,
                'in_footer' => true,
                'kaTranslation' => ['title' => 'მიწოდების ზონები', 'body' => '<p>თბილისი და რეგიონები</p>'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->get('/ka/info/about-delivery-zones')->assertOk()->assertSee('თბილისი და რეგიონები');

        $this->get('/ka/info/delivery')
            ->assertOk()
            ->assertSee('მიწოდება და ტარიფები')
            ->assertSee('ახალი შესავალი')
            ->assertSee('<strong>5 ₾</strong>', false)
            ->assertDontSee('alert(1)', false);
    }

    public function test_deeply_nested_rich_text_can_be_edited(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $this->actingAs(User::factory()->admin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $delivery = Page::query()->where('slug', 'delivery')->sole();
        $text = ['type' => 'text', 'text' => 'ჩადგმული პუნქტი'];

        Livewire::test(EditTextPage::class, ['record' => $delivery->getRouteKey()])
            ->set('data.kaTranslation.body.content.1.content.2.content.2.content.0', $text)
            ->assertSet('data.kaTranslation.body.content.1.content.2.content.2.content.0', $text);
    }

    public function test_footer_survives_a_database_without_the_pages_table(): void
    {
        $this->refreshApplicationWithLocale('ka');

        Schema::drop('page_translations');
        Schema::drop('pages');
        Cache::forget(Page::CACHE_KEY);

        $this->get('/ka')->assertOk()->assertSee(__('shop.footer.delivery'));
    }
}

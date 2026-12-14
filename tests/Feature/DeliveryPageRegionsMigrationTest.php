<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\Page;
use App\Models\Perk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeliveryPageRegionsMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_the_live_delivery_page_loses_its_intro_and_regions_get_the_new_text_without_touching_other_edits(): void
    {
        $page = Page::withoutGlobalScopes()->firstOrCreate(['slug' => 'delivery'], ['is_active' => true, 'in_footer' => true, 'position' => 1]);
        $page->saveTranslations([
            'ka' => [
                'title' => 'მიწოდების პირობები',
                'intro' => 'შეკვეთას კურიერი მოგიტანს საქართველოს ნებისმიერ ქალაქსა და სოფელში. 100 ₾-ზე მეტ შეკვეთაზე მიწოდება უფასოა.',
                'meta_description' => 'თბილისში 2 სამუშაო დღე, რეგიონებში 3–7 დღე, 100 ₾-დან უფასო მიწოდება.',
                'body' => '<table><tr><td>თბილისი</td><td>2 სამუშაო დღემდე</td><td>5 ₾</td></tr><tr><td>რეგიონები</td><td>3–7 სამუშაო დღე</td><td>5 ₾</td></tr></table><p>ადმინის მიერ დამატებული აბზაცი</p>',
            ],
        ]);

        (require database_path('migrations/2026_12_14_134113_update_delivery_page_regions.php'))->up();

        $translation = DB::table('page_translations')->where('page_id', $page->id)->where('locale', 'ka')->sole();

        $this->assertNull($translation->intro);
        $this->assertStringContainsString('<tr><td>თბილისი</td><td>2 სამუშაო დღემდე</td><td>5 ₾</td></tr>', $translation->body);
        $this->assertStringContainsString('<tr><td>რეგიონები</td><td colspan="2">რეგიონში მიწოდება დამოკიდებულია ნივთზე და მდებარეობაზე</td></tr>', $translation->body);
        $this->assertStringNotContainsString('3–7', $translation->body);
        $this->assertStringContainsString('ადმინის მიერ დამატებული აბზაცი', $translation->body);
        $this->assertStringNotContainsString('3–7', $translation->meta_description);
    }

    public function test_faq_and_home_perks_stop_promising_three_to_seven_days_but_keep_other_texts(): void
    {
        $perk = Perk::query()->create(['icon' => 'store', 'title' => ['ka' => 'მიწოდება რეგიონებში', 'en' => 'Delivery to the regions'], 'text' => ['ka' => '3–7 სამუშაო დღეში', 'en' => 'Within 3–7 business days'], 'position' => 90]);
        $otherPerk = Perk::query()->create(['icon' => 'warranty', 'title' => ['ka' => 'გარანტია'], 'text' => ['ka' => '12 თვე'], 'position' => 91]);
        $faq = Faq::query()->create(['icon' => 'delivery', 'question' => ['ka' => 'მიწოდება'], 'answer' => ['ka' => 'მიწოდება ხორციელდება მთელ საქართველოში: თბილისში — 2 სამუშაო დღეში, რეგიონებში — 3–7 სამუშაო დღეში.', 'en' => 'We deliver across Georgia: Tbilisi within 2 business days, the regions within 3–7 business days.'], 'position' => 90]);

        (require database_path('migrations/2026_12_14_134113_update_delivery_page_regions.php'))->up();

        $this->assertSame(['ka' => 'დამოკიდებულია ნივთზე და მდებარეობაზე', 'en' => 'Depends on the item and the location'], $perk->fresh()->text);
        $this->assertSame(['ka' => '12 თვე'], $otherPerk->fresh()->text);
        $this->assertSame('მიწოდება ხორციელდება მთელ საქართველოში: თბილისში — 2 სამუშაო დღეში, რეგიონებში მიწოდება დამოკიდებულია ნივთზე და მდებარეობაზე.', $faq->fresh()->answer['ka']);
        $this->assertSame('We deliver across Georgia: Tbilisi within 2 business days, delivery to the regions depends on the item and the location.', $faq->fresh()->answer['en']);
        $this->assertStringNotContainsString('3–7', json_encode([Perk::query()->pluck('text'), Faq::query()->pluck('answer')], JSON_UNESCAPED_UNICODE));
    }

    public function test_a_regions_row_saved_by_the_admin_editor_is_replaced_and_keeps_its_colspan_on_the_page(): void
    {
        $page = Page::withoutGlobalScopes()->where('slug', 'delivery')->sole();
        $page->saveTranslations(['ka' => [
            'title' => 'მიწოდების პირობები',
            'intro' => null,
            'body' => '<table><tbody><tr><th colspan="1" rowspan="1"><p>მიმართულება</p></th><th colspan="1" rowspan="1"><p>ვადა</p></th><th colspan="1" rowspan="1"><p>ღირებულება</p></th></tr><tr><td colspan="1" rowspan="1"><p>თბილისი</p></td><td colspan="1" rowspan="1"><p>2 სამუშაო დღემდე</p></td><td colspan="1" rowspan="1"><p>5 ₾</p></td></tr>'."\n".'<tr><td colspan="1" rowspan="1"><p>რეგიონები</p></td><td colspan="1" rowspan="1"><p>3&ndash;7 სამუშაო დღე</p></td><td colspan="1" rowspan="1"><p>5 ₾</p></td></tr></tbody></table><p>ვადა აითვლება</p>',
        ]]);

        (require database_path('migrations/2026_12_14_142056_fix_delivery_page_regions_row.php'))->up();

        $body = DB::table('page_translations')->where('page_id', $page->id)->where('locale', 'ka')->value('body');

        $this->assertStringNotContainsString('3&ndash;7', $body);
        $this->assertStringContainsString('<p>2 სამუშაო დღემდე</p>', $body);
        $this->assertStringContainsString('<p>ვადა აითვლება</p>', $body);

        $this->refreshApplicationWithLocale('ka');

        $this->get('/ka/info/delivery')
            ->assertOk()
            ->assertSee('<td>რეგიონები</td><td colspan="2">რეგიონში მიწოდება დამოკიდებულია ნივთზე და მდებარეობაზე</td>', false)
            ->assertDontSee('3–7');
    }
}

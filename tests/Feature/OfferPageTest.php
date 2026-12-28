<?php

namespace Tests\Feature;

use App\Filament\Resources\Offers\Pages\ManageOffers;
use App\Models\Offer;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OfferPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->refreshApplicationWithLocale('ka');
    }

    public function test_lists_current_offers_before_ended_ones_and_hides_the_rest(): void
    {
        Offer::factory()->ended()->create(['title' => ['ka' => 'ძველი ქეშბექი']]);
        Offer::factory()->create(['title' => ['ka' => 'ნაწილ-ნაწილ'], 'position' => 5, 'starts_at' => '2020-12-18 00:00', 'ends_at' => '2099-12-27 12:00']);
        Offer::factory()->scheduled()->create(['title' => ['ka' => 'მომავალი შეთავაზება']]);
        Offer::factory()->create(['title' => ['ka' => 'გამორთული შეთავაზება'], 'is_active' => false]);

        $this->get('/ka/offers')
            ->assertOk()
            ->assertSeeInOrder(['ყველა (2)', 'მიმდინარე (1)', 'დასრულებული (1)', 'ნაწილ-ნაწილ', 'ძველი ქეშბექი'])
            ->assertSee('18 დეკ 2020 – 27 დეკ 2099')
            ->assertDontSee('მომავალი შეთავაზება')
            ->assertDontSee('გამორთული შეთავაზება');
    }

    public function test_offer_moves_to_ended_when_its_time_passes(): void
    {
        $offer = Offer::factory()->create(['ends_at' => now()->addDay()]);

        $this->assertFalse(Offer::findVisible($offer->slug)['isEnded']);

        $this->travel(2)->days();

        $this->assertTrue(Offer::findVisible($offer->slug)['isEnded']);
    }

    public function test_offer_page_shows_clean_terms_and_a_localized_button(): void
    {
        $offer = Offer::factory()->create([
            'body' => ['ka' => '<h2>პირობები</h2><script>alert(1)</script><p>მინიმუმ 1000 ლარი</p>'],
            'button_label' => ['ka' => 'აირჩიე ტექნიკა'],
            'button_url' => '/catalog',
        ]);

        $this->get('/ka/offers/'.$offer->slug)
            ->assertOk()
            ->assertSee('<h2>პირობები</h2>', false)
            ->assertDontSee('alert(1)', false)
            ->assertSee('აირჩიე ტექნიკა')
            ->assertSee('href="'.url('/ka/catalog').'"', false);
    }

    public function test_ended_offer_stays_readable_without_its_button(): void
    {
        $offer = Offer::factory()->ended()->create(['button_label' => ['ka' => 'აირჩიე ტექნიკა'], 'button_url' => '/catalog']);

        $this->get('/ka/offers/'.$offer->slug)->assertOk()->assertSee('დასრულებული')->assertDontSee('აირჩიე ტექნიკა');
    }

    public function test_scheduled_disabled_and_unknown_offers_are_not_found(): void
    {
        $scheduled = Offer::factory()->scheduled()->create();
        $disabled = Offer::factory()->create(['is_active' => false]);

        foreach ([$scheduled->slug, $disabled->slug, 'ar-arsebobs'] as $slug) {
            $this->get('/ka/offers/'.$slug)->assertNotFound();
        }
    }

    public function test_footer_and_sitemap_link_the_page_only_when_there_is_an_offer(): void
    {
        $this->get('/ka/about')->assertOk()->assertDontSee(url('/ka/offers'), false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee(url('/ka/offers'), false);

        $offer = Offer::factory()->create();

        $this->get('/ka/about')->assertOk()->assertSee(url('/ka/offers'), false);
        $this->get('/sitemap.xml')->assertOk()->assertSee(url('/ka/offers/'.$offer->slug), false);
    }

    public function test_site_keeps_working_before_the_migration_has_run(): void
    {
        Schema::drop('offers');

        $this->get('/ka/offers')->assertOk()->assertSee(__('pages.offers.empty'));
        $this->get('/ka/about')->assertOk();
    }

    public function test_admin_creates_an_offer_with_a_poster(): void
    {
        Storage::fake('public');
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageOffers::class)
            ->callAction('create', [
                'image' => UploadedFile::fake()->image('poster.png', 300, 300),
                'title' => ['ka' => 'გადაიხადე ნაწილ-ნაწილ'],
                'text' => ['ka' => 'ეფექტური 0%'],
                'body' => ['ka' => '<h2>პირობები</h2><p>მინიმუმ 1000 ლარი</p>'],
                'slug' => 'nacil-nacil',
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $offer = Offer::query()->where('slug', 'nacil-nacil')->sole();

        Storage::disk('public')->assertExists($offer->image);
        $this->get('/ka/offers')->assertOk()->assertSee('გადაიხადე ნაწილ-ნაწილ')->assertSee($offer->image, false);
        $this->get('/ka/offers/nacil-nacil')->assertOk()->assertSee('<h2>პირობები</h2><p>მინიმუმ 1000 ლარი</p>', false);
    }

    public function test_admin_rejects_an_unsafe_button_link(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(ManageOffers::class)
            ->callAction('create', ['title' => ['ka' => 'ტესტი'], 'slug' => 'testi', 'button_url' => 'javascript:alert(1)'])
            ->assertHasActionErrors(['button_url', 'image' => 'required']);
    }
}

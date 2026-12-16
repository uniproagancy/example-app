<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductReviews\Pages\ManageProductReviews;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use App\Support\Catalog;
use App\Support\Seo;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductReviewsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function buyer(Product $product, string $status = 'completed'): User
    {
        $user = User::factory()->create(['name' => 'ნინო ბერიძე']);
        $order = Order::query()->create([
            'number' => 'EL-'.random_int(100000, 999999), 'user_id' => $user->id, 'status' => $status, 'first_name' => 'ნინო',
            'phone' => '555000000', 'payment_method' => 'cash', 'subtotal' => 100, 'discount' => 0, 'shipping' => 0, 'total' => 100, 'locale' => 'ka',
        ]);
        $order->items()->create(['product_id' => $product->id, 'name' => 'JBL', 'unit_price' => 100, 'quantity' => 1, 'total' => 100]);

        return $user;
    }

    public function test_only_buyers_with_a_completed_order_can_write_a_review(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $speaker = Product::query()->where('sku', 'jbl')->first();

        Livewire::actingAs(User::factory()->create())
            ->test('product-reviews', ['productId' => $speaker->id])
            ->assertDontSee('შეფასების დაწერა')
            ->set('rating', 5)
            ->call('submit')
            ->assertForbidden();

        Livewire::actingAs($this->buyer($speaker, 'confirmed'))
            ->test('product-reviews', ['productId' => $speaker->id])
            ->assertDontSee('შეფასების დაწერა');

        $buyer = $this->buyer($speaker);

        Livewire::actingAs($buyer)
            ->test('product-reviews', ['productId' => $speaker->id])
            ->assertSee('შეფასების დაწერა')
            ->set('open', true)
            ->call('submit')
            ->assertHasErrors(['rating'])
            ->set('rating', 4)
            ->set('body', 'კარგი ხმა აქვს')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('შემოწმების შემდეგ გამოჩნდება')
            ->assertDontSee('შეფასების დაწერა');

        $review = ProductReview::query()->sole();
        $this->assertSame($buyer->id, $review->user_id);
        $this->assertSame(4, $review->rating);
        $this->assertFalse($review->is_approved);
    }

    public function test_reviews_show_on_the_product_page_only_after_approval(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $speaker = Product::query()->where('sku', 'jbl')->first();
        $review = ProductReview::query()->create(['product_id' => $speaker->id, 'user_id' => $this->buyer($speaker)->id, 'rating' => 4, 'body' => 'კარგი ხმა აქვს']);
        $url = Catalog::find($speaker->id)['url'];

        $this->get($url)->assertOk()->assertSee('შეფასებები')->assertDontSee('კარგი ხმა აქვს');

        $admin = User::factory()->admin()->create();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        Livewire::test(ManageProductReviews::class)
            ->assertCanSeeTableRecords([$review])
            ->callTableAction('approve', $review);

        $this->assertTrue($review->fresh()->is_approved);
        $this->assertNotNull($review->fresh()->approved_at);

        auth()->logout();

        $this->get($url)->assertOk()->assertSee('კარგი ხმა აქვს')->assertSee('ნინო ბ.')->assertSee('4.0');
        $this->assertSame(['count' => 1, 'average' => 4.0], ProductReview::summaryFor($speaker->id));
        $this->assertSame('4.0', Seo::product(Catalog::find($speaker->id))['aggregateRating']['ratingValue']);
    }
}

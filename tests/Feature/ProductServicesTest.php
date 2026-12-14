<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductServices\Pages\ManageProductServices;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductService;
use App\Models\User;
use App\Support\Cart;
use App\Support\Catalog;
use App\Support\ProductServices;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductServicesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function installation(): ProductService
    {
        $service = ProductService::factory()->create([
            'name' => ['ka' => 'დინამიკის მონტაჟი', 'en' => 'Speaker mounting'],
            'description' => ['ka' => 'კედელზე დამაგრება'],
            'price' => 150,
        ]);
        $service->categories()->sync([Category::query()->where('code', 'tv')->value('id')]);

        return $service;
    }

    public function test_product_page_offers_services_of_its_category_tree_only(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $this->installation();
        ProductService::factory()->inactive()->create(['name' => ['ka' => 'გამორთული სერვისი']])
            ->categories()->sync([Category::query()->where('code', 'tv')->value('id')]);

        $speaker = Catalog::find(Product::query()->where('sku', 'jbl')->value('id'));
        $iphone = Catalog::find(Product::query()->where('sku', 'ip16')->value('id'));

        $this->get($speaker['url'])
            ->assertOk()
            ->assertSee('დამატებითი სერვისები')
            ->assertSee('დინამიკის მონტაჟი')
            ->assertSee('კედელზე დამაგრება')
            ->assertSee('+150 ₾')
            ->assertDontSee('გამორთული სერვისი');

        $this->get($iphone['url'])
            ->assertOk()
            ->assertDontSee('დინამიკის მონტაჟი');
    }

    public function test_chosen_service_is_added_to_the_cart_line_price_per_unit(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $service = $this->installation();
        $speaker = Product::query()->where('sku', 'jbl')->first();
        $iphone = Product::query()->where('sku', 'ip16')->first();

        Livewire::test('cart')
            ->call('add', $speaker->id, 2, [], [$service->id])
            ->call('add', $iphone->id, 1, [], [$service->id]);

        $items = Cart::items();
        $speakerKey = $speaker->id.'+'.$service->id;

        $this->assertSame(2, $items[$speakerKey]);
        $iphoneKeys = collect($items)->keys()->filter(fn ($key) => str_starts_with((string) $key, $iphone->id.':') || (string) $key === (string) $iphone->id);
        $this->assertCount(1, $iphoneKeys);
        $this->assertStringNotContainsString('+', (string) $iphoneKeys->first(), 'A service from another category is ignored.');

        $line = collect(Cart::lines($items))->firstWhere('key', $speakerKey);

        $this->assertEquals((float) $speaker->price + 150, $line['price']);
        $this->assertEquals(((float) $speaker->price + 150) * 2, $line['subtotal']);
        $this->assertSame(['დინამიკის მონტაჟი (+150 ₾)'], $line['options']);

        $service->update(['is_active' => false]);

        $this->assertArrayNotHasKey($speakerKey, Cart::items(), 'A switched-off service drops the line instead of keeping an old price.');
    }

    public function test_order_keeps_the_service_in_the_item(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $service = $this->installation();
        $speaker = Product::query()->where('sku', 'jbl')->first();
        session(['cart' => [$speaker->id.'+'.$service->id => 2]]);

        Livewire::test('pages::checkout')
            ->set('firstName', 'ნინო')
            ->set('lastName', 'ბერიძე')
            ->set('phone', '+995 555 12 34 56')
            ->set('email', 'nino@mail.ge')
            ->set('address', 'ჭავჭავაძის გამზ. 21')
            ->set('agree', true)
            ->call('choose', 'payment', 'transfer')
            ->call('placeOrder')
            ->assertHasNoErrors();

        $item = Order::query()->with('items')->sole()->items->sole();

        $this->assertEquals((float) $speaker->price + 150, (float) $item->unit_price);
        $this->assertEquals(((float) $speaker->price + 150) * 2, (float) $item->total);
        $this->assertSame(['დინამიკის მონტაჟი (+150 ₾)'], $item->options);
    }

    public function test_admin_creates_a_service_for_categories(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->admin()->create());
        $tv = Category::query()->where('code', 'tv')->value('id');

        Livewire::test(ManageProductServices::class)
            ->callAction('create', [
                'name' => ['ka' => 'კონდიციონერის მონტაჟი'],
                'price' => 150,
                'categories' => [$tv],
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $service = ProductService::query()->sole();

        $this->assertSame('კონდიციონერის მონტაჟი', $service->name['ka']);
        $this->assertSame([$tv], $service->categories()->pluck('categories.id')->all());
        $this->assertSame('კონდიციონერის მონტაჟი', collect(ProductServices::forProduct(Catalog::find(Product::query()->where('sku', 'jbl')->value('id'))))->value('name'));
    }
}

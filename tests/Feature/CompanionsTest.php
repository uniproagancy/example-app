<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\Catalog;
use App\Support\Companions;
use App\Support\DeviceModels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompanionsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function category(string $code): Category
    {
        return Category::query()->where('code', $code)->sole();
    }

    protected function accessory(string $category, string $name, int $stock = 5): Product
    {
        $product = Product::query()->create([
            'category_id' => $this->category($category)->id,
            'brand_id' => Brand::query()->value('id'),
            'sku' => 'acc-'.md5($name),
            'price' => 40,
            'stock' => $stock,
            'is_active' => true,
        ]);
        $product->saveTranslations(['ka' => ['name' => $name, 'slug' => 'acc-'.md5($name)]]);
        Catalog::flush();

        return $product;
    }

    protected function link(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        Livewire::test(EditCategory::class, ['record' => $this->category('smartphones')->getRouteKey()])
            ->fillForm(['companions' => [$this->category('cases')->id, $this->category('chargers')->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        auth()->logout();
    }

    /**
     * @return array<string, array{string, array<int, string>}>
     */
    public static function names(): array
    {
        return [
            'phone' => ['iPhone 16 Pro, 256GB, Desert Titanium', ['iphone16pro']],
            'max' => ['Apple iPhone 16 Pro Max 512GB', ['iphone16promax']],
            'plain' => ['Apple iPhone 16 128GB Black', ['iphone16']],
            'letter e' => ['iPhone 16e 128GB', ['iphone16e']],
            'several' => ['ქეისი iPhone 15 / 16 Pro შავი', ['iphone15', 'iphone16pro']],
            'galaxy' => ['Samsung Galaxy S25 Ultra 512 GB', ['galaxys25ultra']],
            'without galaxy' => ['Samsung A56 5G 8/256GB', ['galaxya56']],
            'xiaomi' => ['Xiaomi Redmi Note 14 Pro 8/256GB', ['redminote14pro']],
            'charger' => ['Samsung 25W USB-C დამტენი', []],
            'washer' => ['Samsung WW80T554DAW სარეცხი მანქანა', []],
        ];
    }

    #[DataProvider('names')]
    public function test_device_models_are_read_from_names(string $name, array $models): void
    {
        $this->assertSame($models, DeviceModels::in($name));
    }

    public function test_product_page_offers_only_accessories_that_fit(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $this->accessory('cases', 'ქეისი iPhone 16 Pro გამჭვირვალე');
        $this->accessory('cases', 'ქეისი iPhone 15 ლურჯი');
        $this->accessory('cases', 'ქეისი iPhone 16 Pro ამოწურული', stock: 0);
        $this->accessory('chargers', 'სწრაფი დამტენი 30W');
        $iphone = Catalog::find(Product::query()->where('sku', 'ip16')->value('id'));

        $this->get($iphone['url'])->assertOk()->assertDontSee('id="companions"', false);

        $this->link();
        $this->assertSame([$this->category('cases')->id, $this->category('chargers')->id], $this->category('smartphones')->companions()->pluck('categories.id')->all());

        $names = Companions::forProduct($iphone)->pluck('name');

        $this->assertSame('ქეისი iPhone 16 Pro გამჭვირვალე', $names->first());
        $this->assertContains('სწრაფი დამტენი 30W', $names);
        $this->assertNotContains('ქეისი iPhone 15 ლურჯი', $names);
        $this->assertNotContains('ქეისი iPhone 16 Pro ამოწურული', $names);

        $this->get($iphone['url'])
            ->assertOk()
            ->assertSee('id="companions"', false)
            ->assertSee(__('product.companions'));
    }

    public function test_cart_offers_companions_until_they_are_added(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $case = $this->accessory('cases', 'ქეისი iPhone 16 Pro გამჭვირვალე');
        $this->link();
        $iphone = Product::query()->where('sku', 'ip16')->sole();

        $cart = Livewire::test('cart')->call('add', $iphone->id);

        $this->assertContains($case->id, $cart->instance()->companions->pluck('id'));

        $cart->call('add', $case->id);

        $this->assertNotContains($case->id, $cart->instance()->companions->pluck('id'));
        $this->assertCount(2, $cart->get('items'));
    }
}

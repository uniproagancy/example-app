<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductService;
use App\Support\Catalog;
use App\Support\CategoryTree;
use App\Support\Conditioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ConditionerTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->refreshApplicationWithLocale('ka');
        $this->category = Category::createUnder(null, 'კონდიციონერი');
    }

    protected function conditioner(string $name, float $price): Product
    {
        $product = Product::query()->create([
            'category_id' => $this->category->id,
            'brand_id' => Brand::query()->value('id'),
            'sku' => 'ac-'.md5($name),
            'price' => $price,
            'stock' => 3,
            'is_active' => true,
        ]);
        $product->saveTranslations(['ka' => ['name' => $name, 'slug' => 'ac-'.md5($name)]]);
        Catalog::flush();

        return $product;
    }

    /**
     * @return array<string, array{string, int|null}>
     */
    public static function names(): array
    {
        return [
            'written' => ['კონდიციონერი Midea 12000 BTU', 12000],
            'written with a space' => ['კონდიციონერი Midea 9 000 BTU', 9000],
            'area' => ['ინვენტორული კონდიციონერი Beko BBVHM 180/181 inverter , 50-65m², White', 18000],
            'large area' => ['კონდიციონერი Beko BBFDA 240/241, 70-85m², White', 24000],
            'model' => ['კონდიციონერი Hoffmann EIAC-12K32', 12000],
            'lg' => ['კონდიციონერი LG DA24CEH.NGGF', 24000],
            'kilowatts' => ['კონდიციონერი Panasonic CS-BZ60ZKE', 20500],
            'nothing' => ['კონდიციონერის სამაგრი', null],
        ];
    }

    #[DataProvider('names')]
    public function test_capacity_is_read_from_the_name(string $name, ?int $btu): void
    {
        $product = $this->conditioner($name, 1000);

        $this->assertSame($btu, Conditioner::capacity(Catalog::find($product->id)));
    }

    public function test_service_price_label_decides_the_capacity(): void
    {
        $product = $this->conditioner('კონდიციონერი Hoffmann EIAC-12K32', 1000);
        $service = ProductService::factory()->create(['price' => null]);
        $service->categories()->sync([$this->category->id]);
        $service->prices()->create(['label' => '9000 BTU', 'price' => 150, 'product_ids' => [$product->id], 'position' => 1]);

        $this->assertSame(9000, Conditioner::capacity(Catalog::find($product->id)));
    }

    public function test_room_decides_the_size(): void
    {
        $this->assertSame(9000, Conditioner::sizeFor(Conditioner::need(25, 2.7, 'normal', 2, false)));
        $this->assertSame(12000, Conditioner::sizeFor(Conditioner::need(35, 2.7, 'normal', 2, false)));
        $this->assertSame(18000, Conditioner::sizeFor(Conditioner::need(50, 2.7, 'normal', 2, false)));
        $this->assertSame(24000, Conditioner::sizeFor(Conditioner::need(70, 2.7, 'normal', 2, false)));
        $this->assertGreaterThan(Conditioner::need(35, 2.7, 'normal', 2, false), Conditioner::need(35, 2.7, 'sunny', 4, true));
        $this->assertNull(Conditioner::sizeFor(Conditioner::need(200, 4, 'sunny', 6, true)));
    }

    public function test_page_shows_suitable_models_with_their_services(): void
    {
        $small = $this->conditioner('კონდიციონერი Midea 9000 BTU', 900);
        $this->conditioner('კონდიციონერი Midea 24000 BTU', 2500);
        ProductService::factory()->create(['name' => ['ka' => 'კონდიციონერის მონტაჟი'], 'price' => 150])
            ->categories()->sync([$this->category->id]);

        $this->get(route('conditioner'))
            ->assertOk()
            ->assertSee('Midea 9000 BTU')
            ->assertSee('კონდიციონერის მონტაჟი')
            ->assertDontSee('Midea 24000 BTU');

        Livewire::test('pages::conditioner')
            ->set('area', '70')
            ->assertSee('Midea 24000 BTU')
            ->assertDontSee('Midea 9000 BTU')
            ->set('area', '')
            ->assertSee('Midea 9000 BTU')
            ->set('area', '10')
            ->assertSee('Midea 9000 BTU')
            ->set('area', '200')
            ->set('height', '4')
            ->set('sun', 'sunny')
            ->assertSee(__('pages.conditioner.too_big'));

        $this->get(CategoryTree::url(CategoryTree::find($this->category->id)))->assertOk()->assertSee(__('pages.conditioner.banner'));
        $this->get(route('seo.sitemap'))->assertSee('/ka/conditioner');

        $small->update(['stock' => 0]);

        $this->assertCount(1, Conditioner::products());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductOffer;
use App\Models\Supplier;
use App\Models\SupplierCategoryMap;
use App\Models\SupplierStock;
use App\Services\Import\Drivers\Icity\IcityDescription;
use App\Services\Import\Drivers\Icity\IcityDriver;
use App\Services\Import\ImportManager;
use App\Services\Import\SourceUnavailable;
use App\Services\Import\SupplierActions;
use Database\Seeders\IcitySupplierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IcityImportTest extends TestCase
{
    use RefreshDatabase;

    protected array $products = [];

    protected array $variations = [];

    protected ?int $total = null;

    protected int $status = 200;

    protected Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->supplier = Supplier::where('code', 'icity')->firstOrFail();
        $this->supplier->update(['is_active' => true, 'config' => [...$this->supplier->config, 'require_image' => false]]);

        $this->products = [
            $this->item(10, 'Belkin Charger &#8211; 20W', ['price' => '80', 'regular_price' => '100', 'sku' => 'B-1', 'categories' => [1, 3], 'brand' => 'Belkin']),
            $this->item(20, 'iPhone 18 Pro Max', [
                'type' => 'variable',
                'categories' => [1, 4],
                'brand' => 'By Apple',
                'description' => '<h1>დიდი ეკრანი</h1><p>კარგი ტელეფონი. შეიძინე iCity.ge-ზე!</p><table><tr><th>ა</th><th>ბ</th></tr><tr><td>წონა</td><td>230 გ</td></tr></table>',
                'attributes' => [
                    ['name' => 'ფერი:', 'has_variations' => true, 'terms' => [['name' => 'Burgundy', 'slug' => 'burgundy'], ['name' => 'Black', 'slug' => 'black']]],
                    ['name' => 'მოცულობა', 'has_variations' => true, 'terms' => [['name' => '256GB', 'slug' => '256gb']]],
                ],
                'variations' => [
                    ['id' => 21, 'attributes' => [['name' => 'ფერი:', 'value' => 'burgundy'], ['name' => 'მოცულობა', 'value' => '256gb']]],
                    ['id' => 22, 'attributes' => [['name' => 'ფერი:', 'value' => 'black'], ['name' => 'მოცულობა', 'value' => '256gb']]],
                ],
            ]),
            $this->item(30, 'iPhone 16 Pro', ['price' => '2999', 'categories' => [5], 'short' => '<p>Battery Health 90%<br>მიწოდება 2 დღეში</p>']),
            $this->item(40, 'პროგრამული მომსახურება', ['price' => '50', 'categories' => [6]]),
        ];

        $this->variations = [
            $this->item(21, 'iPhone 18 Pro Max', ['type' => 'variation', 'parent' => 20, 'price' => '4599', 'regular_price' => '4979']),
            $this->item(22, 'iPhone 18 Pro Max', ['type' => 'variation', 'parent' => 20, 'price' => '4599', 'in_stock' => false]),
        ];

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/categories')) {
                return Http::response([
                    ['id' => 1, 'name' => 'ყველა პროდუქცია', 'parent' => 0],
                    ['id' => 2, 'name' => 'აქსესუარები', 'parent' => 0],
                    ['id' => 3, 'name' => 'დამტენები', 'parent' => 2],
                    ['id' => 4, 'name' => 'iPhone', 'parent' => 0],
                    ['id' => 5, 'name' => 'აუთლეტი', 'parent' => 0],
                    ['id' => 6, 'name' => 'სერვისი', 'parent' => 0],
                ], 200, ['X-WP-Total' => 6, 'X-WP-TotalPages' => 1]);
            }

            $rows = str_contains($request->url(), 'type=variation') ? $this->variations : $this->products;

            return Http::response($rows, $this->status, ['X-WP-Total' => $this->total ?? count($rows), 'X-WP-TotalPages' => 1]);
        });
    }

    protected function item(int $id, string $name, array $with = []): array
    {
        $attributes = $with['attributes'] ?? [];

        if (isset($with['brand'])) {
            $attributes[] = ['name' => 'მწარმოებელი', 'has_variations' => false, 'terms' => [['name' => $with['brand'], 'slug' => 'x']]];
        }

        return [
            'id' => $id,
            'name' => $name,
            'parent' => $with['parent'] ?? 0,
            'type' => $with['type'] ?? 'simple',
            'sku' => $with['sku'] ?? '',
            'description' => $with['description'] ?? '',
            'short_description' => $with['short'] ?? '',
            'prices' => ['price' => $with['price'] ?? '0', 'regular_price' => $with['regular_price'] ?? $with['price'] ?? '0', 'currency_minor_unit' => 0],
            'images' => [],
            'categories' => array_map(fn (int $category) => ['id' => $category], $with['categories'] ?? []),
            'attributes' => $attributes,
            'variations' => $with['variations'] ?? [],
            'is_in_stock' => $with['in_stock'] ?? true,
        ];
    }

    protected function runImport(): int
    {
        return app(ImportManager::class)->run($this->supplier->fresh());
    }

    protected function product(int $externalId): ?Product
    {
        return ProductOffer::where('supplier_id', $this->supplier->id)->where('external_id', (string) $externalId)->first()?->product;
    }

    public function test_the_supplier_arrives_switched_off(): void
    {
        $this->supplier->forceDelete();
        (new IcitySupplierSeeder)->run();

        $this->assertFalse(Supplier::where('code', 'icity')->firstOrFail()->is_active);
        $this->assertSame('Icity', SupplierActions::drivers()[IcityDriver::class]);
    }

    public function test_a_simple_product_keeps_its_price_discount_brand_and_section(): void
    {
        $this->runImport();

        $product = $this->product(10);

        $this->assertSame('Belkin Charger – 20W', $product->translate('ka')->name);
        $this->assertEquals(80, $product->price);
        $this->assertEquals(100, $product->old_price);
        $this->assertSame(5, $product->stock);
        $this->assertSame('Belkin', $product->brand->name);
        $this->assertFalse($product->is_active);
        $this->assertTrue(SupplierCategoryMap::where('supplier_id', $this->supplier->id)->where('external_name', 'აქსესუარები > დამტენები')->exists());
    }

    public function test_every_colour_and_size_is_its_own_linked_product(): void
    {
        $this->supplier->update(['config' => [...$this->supplier->config, 'require_stock' => false]]);

        $this->runImport();

        $burgundy = $this->product(21);
        $black = $this->product(22);

        $this->assertSame('iPhone 18 Pro Max 256GB Burgundy', $burgundy->translate('ka')->name);
        $this->assertSame('iPhone 18 Pro Max 256GB Black', $black->translate('ka')->name);
        $this->assertSame('icity-20', $burgundy->variant_group);
        $this->assertSame('icity-20', $black->variant_group);
        $this->assertSame('Apple', $burgundy->brand->name);
        $this->assertEquals(4599, $burgundy->price);
        $this->assertSame(0, $black->stock);
        $this->assertNull($this->product(20));

        $specs = $burgundy->specs()->with('attribute.translations', 'translations')->get()
            ->mapWithKeys(fn ($spec) => [$spec->attribute->translate('ka')->name => $spec->translate('ka')->value]);

        $this->assertSame('Burgundy', $specs['ფერი']);
        $this->assertSame('256 GB', $specs['შიდა მეხსიერება']);
        $this->assertSame('230 გ', $specs['წონა']);
    }

    public function test_the_description_loses_the_suppliers_own_shop_talk(): void
    {
        $this->runImport();

        $description = $this->product(21)->translate('ka')->description;

        $this->assertStringContainsString('<h2>დიდი ეკრანი</h2>', $description);
        $this->assertStringContainsString('კარგი ტელეფონი.', $description);
        $this->assertStringNotContainsStringIgnoringCase('icity', $description);
        $this->assertStringNotContainsString('<table', $description);
    }

    public function test_a_promise_list_that_follows_the_shop_name_goes_with_it(): void
    {
        $read = IcityDescription::read('<p>აღწერა.</p><p>iCity გთავაზობთ:</p><ol><li>გარანტიას</li></ol><p><img src="https://icity.ge/a.webp"><a href="https://icity.ge/x">მეტი</a> ტექსტი</p>');

        $this->assertStringNotContainsString('გარანტიას', $read['html']);
        $this->assertStringNotContainsString('icity.ge', $read['html']);
        $this->assertStringContainsString('მეტი ტექსტი', $read['html']);
    }

    public function test_used_goods_say_so_and_services_are_left_out(): void
    {
        $this->runImport();

        $used = $this->product(30)->translate('ka');

        $this->assertSame('iPhone 16 Pro (აუთლეტი)', $used->name);
        $this->assertSame('Battery Health 90%', $used->subtitle);
        $this->assertNull($this->product(40));
    }

    public function test_only_goods_in_stock_are_added_by_default(): void
    {
        $this->runImport();

        $this->assertNotNull($this->product(21));
        $this->assertNull($this->product(22));
    }

    public function test_the_stock_button_updates_price_and_stock_of_known_products(): void
    {
        $this->runImport();

        $this->products[0]['prices'] = ['price' => '70', 'regular_price' => '100', 'currency_minor_unit' => 0];
        $this->variations[0]['is_in_stock'] = false;
        array_splice($this->products, 2, 1);

        app(SupplierActions::class)->refreshStock($this->supplier->fresh());

        $this->assertEquals(70, $this->product(10)->price);
        $this->assertSame(0, $this->product(21)->stock);
        $this->assertSame(0, $this->product(30)->stock);
    }

    public function test_an_incomplete_or_refused_answer_changes_nothing(): void
    {
        $this->runImport();

        foreach ([[200, 50], [403, null]] as [$this->status, $this->total]) {
            try {
                app(ImportManager::class)->run($this->supplier->fresh());
                $this->fail('The run should have stopped.');
            } catch (SourceUnavailable) {
                $this->assertSame(5, $this->product(10)->stock);
                $this->assertSame(5, SupplierStock::where('supplier_id', $this->supplier->id)->where('external_id', '10')->value('quantity'));
            }
        }
    }
}

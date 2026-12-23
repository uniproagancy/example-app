<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductDuplicates\Pages\ManageProductDuplicates;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\OffersRelationManager;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductDuplicate;
use App\Models\ProductOffer;
use App\Models\ProductReview;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Import\Drivers\Alta\AltaDriver;
use App\Services\Import\Drivers\Alta\AltaStockSynchronizer;
use App\Services\Import\ProductImporter;
use App\Services\Import\ProductPayload;
use App\Support\Catalog;
use App\Support\DuplicateFinder;
use App\Support\ProductMerger;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductMergeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function supplier(string $code, bool $active = true): Supplier
    {
        return Supplier::query()->create(['code' => $code, 'name' => ucfirst($code), 'driver' => 'none', 'is_active' => $active, 'priority' => 10, 'config' => []]);
    }

    protected function product(Supplier $supplier, string $name, float $cost, int $stock = 5): Product
    {
        $product = app(ProductImporter::class)->import($supplier, $this->payload($supplier, $name, $cost, $stock));
        $product->update(['is_active' => true, 'category_id' => Product::query()->where('sku', 'ip16')->value('category_id')]);

        return $product->fresh();
    }

    protected function payload(Supplier $supplier, string $name, float $cost, int $stock = 5): ProductPayload
    {
        return new ProductPayload(
            externalId: 'X-1', sku: $supplier->code.'-X-1', costPrice: $cost, oldCostPrice: null, stock: $stock,
            brandName: 'Apple', categoryName: 'Phones', translations: ['ka' => ['name' => $name, 'description' => "აღწერა {$supplier->code}"]],
        );
    }

    public function test_the_cheapest_supplier_in_stock_sets_the_price_and_it_switches_when_stock_runs_out(): void
    {
        [$a, $b] = [$this->supplier('first'), $this->supplier('second')];
        $main = $this->product($a, 'Apple iPhone 18 Pro Max 256GB Burgundy', 5000);
        $duplicate = $this->product($b, 'iPhone 18 Pro Max 256GB შინდისფერი', 4800);

        app(ProductMerger::class)->merge($main, [$duplicate]);

        $this->assertEquals(4800, $main->fresh()->price);
        $this->assertSame(10, $main->fresh()->stock);
        $this->assertFalse($duplicate->fresh()->is_active);
        $this->assertNull(Catalog::find($duplicate->id));

        $importer = app(ProductImporter::class);
        $updated = $importer->import($b, $this->payload($b, 'სხვა სახელი', 4700));

        $this->assertTrue($updated->is($main));
        $this->assertEquals(4700, $main->fresh()->price);
        $this->assertSame('Apple iPhone 18 Pro Max 256GB Burgundy', $main->fresh()->kaTranslation->name);

        $importer->import($b, $this->payload($b, 'სხვა სახელი', 4700, 0));

        $this->assertEquals(5000, $main->fresh()->price);
        $this->assertSame(5, $main->fresh()->stock);
    }

    public function test_deleting_the_hidden_duplicate_does_not_block_its_suppliers_updates(): void
    {
        [$a, $b] = [$this->supplier('first'), $this->supplier('second')];
        $main = $this->product($a, 'iPhone 18 Pro 256GB', 5000);
        $duplicate = $this->product($b, 'iPhone 18 Pro 256GB', 4800);
        app(ProductMerger::class)->merge($main, [$duplicate]);
        $duplicate->fresh()->delete();

        app(ProductImporter::class)->import($b, $this->payload($b, 'iPhone 18 Pro 256GB', 4600));

        $this->assertEquals(4600, $main->fresh()->price);
    }

    public function test_a_switched_off_supplier_does_not_set_the_price(): void
    {
        $main = $this->product($this->supplier('first'), 'iPhone 18 Pro 256GB', 5000);
        $duplicate = $this->product($this->supplier('second', false), 'iPhone 18 Pro 256GB', 4000);

        app(ProductMerger::class)->merge($main, [$duplicate]);

        $this->assertEquals(5000, $main->fresh()->price);
        $this->assertSame(5, $main->fresh()->stock);
    }

    public function test_the_alta_stock_refresh_reprices_a_product_with_several_suppliers(): void
    {
        $alta = Supplier::query()->where('code', 'alta')->sole();
        $alta->update(['is_active' => true]);
        $main = $this->product($this->supplier('first'), 'iPhone 18 Pro 256GB', 5000);
        $offer = $main->offers()->create(['supplier_id' => $alta->id, 'external_id' => 'A-1', 'cost_price' => 100, 'stock' => 2]);
        app(ProductImporter::class)->refreshFromOffers($main);
        $this->assertLessThan(5000, (float) $main->fresh()->price);

        $driver = Mockery::mock(AltaDriver::class);
        $driver->shouldReceive('stockRows')->andReturn(['A-1' => ['quantity' => 0]]);
        $driver->shouldReceive('refreshStock')->andReturn(1);
        app(AltaStockSynchronizer::class)->sync($alta, $driver);

        $this->assertSame(0, $offer->fresh()->stock);
        $this->assertEquals(5000, $main->fresh()->price);
        $this->assertSame(5, $main->fresh()->stock);
    }

    public function test_splitting_restores_offers_orders_and_reviews(): void
    {
        [$a, $b] = [$this->supplier('first'), $this->supplier('second')];
        $main = $this->product($a, 'iPhone 18 Pro 256GB', 5000);
        $duplicate = $this->product($b, 'iPhone 18 Pro 256GB', 4800);
        $user = User::factory()->create();
        $order = Order::query()->create([
            'number' => 'EL-700001', 'user_id' => $user->id, 'status' => 'completed', 'first_name' => 'ნინო', 'phone' => '555000000',
            'payment_method' => 'cash', 'subtotal' => 100, 'discount' => 0, 'shipping' => 0, 'total' => 100, 'locale' => 'ka',
        ]);
        $item = $order->items()->create(['product_id' => $duplicate->id, 'name' => 'iPhone', 'unit_price' => 100, 'quantity' => 1, 'total' => 100]);
        $review = ProductReview::factory()->approved()->create(['product_id' => $duplicate->id, 'user_id' => $user->id]);

        app(ProductMerger::class)->merge($main, [$duplicate]);

        $this->assertSame($main->id, $item->fresh()->product_id);
        $this->assertSame($main->id, $review->fresh()->product_id);
        $this->assertSame(1, ProductReview::summaryFor($main->id)['count']);

        app(ProductMerger::class)->split($duplicate->fresh());

        $this->assertSame($duplicate->id, $item->fresh()->product_id);
        $this->assertSame($duplicate->id, $review->fresh()->product_id);
        $this->assertTrue($duplicate->fresh()->is_active);
        $this->assertEquals(4800, $duplicate->fresh()->price);
        $this->assertSame(5, $duplicate->fresh()->stock);
        $this->assertEquals(5000, $main->fresh()->price);
        $this->assertSame(0, ProductOffer::query()->whereNotNull('merged_from_id')->count());
    }

    public function test_a_merged_product_can_be_merged_again_and_still_be_split(): void
    {
        [$a, $b, $c] = [$this->supplier('first'), $this->supplier('second'), $this->supplier('third')];
        [$one, $two, $three] = [$this->product($a, 'iPhone 18', 5000), $this->product($b, 'iPhone 18', 4800), $this->product($c, 'iPhone 18', 4900)];
        $merger = app(ProductMerger::class);

        $merger->merge($two, [$three]);
        $merger->merge($one, [$two->fresh()]);

        $this->assertSame($one->id, $three->fresh()->merged_into_id);
        $this->assertSame(3, $one->offers()->count());

        $merger->split($three->fresh());

        $this->assertSame(2, $one->offers()->count());
        $this->assertSame(1, $three->offers()->count());
    }

    public function test_products_without_a_supplier_are_refused(): void
    {
        $main = $this->product($this->supplier('first'), 'iPhone 18', 5000);

        $this->expectException(DomainException::class);
        app(ProductMerger::class)->merge($main, [Product::query()->where('sku', 'jbl')->sole()]);
    }

    public function test_the_old_link_leads_to_the_remaining_product(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $main = $this->product($this->supplier('first'), 'iPhone 18 Pro 256GB', 5000);
        $duplicate = $this->product($this->supplier('second'), 'Apple iPhone 18 Pro 256GB eSIM', 4800);
        app(ProductMerger::class)->merge($main, [$duplicate]);

        $this->get('/ka/product/'.$duplicate->kaTranslation->slug)->assertRedirect(Catalog::find($main->id)['url']);
    }

    #[DataProvider('names')]
    public function test_pairs_are_suggested_by_name(string $first, string $second, bool $expected): void
    {
        $finder = app(DuplicateFinder::class);
        [$a, $b] = [$finder->signature($first, 'Apple'), $finder->signature($second, 'Apple')];

        $this->assertSame($expected, $a['bucket'] === $b['bucket'] && $finder->compare($a, $b) !== null);
    }

    public static function names(): array
    {
        return [
            'georgian colour' => ['Apple iPhone 18 Pro Max 256GB Burgundy', 'მობილური ტელეფონი iPhone 18 Pro Max 256 GB შინდისფერი', true],
            'ram given once' => ['iPhone 18 Pro Max 12/256GB Black', 'iPhone 18 Pro Max 5G 256GB Black', true],
            'other storage' => ['iPhone 18 Pro Max 256GB Burgundy', 'iPhone 18 Pro Max 512GB Burgundy', false],
            'other colour' => ['iPhone 18 Pro Max 256GB Burgundy', 'iPhone 18 Pro Max 256GB Black', false],
            'other model' => ['iPhone 18 Pro Max 256GB Black', 'iPhone 18 Pro 256GB Black', false],
            'other generation' => ['iPhone 18 Pro 256GB Black', 'iPhone 17 Pro 256GB Black', false],
        ];
    }

    public function test_the_admin_scans_dismisses_and_merges_pairs(): void
    {
        $main = $this->product($this->supplier('first'), 'Apple iPhone 18 Pro Max 256GB Burgundy', 5000);
        $duplicate = $this->product($this->supplier('second'), 'iPhone 18 Pro Max 256GB eSIM Burgundy', 4800);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageProductDuplicates::class)->callAction('scan')->assertHasNoActionErrors();
        $pair = ProductDuplicate::query()->sole();
        $this->assertSame(['esim'], $pair->differences);

        Livewire::test(ManageProductDuplicates::class)
            ->assertCanSeeTableRecords([$pair])
            ->callTableAction('dismiss', $pair)
            ->assertCanNotSeeTableRecords([$pair])
            ->callAction('scan')
            ->assertCanNotSeeTableRecords([$pair])
            ->set('activeTab', 'dismissed')
            ->callTableAction('reopen', $pair)
            ->set('activeTab', 'pending')
            ->callTableAction('keepFirst', $pair)
            ->assertCanNotSeeTableRecords([$pair]);

        $this->assertSame($main->id, $duplicate->fresh()->merged_into_id);
        $this->assertEquals(4800, $main->fresh()->price);

        Livewire::test(ListProducts::class)->assertCanNotSeeTableRecords([$duplicate]);

        Livewire::test(OffersRelationManager::class, ['ownerRecord' => $main->fresh(), 'pageClass' => EditProduct::class])
            ->assertSee('ახლა ეს ჩანს საიტზე')
            ->callTableAction('split', $main->offers()->whereNotNull('merged_from_id')->sole());

        $this->assertNull($duplicate->fresh()->merged_into_id);
    }

    public function test_the_admin_merges_selected_products_and_attaches_one_by_hand(): void
    {
        $main = $this->product($this->supplier('first'), 'iPhone 18 Pro', 5000);
        $second = $this->product($this->supplier('second'), 'Aifoni 18', 4800);
        $third = $this->product($this->supplier('third'), 'Apple 18Pro', 4700);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ListProducts::class)
            ->callTableBulkAction('merge', [$main, $second], ['main_id' => $main->id])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame($main->id, $second->fresh()->merged_into_id);

        Livewire::test(OffersRelationManager::class, ['ownerRecord' => $main->fresh(), 'pageClass' => EditProduct::class])
            ->callTableAction('attach', data: ['product_ids' => [$third->id]])
            ->assertHasNoTableActionErrors();

        $this->assertSame(3, $main->offers()->count());
        $this->assertEquals(4700, $main->fresh()->price);
    }
}

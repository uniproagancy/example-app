<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\ViewOrder;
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
        $this->assertSame([], $line['options']);
        $this->assertSame([['name' => 'დინამიკის მონტაჟი', 'price' => 150.0]], $line['services']);
        $this->assertSame('დინამიკის მონტაჟი (+150 ₾)', $line['variant']);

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
        $this->assertNull($item->options);
        $this->assertSame([['name' => 'დინამიკის მონტაჟი', 'price' => 150.0, 'quantity' => 2, 'total' => 300.0]], $item->serviceLines());
        $this->assertEquals((float) $speaker->price, $item->productUnitPrice());
    }

    public function test_quick_order_includes_the_chosen_service(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $service = $this->installation();
        $speaker = Product::query()->where('sku', 'jbl')->first();

        Livewire::test('quick-order', ['productId' => $speaker->id])
            ->set('name', 'ნინო ბერიძე')
            ->set('phone', '555 12 34 56')
            ->set('payment', 'cash')
            ->call('submit', 2, [], [$service->id])
            ->assertHasNoErrors()
            ->assertSet('sent', true);

        $order = Order::query()->with('items')->sole();
        $item = $order->items->sole();

        $this->assertEquals(((float) $speaker->price + 150) * 2, (float) $order->total);
        $this->assertEquals((float) $speaker->price + 150, (float) $item->unit_price);
        $this->assertNull($item->options);
        $this->assertSame([['name' => 'დინამიკის მონტაჟი', 'price' => 150.0, 'quantity' => 2, 'total' => 300.0]], $item->serviceLines());
        $this->assertEquals((float) $speaker->price, $item->productUnitPrice());
    }

    public function test_a_product_listed_in_a_price_row_gets_that_price(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $service = $this->installation();
        $speaker = Product::query()->where('sku', 'jbl')->first();
        $service->prices()->create(['label' => '12000 BTU', 'price' => 180, 'product_ids' => [(string) $speaker->id]]);

        $offered = collect(ProductServices::forProduct(Catalog::find($speaker->id)))->sole();

        $this->assertEquals(180, $offered['price']);
        $this->assertSame('12000 BTU', $offered['tier']);

        $this->get(Catalog::find($speaker->id)['url'])->assertSee('12000 BTU')->assertSee('+180 ₾');

        session(['cart' => [$speaker->id.'+'.$service->id => 2]]);
        $line = collect(Cart::lines(Cart::items()))->sole();

        $this->assertEquals(((float) $speaker->price + 180) * 2, $line['subtotal']);

        $service->update(['price' => null]);
        $other = Product::query()->whereIn('category_id', ProductServices::categoryScope([Category::query()->where('code', 'tv')->value('id')]))->whereKeyNot($speaker->id)->first();

        $this->assertNull(collect(ProductServices::forProduct(Catalog::find($other->id)))->sole()['price'], 'Without a base price other products get the service with no price.');
        $this->assertEquals(180, collect(ProductServices::forProduct(Catalog::find($speaker->id)))->sole()['price']);
    }

    public function test_a_service_without_a_price_shows_a_note_and_the_operator_prices_it_later(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $service = $this->installation();
        $service->update(['price' => null, 'price_note' => ['ka' => 'ფასი დამოკიდებულია მილის სიგრძეზე']]);
        $speaker = Product::query()->where('sku', 'jbl')->first();

        $this->get(Catalog::find($speaker->id)['url'])
            ->assertOk()
            ->assertSee('დინამიკის მონტაჟი')
            ->assertSee('ფასი დამოკიდებულია მილის სიგრძეზე');

        Livewire::test('cart')->call('add', $speaker->id, 2, [], [$service->id]);
        $line = collect(Cart::lines(Cart::items()))->sole();

        $this->assertEquals((float) $speaker->price, $line['price']);
        $this->assertSame([['name' => 'დინამიკის მონტაჟი', 'price' => null]], $line['services']);
        $this->assertSame('დინამიკის მონტაჟი (ფასი დაზუსტდება)', $line['variant']);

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

        $order = Order::query()->with('items')->sole();
        $item = $order->items->sole();
        $this->assertSame([['name' => 'დინამიკის მონტაჟი', 'price' => null, 'quantity' => 2, 'total' => null]], $item->serviceLines());

        $this->get($order->invoiceUrl('ka'))->assertOk()->assertSee('დინამიკის მონტაჟი');

        $admin = User::factory()->admin()->create();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee('ფასი დასაზუსტებელია')
            ->call('setServicePrice', 'i'.$item->id, 0, '120')
            ->assertDontSee('ფასი დასაზუსტებელია')
            ->call('save')
            ->assertHasNoErrors();

        $item->refresh();
        $this->assertSame([['name' => 'დინამიკის მონტაჟი', 'price' => 120]], $item->services);
        $this->assertEquals((float) $speaker->price + 120, (float) $item->unit_price);
        $this->assertEquals(((float) $speaker->price + 120) * 2, (float) $item->total);
    }

    public function test_admin_order_and_invoice_show_the_service_as_its_own_row(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $admin = User::factory()->admin()->create();
        $speaker = Product::query()->where('sku', 'jbl')->first();
        $order = Order::query()->create([
            'number' => 'EL-654321', 'status' => 'new', 'source' => 'checkout', 'first_name' => 'Nino', 'phone' => '555000000',
            'email' => 'nino@example.com', 'payment_method' => 'cash', 'subtotal' => 1258, 'discount' => 0, 'shipping' => 0,
            'total' => 1258, 'locale' => 'ka', 'user_id' => $admin->id,
        ]);
        $order->items()->create([
            'product_id' => $speaker->id, 'name' => 'JBL Charge 6', 'services' => [['name' => 'დინამიკის მონტაჟი', 'price' => 180]],
            'unit_price' => 629, 'quantity' => 2, 'total' => 1258,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSeeInOrder(['JBL Charge 6', '449 ₾', '898 ₾', 'დინამიკის მონტაჟი', 'value="180"', '360 ₾', '1 258 ₾'])
            ->call('increment', 'i'.$order->items()->value('id'))
            ->call('save')
            ->assertHasNoErrors();

        $item = $order->items()->sole();
        $this->assertSame(3, $item->quantity);
        $this->assertSame([['name' => 'დინამიკის მონტაჟი', 'price' => 180]], $item->services);
        $this->assertEquals(1887, (float) $order->fresh()->total);

        $this->get($order->invoiceUrl('ka'))
            ->assertOk()
            ->assertSeeInOrder(['JBL Charge 6', '449 ₾', '1 347 ₾', 'დინამიკის მონტაჟი', '180 ₾', '540 ₾']);

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->call('removeService', 'i'.$item->id, 0)
            ->assertDontSee('დინამიკის მონტაჟი')
            ->call('save')
            ->assertHasNoErrors();

        $item->refresh();
        $this->assertNull($item->services);
        $this->assertEquals(449, (float) $item->unit_price);
        $this->assertEquals(1347, (float) $item->total);
        $this->assertEquals(1347, (float) $order->fresh()->total);
    }

    public function test_migration_moves_service_labels_out_of_old_order_options(): void
    {
        $this->installation();
        $order = Order::query()->create([
            'number' => 'EL-111111', 'status' => 'new', 'source' => 'quick', 'first_name' => 'Nino', 'phone' => '555000000',
            'payment_method' => 'cash', 'subtotal' => 629, 'discount' => 0, 'shipping' => 0, 'total' => 629, 'locale' => 'ka',
        ]);
        $item = $order->items()->create([
            'product_id' => Product::query()->where('sku', 'jbl')->value('id'), 'name' => 'JBL Charge 6',
            'options' => ['შავი', 'დინამიკის მონტაჟი (+1 180 ₾)', 'სხვა (+5 ₾)'], 'unit_price' => 1629, 'quantity' => 1, 'total' => 1629,
        ]);
        $migration = require database_path('migrations/2026_12_15_000057_add_services_to_order_items.php');
        $migration->down();
        $migration->up();

        $item->refresh();
        $this->assertSame(['შავი', 'სხვა (+5 ₾)'], $item->options);
        $this->assertSame([['name' => 'დინამიკის მონტაჟი', 'price' => 1180]], $item->services);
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
                'prices' => [
                    ['label' => '12000 BTU', 'price' => 180, 'product_ids' => [Product::query()->where('sku', 'jbl')->value('id')]],
                ],
                'is_active' => true,
            ])
            ->assertHasNoActionErrors();

        $service = ProductService::query()->sole();

        $this->assertSame('კონდიციონერის მონტაჟი', $service->name['ka']);
        $this->assertSame([$tv], $service->categories()->pluck('categories.id')->all());
        $this->assertSame(['12000 BTU'], $service->prices()->pluck('label')->all());
        $this->assertSame(180.0, collect(ProductServices::forProduct(Catalog::find(Product::query()->where('sku', 'jbl')->value('id'))))->value('price'));
        $this->assertSame('კონდიციონერის მონტაჟი', collect(ProductServices::forProduct(Catalog::find(Product::query()->where('sku', 'jbl')->value('id'))))->value('name'));
    }
}

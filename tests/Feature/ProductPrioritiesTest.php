<?php

namespace Tests\Feature;

use App\Filament\Pages\ProductPriorities;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Catalog;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductPrioritiesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_prioritized_products_lead_the_catalog_and_their_home_section(): void
    {
        $bestSeller = Product::query()->where('is_active', true)->orderByDesc('price')->firstOrFail();
        $order = Order::query()->create(['number' => 'EL-100002', 'status' => 'new', 'payment_method' => 'cash', 'first_name' => 'ა', 'phone' => '555', 'subtotal' => 1, 'discount' => 0, 'shipping' => 0, 'total' => 1, 'locale' => 'ka']);
        $order->items()->create(['product_id' => $bestSeller->id, 'name' => 'x', 'unit_price' => 1, 'quantity' => 3, 'total' => 3]);
        Catalog::flush();

        $section = Catalog::sections()->first(fn (array $section) => $section['products']->count() >= 3);
        $last = $section['products']->last()['id'];
        $other = Catalog::products()->where('id', '!=', $bestSeller->id)->last()['id'];

        Product::query()->whereKey($last)->update(['priority' => 5]);
        Product::query()->whereKey($other)->update(['priority' => 10]);
        Catalog::flush();

        $this->assertSame($last, Catalog::sections()->firstWhere('id', $section['id'])['products']->first()['id']);

        $popular = Livewire::test('pages::catalog')->get('results')->pluck('id')->values();
        $this->assertSame($other, $popular[0]);
        $this->assertSame($last, $popular[1]);
        $this->assertSame($bestSeller->id, $popular[2]);

        $byPrice = Livewire::test('pages::catalog')->call('setSort', 'price_asc')->get('results')->pluck('price')->all();
        $sorted = $byPrice;
        sort($sorted);
        $this->assertSame($sorted, $byPrice);
    }

    public function test_admin_manages_priorities_from_its_own_page(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        [$first, $second, $third] = Product::query()->where('is_active', true)->where('stock', '>', 0)->orderByDesc('id')->take(3)->get()->all();
        $hidden = Product::query()->whereKeyNot([$first->id, $second->id, $third->id])->firstOrFail();
        $hidden->update(['stock' => 0]);
        $first->update(['priority' => 7]);

        $this->get(ProductPriorities::getUrl())->assertOk()->assertSee(__('admin.product_priorities.label'));

        Livewire::test(ProductPriorities::class)
            ->assertCanSeeTableRecords([$first, $second, $third])
            ->assertCanNotSeeTableRecords([$hidden])
            ->filterTable('prioritized')
            ->assertCanSeeTableRecords([$first])
            ->assertCanNotSeeTableRecords([$second, $third]);

        Livewire::test(ProductPriorities::class)
            ->callTableAction('toTop', $second)
            ->callTableBulkAction('setPriority', [$third], data: ['priority' => 3]);

        $this->assertSame(8, $second->fresh()->priority);
        $this->assertSame(3, $third->fresh()->priority);
        $this->assertSame($second->id, Catalog::products()->first()['id']);

        Livewire::test(ProductPriorities::class)
            ->callTableBulkAction('clearPriority', [$first, $second, $third]);

        $this->assertSame(0, Product::query()->whereKey([$first->id, $second->id, $third->id])->sum('priority'));
    }
}

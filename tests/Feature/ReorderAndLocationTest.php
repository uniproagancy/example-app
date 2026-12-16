<?php

namespace Tests\Feature;

use App\Filament\Courier\Pages\Deliveries;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Cart;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReorderAndLocationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_a_past_order_can_be_put_back_in_the_cart(): void
    {
        $user = User::factory()->create();
        $speaker = Product::query()->where('sku', 'jbl')->first();
        $order = Order::query()->create([
            'number' => 'EL-222222', 'user_id' => $user->id, 'status' => 'completed', 'first_name' => 'Nino', 'phone' => '555000000',
            'payment_method' => 'cash', 'subtotal' => 100, 'discount' => 0, 'shipping' => 0, 'total' => 100, 'locale' => 'ka',
        ]);
        $order->items()->create(['product_id' => $speaker->id, 'name' => 'JBL', 'unit_price' => 100, 'quantity' => 2, 'total' => 200]);
        $order->items()->create(['product_id' => null, 'name' => 'Removed item', 'unit_price' => 10, 'quantity' => 1, 'total' => 10]);

        Livewire::actingAs($user)
            ->test('pages::account', ['tab' => 'orders'])
            ->assertSee(__('account.orders.reorder'))
            ->call('reorder', $order->id)
            ->assertRedirect(route('checkout'));

        $this->assertSame([(string) $speaker->id => 2], collect(Cart::items())->mapWithKeys(fn ($quantity, $key) => [(string) $key => $quantity])->all());

        $stranger = Order::query()->create([
            'number' => 'EL-333333', 'user_id' => User::factory()->create()->id, 'status' => 'completed', 'first_name' => 'Gio', 'phone' => '555000001',
            'payment_method' => 'cash', 'subtotal' => 100, 'discount' => 0, 'shipping' => 0, 'total' => 100, 'locale' => 'ka',
        ]);

        Livewire::actingAs($user)->test('pages::account')->call('reorder', $stranger->id)->assertNotFound();
    }

    public function test_checkout_saves_the_map_pin_and_staff_get_navigation_links(): void
    {
        $this->refreshApplicationWithLocale('ka');
        $speaker = Product::query()->where('sku', 'jbl')->first();
        session(['cart' => [(string) $speaker->id => 1]]);

        Livewire::test('pages::checkout')
            ->set('firstName', 'ნინო')
            ->set('lastName', 'ბერიძე')
            ->set('phone', '+995 555 12 34 56')
            ->set('email', 'nino@mail.ge')
            ->set('address', 'ჭავჭავაძის გამზ. 21')
            ->set('latitude', 41.7098765)
            ->set('longitude', 44.7654321)
            ->set('agree', true)
            ->call('choose', 'payment', 'transfer')
            ->call('placeOrder')
            ->assertHasNoErrors();

        $order = Order::query()->sole();
        $this->assertEqualsWithDelta(41.7098765, $order->latitude, 0.0000001);
        $this->assertEqualsWithDelta(44.7654321, $order->longitude, 0.0000001);
        $this->assertSame('https://www.google.com/maps/search/?api=1&query=41.709877,44.765432', $order->mapLinks()['google']);
        $this->assertSame('https://waze.com/ul?ll=41.709877,44.765432&navigate=yes', $order->mapLinks()['waze']);

        $order->update(['status' => 'confirmed']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertSee('openstreetmap.org/export/embed.html', false)
            ->assertSee('waze.com/ul?ll=41.709877,44.765432', false);

        Filament::setCurrentPanel(Filament::getPanel('courier'));
        $this->actingAs(User::factory()->courier()->create());

        Livewire::test(Deliveries::class)
            ->assertSee($order->number)
            ->assertSee('google.com/maps/search/?api=1&amp;query=41.709877,44.765432', false)
            ->assertSee(__('courier.deliveries.pinned'));
    }

    public function test_an_order_without_a_pin_falls_back_to_the_address_text(): void
    {
        $order = new Order(['address' => 'რუსთაველის 1']);

        $this->assertNull($order->mapLinks()['embed']);
        $this->assertStringContainsString(rawurlencode('რუსთაველის 1, საქართველო'), $order->mapLinks()['google']);
        $this->assertNull((new Order)->mapLinks());
    }
}

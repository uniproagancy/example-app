<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Supplier;
use App\Services\Import\Drivers\Alta\AltaDriver;
use App\Services\Import\Drivers\Alta\AltaStockSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class AltaStockTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function api(array $rows): AltaDriver
    {
        $driver = Mockery::mock(AltaDriver::class);
        $driver->shouldReceive('stockRows')->andReturn($rows);
        $driver->shouldReceive('refreshStock')->andReturn(count($rows));

        return $driver;
    }

    public function test_products_missing_from_the_alta_api_are_switched_off_and_come_back_on_their_own(): void
    {
        $alta = Supplier::query()->where('code', 'alta')->sole();
        $alta->update(['is_active' => true]);
        $other = Supplier::query()->where('code', '!=', 'alta')->firstOrFail();
        $other->update(['is_active' => true]);

        [$listed, $missing, $elsewhere, $hiddenByAdmin] = Product::query()->orderBy('id')->take(4)->get()->all();
        Product::query()->whereKey([$listed->id, $missing->id, $elsewhere->id])->update(['is_active' => true]);
        $hiddenByAdmin->update(['is_active' => false]);

        $listed->offers()->create(['supplier_id' => $alta->id, 'external_id' => 'A-1', 'cost_price' => 100, 'stock' => 2]);
        $missing->offers()->create(['supplier_id' => $alta->id, 'external_id' => 'A-2', 'cost_price' => 100, 'stock' => 3]);
        $elsewhere->offers()->create(['supplier_id' => $alta->id, 'external_id' => 'A-3', 'cost_price' => 100, 'stock' => 1]);
        $elsewhere->offers()->create(['supplier_id' => $other->id, 'external_id' => 'O-3', 'cost_price' => 100, 'stock' => 4]);
        $hiddenByAdmin->offers()->create(['supplier_id' => $alta->id, 'external_id' => 'A-4', 'cost_price' => 100, 'stock' => 1]);

        $result = app(AltaStockSynchronizer::class)->sync($alta, $this->api(['A-1' => ['quantity' => 5], 'A-4' => ['quantity' => 2]]));

        $this->assertSame(1, $result['products_disabled']);
        $this->assertTrue($listed->fresh()->is_active);
        $this->assertFalse($missing->fresh()->is_active);
        $this->assertSame('alta', $missing->fresh()->hidden_by);
        $this->assertSame(0, $missing->fresh()->stock);
        $this->assertTrue($elsewhere->fresh()->is_active);
        $this->assertFalse($hiddenByAdmin->fresh()->is_active);

        $result = app(AltaStockSynchronizer::class)->sync($alta, $this->api(['A-1' => ['quantity' => 5], 'A-2' => ['quantity' => 1], 'A-4' => ['quantity' => 2]]));

        $this->assertSame(1, $result['products_restored']);
        $this->assertTrue($missing->fresh()->is_active);
        $this->assertNull($missing->fresh()->hidden_by);
        $this->assertSame(1, $missing->fresh()->stock);
        $this->assertFalse($hiddenByAdmin->fresh()->is_active);
    }

    public function test_switching_a_product_on_by_hand_forgets_that_alta_switched_it_off(): void
    {
        $product = Product::query()->firstOrFail();
        $product->forceFill(['is_active' => false, 'hidden_by' => AltaStockSynchronizer::HIDDEN_BY])->save();

        $product->update(['is_active' => true]);

        $this->assertNull($product->fresh()->hidden_by);
    }
}

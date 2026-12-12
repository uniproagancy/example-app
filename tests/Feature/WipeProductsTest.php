<?php

namespace Tests\Feature;

use App\Console\Commands\WipeProducts;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WipeProductsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_nothing_is_deleted_without_the_typed_confirmation(): void
    {
        $products = Product::query()->count();

        $this->artisan('products:wipe')
            ->expectsQuestion('This cannot be undone. Type '.WipeProducts::CONFIRMATION.' to continue', 'yes')
            ->expectsOutputToContain('Nothing was deleted.')
            ->assertFailed();

        $this->assertSame($products, Product::query()->count());
    }

    public function test_every_product_table_is_emptied_while_orders_categories_and_suppliers_stay(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/1/photo.webp', 'x');

        $product = Product::query()->firstOrFail();
        $order = Order::query()->create([
            'number' => 'EL-100001', 'status' => 'new', 'source' => 'checkout', 'first_name' => 'Nino', 'phone' => '555000000',
            'payment_method' => 'cash', 'payment_status' => 'pending', 'subtotal' => 100, 'discount' => 0, 'shipping' => 0, 'total' => 100, 'locale' => 'ka',
        ]);
        $order->items()->create(['product_id' => $product->id, 'name' => 'Kettle', 'unit_price' => 100, 'quantity' => 1, 'total' => 100]);
        DB::table('jobs')->insert(['queue' => 'import:alta', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);

        $categories = Category::query()->count();
        $suppliers = Supplier::query()->count();

        $this->artisan('products:wipe')
            ->expectsQuestion('This cannot be undone. Type '.WipeProducts::CONFIRMATION.' to continue', WipeProducts::CONFIRMATION)
            ->assertSuccessful();

        foreach (WipeProducts::TABLES as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }

        $line = $order->items()->sole();
        $this->assertNull($line->product_id);
        $this->assertSame('Kettle', $line->name);
        $this->assertSame($categories, Category::query()->count());
        $this->assertSame($suppliers, Supplier::query()->count());
        $this->assertSame(['default'], DB::table('jobs')->pluck('queue')->all());
        Storage::disk('public')->assertMissing('products/1/photo.webp');

        $this->refreshApplicationWithLocale('ka');
        $this->get('/ka')->assertOk();
    }
}

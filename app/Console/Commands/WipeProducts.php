<?php

namespace App\Console\Commands;

use App\Support\Catalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

#[Signature('products:wipe {--force : skip the typed confirmation}')]
#[Description('Delete every product with its photos, specs, filters, brands and supplier data. Orders, categories and suppliers stay.')]
class WipeProducts extends Command
{
    public const CONFIRMATION = 'WIPE';

    public const TABLES = [
        'attribute_value_product',
        'campaign_product',
        'favorites',
        'price_alerts',
        'deals',
        'product_spec_translations',
        'product_specs',
        'product_options',
        'product_images',
        'product_offers',
        'product_translations',
        'products',
        'supplier_stocks',
        'supplier_attribute_map',
        'supplier_category_map',
        'attribute_category',
        'attribute_value_translations',
        'attribute_values',
        'attribute_translations',
        'attributes',
        'brands',
    ];

    public function handle(): int
    {
        $tables = array_values(array_filter(self::TABLES, fn (string $table) => Schema::hasTable($table)));

        $this->line('Database: <options=bold>'.DB::connection()->getDatabaseName().'</>');
        $this->table(['table', 'rows'], array_map(fn (string $table) => [$table, DB::table($table)->count()], $tables));

        $linkedItems = DB::table('order_items')->whereNotNull('product_id')->count();
        $queuedImports = DB::table('jobs')->where('queue', 'like', 'import:%')->count();

        $this->line("Order lines that keep their name and price but lose the product link: {$linkedItems}");
        $this->line("Queued import jobs that will be dropped: {$queuedImports}");
        $this->line('Product photos in storage/app/public/products will be deleted.');
        $this->newLine();

        if (! $this->option('force') && $this->ask('This cannot be undone. Type '.self::CONFIRMATION.' to continue') !== self::CONFIRMATION) {
            $this->warn('Nothing was deleted.');

            return self::FAILURE;
        }

        DB::table('order_items')->whereNotNull('product_id')->update(['product_id' => null]);
        DB::table('jobs')->where('queue', 'like', 'import:%')->delete();

        Schema::withoutForeignKeyConstraints(function () use ($tables): void {
            foreach ($tables as $table) {
                DB::table($table)->truncate();
            }
        });

        Storage::disk('public')->deleteDirectory('products');
        Catalog::flush();

        $this->info('Done: '.count($tables).' tables emptied.');

        return self::SUCCESS;
    }
}

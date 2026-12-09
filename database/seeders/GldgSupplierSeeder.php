<?php

namespace Database\Seeders;

use App\Models\Supplier;
use App\Services\Import\Drivers\Gldg\GldgDriver;
use App\Services\Import\Drivers\Gldg\GldgJson;
use Illuminate\Database\Seeder;

class GldgSupplierSeeder extends Seeder
{
    public function run(): void
    {
        Supplier::firstOrCreate(['code' => 'gldg'], [
            'is_active' => true,
            'name' => 'GlobalDistribution',
            'driver' => GldgDriver::class,
            'priority' => 50,
            'config' => [
                'locale' => 'ka',
                'price_from' => 'retail',
                'retail_markup' => 25,
                'stock_levels' => GldgJson::STOCK_LEVELS,
                'publish_on_import' => true,
            ],
            'markup' => [],
        ]);
    }
}

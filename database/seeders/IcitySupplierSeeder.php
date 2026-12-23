<?php

namespace Database\Seeders;

use App\Models\Supplier;
use App\Services\Import\Drivers\Icity\IcityDriver;
use Illuminate\Database\Seeder;

class IcitySupplierSeeder extends Seeder
{
    public function run(): void
    {
        Supplier::withTrashed()->firstOrCreate(['code' => 'icity'], [
            'is_active' => false,
            'name' => 'iCity',
            'driver' => IcityDriver::class,
            'priority' => 60,
            'config' => [
                'base_url' => 'https://icity.ge',
                'locale' => 'ka',
                'timeout' => 60,
                'stock_units' => 5,
                'require_stock' => true,
                'require_image' => true,
                'category_depth' => 3,
                'skip_categories' => ['სერვისი', 'პროგრამული მომსახურება'],
            ],
            'markup' => [],
        ]);
    }
}

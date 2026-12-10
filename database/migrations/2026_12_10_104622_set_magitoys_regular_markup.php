<?php

use App\Models\Supplier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    public function up(): void
    {
        $supplier = Supplier::query()->where('code', 'magitoys')->first();

        if (! $supplier) {
            return;
        }

        $supplier->update(['config' => [...($supplier->config ?? []), 'regular_markup' => 20]]);

        Artisan::call('products:reprice', ['supplier' => 'magitoys']);
    }

    public function down(): void {}
};

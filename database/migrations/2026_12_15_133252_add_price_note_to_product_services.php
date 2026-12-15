<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_services', 'price_note')) {
            Schema::table('product_services', function (Blueprint $table) {
                $table->json('price_note')->nullable()->after('price');
            });
        }

        Schema::table('product_service_prices', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_services', 'price_note')) {
            Schema::table('product_services', function (Blueprint $table) {
                $table->dropColumn('price_note');
            });
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('price_alerts', 'kind')) {
            Schema::table('price_alerts', function (Blueprint $table) {
                $table->string('kind', 10)->default('price')->after('channel');
            });
        }

        if (! Schema::hasIndex('price_alerts', ['product_id', 'contact', 'kind'], 'unique')) {
            Schema::table('price_alerts', function (Blueprint $table) {
                $table->unique(['product_id', 'contact', 'kind']);
            });
        }

        if (Schema::hasIndex('price_alerts', ['product_id', 'contact'], 'unique')) {
            Schema::table('price_alerts', function (Blueprint $table) {
                $table->dropUnique(['product_id', 'contact']);
            });
        }
    }

    public function down(): void {}
};

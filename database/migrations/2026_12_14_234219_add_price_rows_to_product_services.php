<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_services', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->nullable()->change();
        });

        if (! Schema::hasTable('product_service_prices')) {
            Schema::create('product_service_prices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_service_id')->constrained()->cascadeOnDelete();
                $table->string('label');
                $table->decimal('price', 10, 2);
                $table->json('product_ids')->nullable();
                $table->unsignedInteger('position')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_service_prices');
    }
};

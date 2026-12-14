<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_services', function (Blueprint $table) {
            $table->id();
            $table->json('name');
            $table->json('description')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_service_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_service_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->decimal('price', 10, 2);
            $table->json('product_ids')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('category_product_service', function (Blueprint $table) {
            $table->foreignId('product_service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_service_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_product_service');
        Schema::dropIfExists('product_service_prices');
        Schema::dropIfExists('product_services');
    }
};

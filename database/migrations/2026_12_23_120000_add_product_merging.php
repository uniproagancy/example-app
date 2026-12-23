<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MOVED = ['product_offers', 'order_items', 'product_reviews'];

    public function up(): void
    {
        if (! Schema::hasColumn('products', 'merged_into_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->unsignedBigInteger('merged_into_id')->nullable()->index();
            });
        }

        foreach (self::MOVED as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'merged_from_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->unsignedBigInteger('merged_from_id')->nullable()->index();
                });
            }
        }

        if (! Schema::hasTable('product_duplicates')) {
            Schema::create('product_duplicates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('first_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('second_id')->constrained('products')->cascadeOnDelete();
                $table->unsignedTinyInteger('score')->default(0);
                $table->json('differences')->nullable();
                $table->timestamp('dismissed_at')->nullable();
                $table->timestamps();

                $table->unique(['first_id', 'second_id']);
                $table->index(['dismissed_at', 'score']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_duplicates');

        foreach (self::MOVED as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'merged_from_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropIndex(['merged_from_id']);
                    $table->dropColumn('merged_from_id');
                });
            }
        }

        if (Schema::hasColumn('products', 'merged_into_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex(['merged_into_id']);
                $table->dropColumn('merged_into_id');
            });
        }
    }
};

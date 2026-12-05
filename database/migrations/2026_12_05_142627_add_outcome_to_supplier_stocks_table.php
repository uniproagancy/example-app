<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_stocks', function (Blueprint $table) {
            $table->string('outcome', 24)->nullable()->after('data');
            $table->timestamp('outcome_at')->nullable()->after('outcome');

            $table->index(['supplier_id', 'outcome']);
        });
    }

    public function down(): void
    {
        Schema::table('supplier_stocks', function (Blueprint $table) {
            $table->dropIndex(['supplier_id', 'outcome']);
            $table->dropColumn(['outcome', 'outcome_at']);
        });
    }
};

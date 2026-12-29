<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'referral_code')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('referral_code', 20)->nullable()->unique();
            });
        }

        if (! Schema::hasColumn('promo_codes', 'max_uses')) {
            Schema::table('promo_codes', function (Blueprint $table) {
                $table->unsignedInteger('max_uses')->nullable()->after('min_subtotal');
            });
        }

        if (! Schema::hasColumn('promo_codes', 'max_discount')) {
            Schema::table('promo_codes', function (Blueprint $table) {
                $table->decimal('max_discount', 10, 2)->nullable()->after('min_subtotal');
            });
        }

        if (! Schema::hasTable('referrals')) {
            Schema::create('referrals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
                $table->foreignId('promo_code_id')->nullable()->constrained()->nullOnDelete();
                $table->timestamp('rewarded_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
    }
};

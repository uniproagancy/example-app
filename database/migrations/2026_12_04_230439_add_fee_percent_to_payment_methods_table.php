<?php

use App\Services\Payments\Drivers\BogInstallment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->decimal('fee_percent', 5, 2)->default(0)->after('max_total');
        });

        DB::table('payment_methods')
            ->where('driver', 'bog-installment')
            ->where(fn ($query) => $query->whereNull('installment_type')->orWhere('installment_type', '!=', BogInstallment::ZERO))
            ->update(['fee_percent' => round((float) config('bog.installment.handling_fee', 0.05) * 100, 2)]);

        foreach ([
            'tbc-installment' => config('tbc.installment.handling_fee', 0.05),
            'credo-installment' => config('credo.fee', 0.10),
            'credo-split' => config('credo.split.fee', 0.0),
        ] as $driver => $fee) {
            DB::table('payment_methods')->where('driver', $driver)->update(['fee_percent' => round((float) $fee * 100, 2)]);
        }
    }

    public function down(): void
    {
        Schema::table('payment_methods', function (Blueprint $table) {
            $table->dropColumn('fee_percent');
        });
    }
};

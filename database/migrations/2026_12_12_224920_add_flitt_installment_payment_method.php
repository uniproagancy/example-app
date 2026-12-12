<?php

use App\Models\PaymentMethod;
use App\Services\Payments\Drivers\FlittInstallment;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        if (PaymentMethod::query()->where('code', 'flitt_installment')->exists()) {
            return;
        }

        $method = PaymentMethod::query()->create([
            'code' => 'flitt_installment',
            'driver' => FlittInstallment::NAME,
            'logo' => '/img/payments/tbc-1.png',
            'is_active' => false,
            'is_online' => true,
            'on_quick_order' => true,
            'min_total' => 300,
            'fee_percent' => 0,
            'sort_order' => (int) PaymentMethod::query()->max('sort_order') + 1,
        ]);

        $method->saveTranslations(PaymentMethodSeeder::FLITT_INSTALLMENT);
    }

    public function down(): void {}
};

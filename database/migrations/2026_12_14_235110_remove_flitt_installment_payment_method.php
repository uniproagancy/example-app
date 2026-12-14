<?php

use App\Models\PaymentMethod;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        PaymentMethod::query()
            ->where('driver', 'flitt-installment')
            ->get()
            ->each(function (PaymentMethod $method): void {
                $method->update(['is_active' => false]);
                $method->delete();
            });
    }

    public function down(): void {}
};

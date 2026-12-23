<?php

use Database\Seeders\IcitySupplierSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new IcitySupplierSeeder)->run();
    }

    public function down(): void {}
};

<?php

use Database\Seeders\GldgSupplierSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new GldgSupplierSeeder)->run();
    }

    public function down(): void {}
};

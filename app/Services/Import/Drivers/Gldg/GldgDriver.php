<?php

namespace App\Services\Import\Drivers\Gldg;

use App\Models\Supplier;
use App\Services\Import\ProductPayload;
use App\Services\Import\SupplierDriver;

class GldgDriver implements SupplierDriver
{
    public function __construct(public Supplier $supplier) {}

    public function ids(): iterable
    {
        return [];
    }

    public function fetch(string $externalId): ?ProductPayload
    {
        return null;
    }
}

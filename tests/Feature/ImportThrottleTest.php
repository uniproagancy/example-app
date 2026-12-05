<?php

namespace Tests\Feature;

use App\Jobs\ImportProductJob;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ImportThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_jobs_over_the_supplier_rate_wait_for_their_turn_instead_of_going_back_to_the_queue(): void
    {
        Sleep::fake(syncWithCarbon: true);

        $supplier = Supplier::query()->create([
            'code' => 'slow',
            'name' => 'Slow',
            'driver' => 'none',
            'is_active' => false,
            'priority' => 10,
            'config' => ['rate' => 2],
            'markup' => [],
        ]);

        foreach (['A', 'B', 'C'] as $externalId) {
            ImportProductJob::dispatchSync($supplier->id, $externalId);
        }

        Sleep::assertSleptTimes(1);
    }
}

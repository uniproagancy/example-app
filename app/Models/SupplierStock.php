<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['supplier_id', 'external_id', 'quantity', 'cost_price', 'data', 'outcome', 'outcome_at', 'synced_at'])]
class SupplierStock extends Model
{
    public const SAVED = 'saved';

    public const SHEET_EMPTY = 'sheet_empty';

    public const GONE = 'gone';

    public const UNAVAILABLE = 'unavailable';

    public const FAILED = 'failed';

    public const PENDING = 'pending';

    public static function mark(int $supplierId, string|array $externalIds, ?string $outcome): void
    {
        foreach (array_chunk(array_map('strval', (array) $externalIds), 500) as $chunk) {
            static::query()
                ->where('supplier_id', $supplierId)
                ->whereIn('external_id', $chunk)
                ->update(['outcome' => $outcome, 'outcome_at' => $outcome === null ? null : now()]);
        }
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'cost_price' => 'decimal:2',
            'data' => 'array',
            'outcome_at' => 'datetime',
            'synced_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }
}

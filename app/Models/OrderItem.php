<?php

namespace App\Models;

use App\Support\ProductServices;
use App\Support\Warranty;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['order_id', 'product_id', 'name', 'options', 'services', 'unit_price', 'quantity', 'total', 'warranty_months', 'serial_number', 'serial_photo', 'supplier_ordered_at', 'supplier_ordered_by', 'pickup_warehouse', 'pickup_address', 'pickup_note', 'picked_up_at', 'picked_up_by'])]
class OrderItem extends Model
{
    protected function casts(): array
    {
        return [
            'options' => 'array',
            'services' => 'array',
            'unit_price' => 'decimal:2',
            'quantity' => 'integer',
            'total' => 'decimal:2',
            'warranty_months' => 'integer',
            'supplier_ordered_at' => 'datetime',
            'picked_up_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (OrderItem $item): void {
            $item->warranty_months ??= Warranty::monthsFor($item->product_id);
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_ordered_by');
    }

    public function pickedUpBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'picked_up_by');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return array<int, array{name: string, price: float|null, quantity: int, total: float|null}>
     */
    public function serviceLines(): array
    {
        return collect($this->services ?? [])
            ->filter(fn ($service) => is_array($service) && filled($service['name'] ?? null))
            ->map(fn (array $service) => [
                'name' => (string) $service['name'],
                'price' => isset($service['price']) ? (float) $service['price'] : null,
                'quantity' => (int) $this->quantity,
                'total' => isset($service['price']) ? round((float) $service['price'] * (int) $this->quantity, 2) : null,
            ])
            ->values()
            ->all();
    }

    public function productUnitPrice(): float
    {
        return round((float) $this->unit_price - collect($this->serviceLines())->sum('price'), 2);
    }

    public function productTotal(): float
    {
        return round($this->productUnitPrice() * (int) $this->quantity, 2);
    }

    /**
     * @return array<int, string>
     */
    public function describedOptions(): array
    {
        return [
            ...array_values((array) $this->options),
            ...collect($this->serviceLines())->map(fn (array $service) => ProductServices::label($service['name'], $service['price']))->all(),
        ];
    }

    public function warrantyMonths(): int
    {
        return $this->warranty_months ?: Warranty::defaultMonths();
    }

    public function warrantyLabel(?string $locale = null): string
    {
        return Warranty::label($this->warrantyMonths(), $locale);
    }

    public function warrantyEndsAt(): ?Carbon
    {
        $startsAt = $this->order?->warranty_starts_at;

        return $startsAt?->copy()->addMonthsNoOverflow($this->warrantyMonths())->subDay();
    }

    public function warrantyState(): string
    {
        if (! $this->order?->warrantyIssued() || ($endsAt = $this->warrantyEndsAt()) === null) {
            return 'pending';
        }

        return $endsAt->endOfDay()->isFuture() ? 'active' : 'expired';
    }
}

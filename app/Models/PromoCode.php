<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Support\Referrals;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['code', 'percent', 'min_subtotal', 'max_discount', 'max_uses', 'is_active', 'starts_at', 'ends_at'])]
class PromoCode extends Model
{
    use LogsActivity;
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'percent' => 'integer',
            'min_subtotal' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'max_uses' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public static function findUsable(string $code, float $subtotal): ?self
    {
        $promo = static::query()
            ->where('code', mb_strtoupper(trim($code)))
            ->where('is_active', true)
            ->first();

        if (! $promo) {
            return Referrals::promoFor($code, $subtotal);
        }

        if (($promo->starts_at && $promo->starts_at->isFuture()) || ($promo->ends_at && $promo->ends_at->isPast())) {
            return null;
        }

        if ($promo->min_subtotal !== null && $subtotal < (float) $promo->min_subtotal) {
            return null;
        }

        return $promo->isUsedUp() ? null : $promo;
    }

    public static function countedOrders(): Builder
    {
        return Order::query()
            ->whereNotIn('status', Order::LOST_STATUSES)
            ->where('payment_status', '!=', Order::PAYMENT_FAILED);
    }

    public function isUsedUp(): bool
    {
        return $this->max_uses !== null && static::countedOrders()->where('promo_code', $this->code)->count() >= $this->max_uses;
    }

    public function discountFor(float $subtotal): float
    {
        $discount = round($subtotal * $this->percent / 100);

        return $this->max_discount !== null ? min($discount, (float) $this->max_discount) : $discount;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['referrer_id', 'order_id', 'promo_code_id', 'rewarded_at'])]
class Referral extends Model
{
    protected function casts(): array
    {
        return [
            'rewarded_at' => 'datetime',
        ];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id')->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function promoCode(): BelongsTo
    {
        return $this->belongsTo(PromoCode::class);
    }

    public function state(): string
    {
        if ($this->order === null || $this->order->trashed() || in_array($this->order->status, Order::LOST_STATUSES, true)) {
            return 'lost';
        }

        if ($this->promoCode === null) {
            return $this->rewarded_at === null ? 'waiting' : 'lost';
        }

        return $this->promoCode->isUsedUp() ? 'used' : 'earned';
    }
}

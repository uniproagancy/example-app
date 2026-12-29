<?php

namespace App\Support;

use App\Models\Order;
use App\Models\PromoCode;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ReferralRewardNotification;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

class Referrals
{
    public const COOKIE = 'invited_by';

    public const COOKIE_MINUTES = 60 * 24 * 30;

    public const DEFAULTS = [
        'referral_friend_percent' => 5,
        'referral_reward_percent' => 5,
        'referral_min_subtotal' => 200,
        'referral_max_discount' => 50,
        'referral_reward_days' => 90,
    ];

    public static function enabled(): bool
    {
        return Setting::get('referral_enabled') === '1' && static::value('referral_friend_percent') > 0;
    }

    public static function value(string $key): int
    {
        return (int) Setting::get($key, (string) self::DEFAULTS[$key]);
    }

    public static function codeFor(User $user): string
    {
        if (blank($user->referral_code)) {
            do {
                $code = 'M'.static::random(6);
            } while (User::withTrashed()->where('referral_code', $code)->exists() || PromoCode::withTrashed()->where('code', $code)->exists());

            $user->forceFill(['referral_code' => $code])->saveQuietly();
        }

        return $user->referral_code;
    }

    public static function link(User $user): string
    {
        return route('referral.link', ['code' => static::codeFor($user)]);
    }

    public static function owner(?string $code): ?User
    {
        $code = mb_strtoupper(trim((string) $code));

        if ($code === '' || ! static::enabled()) {
            return null;
        }

        return User::query()->where('referral_code', $code)->first();
    }

    public static function promoFor(string $code, float $subtotal): ?PromoCode
    {
        $owner = static::owner($code);

        if (! $owner || $subtotal < static::value('referral_min_subtotal')) {
            return null;
        }

        return new PromoCode([
            'code' => $owner->referral_code,
            'percent' => static::value('referral_friend_percent'),
            'max_discount' => static::value('referral_max_discount') ?: null,
        ]);
    }

    public static function invitedBy(): ?string
    {
        return static::owner(request()->cookie(self::COOKIE))?->referral_code;
    }

    public static function forget(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    public static function allows(User $owner, ?User $buyer, ?string $phone, ?string $email): bool
    {
        $phone = static::phoneTail($phone);
        $email = mb_strtolower(trim((string) $email));

        if ($buyer?->is($owner) || ($email !== '' && $email === mb_strtolower($owner->email)) || ($phone !== '' && $phone === static::phoneTail($owner->phone))) {
            return false;
        }

        if ($buyer === null && $phone === '' && $email === '') {
            return true;
        }

        return ! PromoCode::countedOrders()
            ->where(function ($query) use ($buyer, $phone, $email): void {
                $query->when($buyer, fn ($query) => $query->orWhere('user_id', $buyer->id))
                    ->when($email !== '', fn ($query) => $query->orWhere('email', $email))
                    ->when($phone !== '', fn ($query) => $query->orWhereRaw("replace(replace(replace(replace(phone, ' ', ''), '-', ''), '(', ''), ')', '') like ?", ['%'.$phone]));
            })
            ->exists();
    }

    public static function record(Order $order): void
    {
        $owner = static::owner($order->promo_code);

        if ($owner) {
            Referral::query()->firstOrCreate(['order_id' => $order->id], ['referrer_id' => $owner->id]);
        }
    }

    public static function statusChanged(Order $order): void
    {
        if ($order->status === 'completed') {
            static::reward($order);
        } elseif (in_array($order->status, Order::LOST_STATUSES, true)) {
            static::revoke($order);
        }
    }

    protected static function reward(Order $order): void
    {
        $referral = DB::transaction(function () use ($order): ?Referral {
            $referral = Referral::query()->where('order_id', $order->id)->lockForUpdate()->first();

            if (! $referral) {
                return null;
            }

            if ($referral->rewarded_at !== null) {
                $referral->promoCode?->update(['is_active' => true]);

                return null;
            }

            $percent = static::value('referral_reward_percent');

            if ($percent <= 0 || $referral->referrer === null || $referral->referrer->trashed()) {
                return null;
            }

            do {
                $code = 'BONUS-'.static::random(7);
            } while (PromoCode::withTrashed()->where('code', $code)->exists());

            $promo = PromoCode::query()->create([
                'code' => $code,
                'percent' => $percent,
                'min_subtotal' => static::value('referral_min_subtotal') ?: null,
                'max_discount' => static::value('referral_max_discount') ?: null,
                'max_uses' => 1,
                'is_active' => true,
                'ends_at' => now()->addDays(max(1, static::value('referral_reward_days'))),
            ]);

            $referral->update(['promo_code_id' => $promo->id, 'rewarded_at' => now()]);

            return $referral;
        });

        if ($referral && $referral->referrer->wantsNotification('mail')) {
            defer(fn () => rescue(fn () => $referral->referrer->notify((new ReferralRewardNotification($referral->promoCode))->locale(Locales::default()))));
        }
    }

    protected static function revoke(Order $order): void
    {
        $promo = Referral::query()->where('order_id', $order->id)->first()?->promoCode;

        if ($promo && ! $promo->isUsedUp()) {
            $promo->update(['is_active' => false]);
        }
    }

    protected static function phoneTail(?string $phone): string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 9 ? substr($digits, -9) : '';
    }

    protected static function random(int $length): string
    {
        return collect(range(1, $length))
            ->map(fn () => 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'[random_int(0, 31)])
            ->implode('');
    }
}

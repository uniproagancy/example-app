<?php

namespace App\Notifications;

use App\Models\PromoCode;
use App\Notifications\Concerns\DescribesOrder;
use App\Support\Site;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReferralRewardNotification extends Notification
{
    use DescribesOrder;

    public function __construct(public PromoCode $promo) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.referral.subject', ['percent' => $this->promo->percent, 'site' => Site::name()]))
            ->greeting(__('notifications.referral.greeting'))
            ->line(__('notifications.referral.intro'))
            ->line(__('notifications.referral.code', ['code' => $this->promo->code, 'percent' => $this->promo->percent, 'date' => $this->promo->ends_at->format('d.m.Y')]))
            ->action(__('notifications.referral.action'), route('catalog'))
            ->line(static::noReplyNote())
            ->salutation(__('notifications.salutation', ['site' => Site::name()]));
    }
}

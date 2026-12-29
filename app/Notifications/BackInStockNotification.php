<?php

namespace App\Notifications;

use App\Notifications\Concerns\DescribesOrder;
use App\Support\Catalog;
use App\Support\Site;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BackInStockNotification extends Notification
{
    use DescribesOrder;

    public function __construct(public string $productName, public string $url, public float $price) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.back_in_stock.subject', ['product' => $this->productName, 'site' => Site::name()]))
            ->greeting(__('notifications.back_in_stock.greeting'))
            ->line(__('notifications.back_in_stock.intro', ['product' => $this->productName]))
            ->line(__('notifications.back_in_stock.price', ['price' => Catalog::money($this->price)]))
            ->action(__('notifications.back_in_stock.action'), $this->url)
            ->line(__('notifications.back_in_stock.outro'))
            ->line(static::noReplyNote())
            ->salutation(__('notifications.salutation', ['site' => Site::name()]));
    }
}

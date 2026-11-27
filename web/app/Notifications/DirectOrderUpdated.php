<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class DirectOrderUpdated extends Notification
{
    public function __construct(public string $orderId) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['order_id' => $this->orderId];
    }
}

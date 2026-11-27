<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyEmailCode extends Notification
{
    public function __construct(public string $code, public string $workspace) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your SBC verification code')
            ->greeting('Verify your email')
            ->line('Enter this six-digit code in your SBC '.ucfirst($this->workspace).' portal:')
            ->line($this->code)->line('This code expires in 10 minutes. If you did not create an account, you can ignore this email.');
    }
}

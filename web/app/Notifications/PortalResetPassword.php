<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PortalResetPassword extends Notification
{
    public function __construct(public string $token, public string $workspace) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Reset your SBC password')->greeting('Reset your password')
            ->line('We received a password reset request for your SBC account.')
            ->action('Reset password', route($this->workspace.'.password.reset', ['token' => $this->token, 'email' => $notifiable->email]))
            ->line('This link expires in 60 minutes. If you did not request a reset, no action is needed.');
    }
}

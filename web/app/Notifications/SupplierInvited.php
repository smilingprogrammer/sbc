<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SupplierInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $token, public string $businessName, public ?string $message)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Invitation to apply as an SBC supplier')->line('You are invited to apply for '.$this->businessName.'.')->line($this->message ?: 'Complete your business application for SBC review.')->line('An invitation does not grant supplier approval. The link expires in seven days.')->action('Accept invitation', route('supplier.invitation.show', ['token' => $this->token]));
    }
}

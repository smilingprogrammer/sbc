<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SupplierStatusChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $supplierId, public string $status, public string $reason)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toArray(object $notifiable): array
    {
        return ['supplier_id' => $this->supplierId, 'status' => $this->status, 'reason' => $this->reason];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your SBC supplier application')->line('Application status: '.str_replace('_', ' ', $this->status).'.')->line($this->reason)->action('View application', route('supplier.application.status'));
    }
}

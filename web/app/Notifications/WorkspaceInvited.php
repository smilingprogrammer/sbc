<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvited extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $workspace, public string $token)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Your SBC workspace invitation')->line('You have been invited to the '.$this->workspace.' workspace. This invitation expires in seven days.')->action('Set up your account', route($this->workspace.'.team.accept', ['token' => $this->token]));
    }
}

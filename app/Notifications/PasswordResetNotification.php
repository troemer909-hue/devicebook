<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = url('/reset-password?token='.$this->token.'&email='.urlencode($notifiable->getEmailForPasswordReset()));

        return (new MailMessage)
            ->subject(__('auth.mail.reset.subject'))
            ->greeting(__('auth.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('auth.mail.reset.line'))
            ->action(__('auth.mail.reset.action'), $url)
            ->line(__('auth.mail.reset.expire', ['minutes' => config('auth.passwords.users.expire')]))
            ->line(__('auth.mail.reset.ignore'));
    }
}

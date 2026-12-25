<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class InvitationNotification extends TemplatedMail
{
    public function __construct(public readonly string $token) {}

    public static function sample(): static
    {
        return new static('beispiel-token');
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = url('/reset-password?invitation=1&token='.$this->token.'&email='.urlencode($notifiable->getEmailForPasswordReset()));

        return (new MailMessage)
            ->subject(__('auth.mail.invite.subject'))
            ->greeting(__('auth.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('auth.mail.invite.line'))
            ->action(__('auth.mail.invite.action'), $url)
            ->line(__('auth.mail.invite.expire', ['minutes' => config('auth.passwords.users.expire')]));
    }
}

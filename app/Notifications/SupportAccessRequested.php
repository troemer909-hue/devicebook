<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Information an Mandantenadministratoren: Die Plattformverwaltung bittet um zeitlich begrenzten Lesezugriff. */
class SupportAccessRequested extends TemplatedMail
{
    public function __construct(public readonly string $reason, public readonly ?string $ticket, public readonly int $minutes) {}

    public static function sample(): static
    {
        return new static('Beispielgrund', 'T-1001', 60);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('support.mail.subject'))
            ->greeting(__('auth.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('support.mail.line'))
            ->line(__('support.mail.reason', ['reason' => $this->reason]));
        if ($this->ticket !== null) {
            $mail->line(__('support.mail.ticket', ['ticket' => $this->ticket]));
        }

        return $mail
            ->line(__('support.mail.duration', ['minutes' => $this->minutes]))
            ->line(__('support.mail.hint'))
            ->action(__('support.mail.action'), url('/settings/support'));
    }
}

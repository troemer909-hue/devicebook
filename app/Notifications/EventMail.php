<?php

namespace App\Notifications;

use App\Notifications\Center\NotificationCenter;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * E-Mail zu einem Ereignis des Notification Centers (DB-089): Fristen, Service, Termine. Der Betreff nennt nur die Art des Ereignisses, nie
 * Gerätenamen, Referenzen oder Personen; Einzelheiten stehen im Text, der in der Sprache des Empfängers entsteht.
 */
class EventMail extends TemplatedMail
{
    /** @param  array<string, mixed>  $params */
    public function __construct(public readonly string $event, public readonly array $params, public readonly ?string $link = null) {}

    public static function sample(): static
    {
        return new static('deadline.soon', ['device_name' => 'Beispielgerät', 'kind' => 'maintenance', 'due_on' => '2027-01-31', 'days' => 25], '/geraete/beispiel');
    }

    public function template(): string
    {
        return 'EventMail';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('notifications.mail.subject.'.str_replace('.', '_', $this->event)))
            ->greeting(__('auth.mail.greeting', ['name' => $notifiable->name]))
            ->line(app(NotificationCenter::class)->text($this->event, $this->params))
            ->action(__('notifications.mail.open'), url($this->link ?? '/'))
            ->line(__('notifications.mail.settings_hint', ['url' => url('/einstellungen/benachrichtigungen')]));
    }
}

<?php

namespace App\Notifications;

use App\Notifications\Center\NotificationCenter;
use Illuminate\Notifications\Messages\MailMessage;

/** Tägliche Zusammenfassung mehrerer Ereignisse (DB-089), wenn der Benutzer „täglich“ statt „sofort“ gewählt hat. Betreff ohne Inhalte. */
class DigestMail extends TemplatedMail
{
    /** @param  array<int, array{event: string, params: array<string, mixed>}>  $items */
    public function __construct(public readonly array $items) {}

    public static function sample(): static
    {
        return new static([
            ['event' => 'deadline.overdue', 'params' => ['device_name' => 'Beispielgerät', 'kind' => 'inspection', 'due_on' => '2027-01-05', 'days' => -3]],
            ['event' => 'service.status', 'params' => ['reference' => 'SR-00001', 'status' => 'in_progress']],
        ]);
    }

    public function template(): string
    {
        return 'DigestMail';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject(__('notifications.mail.digest_subject'))->greeting(__('auth.mail.greeting', ['name' => $notifiable->name]))->line(__('notifications.mail.digest_intro', ['count' => count($this->items)]));
        foreach ($this->items as $i) {
            $mail->line('• '.app(NotificationCenter::class)->text($i['event'], $i['params']));
        }

        return $mail->action(__('notifications.mail.open'), url('/'))->line(__('notifications.mail.settings_hint', ['url' => url('/einstellungen/benachrichtigungen')]));
    }
}

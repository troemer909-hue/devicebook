<?php

namespace App\Listeners;

use App\Models\MailLog;
use App\Models\User;
use App\Notifications\TemplatedMail;
use Illuminate\Notifications\Events\NotificationSent;

/** Schreibt erfolgreich versendete Vorlagen-Mails ins Versandprotokoll (ohne Adresse und Inhalt). */
class LogSentMail
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'mail' || ! $event->notification instanceof TemplatedMail) {
            return;
        }
        MailLog::query()->create([
            'template' => $event->notification->template(),
            'user_id' => $event->notifiable instanceof User ? $event->notifiable->getKey() : null,
            'locale' => $event->notification->locale ?? app()->getLocale(),
            'status' => 'sent',
        ]);
    }
}

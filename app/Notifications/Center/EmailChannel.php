<?php

namespace App\Notifications\Center;

use App\Models\NotificationDigestItem;
use App\Models\User;
use App\Notifications\DigestMail;
use App\Notifications\EventMail;

/** E-Mail-Kanal (DB-089): „sofort“ als einzelne Nachricht, „täglich“ als wartender Eintrag für die Zusammenfassung. Immer in der Sprache des Empfängers. */
class EmailChannel
{
    /** @param  array<string, mixed>  $params */
    public function send(User $user, string $event, string $category, array $params, string $frequency, ?string $link = null): void
    {
        if ($frequency === 'daily') {
            NotificationDigestItem::query()->create(['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'event' => $event, 'params' => $params, 'link' => $link]);

            return;
        }
        $user->notify((new EventMail($event, $params, $link))->locale($user->locale->value));
    }

    /** Wartende Einträge je Benutzer in einer Nachricht versenden und löschen. @return int Anzahl versendeter Zusammenfassungen */
    public function sendDigests(): int
    {
        $sent = 0;
        NotificationDigestItem::query()->orderBy('created_at')->get()->groupBy('user_id')->each(function ($items, $userId) use (&$sent) {
            $user = User::query()->find($userId);
            if ($user) {
                $user->notify((new DigestMail($items->map(fn ($i) => ['event' => $i->event, 'params' => $i->params ?? []])->all()))->locale($user->locale->value));
                $sent++;
            }
            NotificationDigestItem::query()->whereKey($items->pluck('id'))->delete();
        });

        return $sent;
    }
}

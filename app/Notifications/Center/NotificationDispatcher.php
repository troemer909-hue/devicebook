<?php

namespace App\Notifications\Center;

use App\Enums\UserStatus;
use App\Models\NotificationLog;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Zentrale Zustellung (DB-088). Je Empfänger, Ereignisschlüssel (`dedupeKey`) und Kanal wird höchstens einmal zugestellt: Die Einmaligkeit
 * sichert ein eindeutiger Schlüssel in `notification_log`, nicht der Aufrufer. Ein wiederholter Job oder ein doppeltes Ereignis erzeugt deshalb
 * keine Dubletten. Kanäle schaltet der Benutzer je Kategorie (Standard: an). Eine fehlgeschlagene Zustellung bricht den Auslöser nie ab.
 */
class NotificationDispatcher
{
    public function __construct(private readonly EmailChannel $email) {}

    /**
     * @param  array<string, mixed>  $params  nur Kennungen und Zustände, keine Freitexte
     * @return array<int, string> Kanäle, über die tatsächlich neu zugestellt wurde
     */
    public function notify(User $user, string $event, string $category, string $dedupeKey, array $params, ?string $link = null): array
    {
        if ($user->status !== UserStatus::Active) {
            return [];
        }
        $sent = [];
        foreach (config('notifications.channels') as $channel) {
            $pref = NotificationPreference::query()->where('user_id', $user->id)->where('category', $category)->where('channel', $channel)->first();
            if (! ($pref?->enabled ?? (bool) (config('notifications.defaults')[$channel] ?? false))) {
                continue;
            }
            try {
                NotificationLog::query()->create(['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'dedupe_key' => $dedupeKey, 'channel' => $channel, 'status' => 'sent']);
            } catch (UniqueConstraintViolationException) {
                continue; // schon zugestellt
            }
            try {
                if ($channel === 'in_app') {
                    UserNotification::query()->create(['tenant_id' => $user->tenant_id, 'user_id' => $user->id, 'event' => $event, 'category' => $category, 'dedupe_key' => $dedupeKey, 'params' => $params, 'link' => $link]);
                } else {
                    $this->email->send($user, $event, $category, $params, $pref?->frequency ?? 'immediate', $link);
                }
                $sent[] = $channel;
            } catch (\Throwable $e) {
                NotificationLog::query()->where('user_id', $user->id)->where('dedupe_key', $dedupeKey)->where('channel', $channel)->update(['status' => 'failed']);
                report($e);
            }
        }

        return $sent;
    }
}

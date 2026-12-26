<?php

namespace App\Notifications\Center;

use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Lesen, Markieren und Einstellungen der eigenen Benachrichtigungen (DB-088/090). Alles läuft über die Benutzerkennung des Aufrufers. */
class NotificationCenter
{
    /** @return array{items: Collection<int, UserNotification>, unread: int} */
    public function list(User $user, bool $unreadOnly, int $limit): array
    {
        $q = UserNotification::query()->where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id');
        if ($unreadOnly) {
            $q->whereNull('read_at');
        }

        return ['items' => $q->limit(min($limit, (int) config('notifications.list_limit')))->get(), 'unread' => UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->count()];
    }

    /** @param  array<int, string>  $ids */
    public function findMany(User $user, array $ids): Collection
    {
        return UserNotification::query()->where('user_id', $user->id)->whereKey($ids)->get();
    }

    public function markRead(UserNotification $n): UserNotification
    {
        if ($n->read_at === null) {
            $n->forceFill(['read_at' => now()])->save();
        }

        return $n;
    }

    public function markAllRead(User $user): int
    {
        return UserNotification::query()->where('user_id', $user->id)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /** @return array<int, array{category: string, channel: string, enabled: bool, frequency: string}> */
    public function preferences(User $user): array
    {
        $stored = NotificationPreference::query()->where('user_id', $user->id)->get()->keyBy(fn ($p) => $p->category.'|'.$p->channel);
        $out = [];
        foreach (config('notifications.categories') as $category) {
            foreach (config('notifications.channels') as $channel) {
                $p = $stored[$category.'|'.$channel] ?? null;
                $out[] = ['category' => $category, 'channel' => $channel, 'enabled' => $p ? $p->enabled : (bool) config('notifications.defaults')[$channel], 'frequency' => $p?->frequency ?? 'immediate'];
            }
        }

        return $out;
    }

    /** @param  array<int, array<string, mixed>>  $items */
    public function savePreferences(User $user, array $items): void
    {
        foreach ($items as $i) {
            $row = NotificationPreference::query()->firstOrNew(['user_id' => $user->id, 'category' => $i['category'], 'channel' => $i['channel']]);
            $row->tenant_id = $user->tenant_id;
            $row->enabled = (bool) $i['enabled'];
            if ($i['channel'] === 'email' && isset($i['frequency'])) {
                $row->frequency = $i['frequency'];
            }
            $row->save();
        }
    }

    /** Anzeigetext in der Sprache des Aufrufers aus Ereignis und Kennwerten (nie Freitext). @param  array<string, mixed>  $params */
    public function text(string $event, array $params): string
    {
        $kind = isset($params['kind']) ? (__('notifications.kinds.'.$params['kind']) !== 'notifications.kinds.'.$params['kind'] ? __('notifications.kinds.'.$params['kind']) : $params['kind']) : '';
        $status = isset($params['status']) ? (__('notifications.statuses.'.$params['status']) !== 'notifications.statuses.'.$params['status'] ? __('notifications.statuses.'.$params['status']) : $params['status']) : '';

        return __('notifications.events.'.str_replace('.', '_', $event), [
            'device' => $params['device_name'] ?? '', 'kind' => $kind, 'due_on' => $params['due_on'] ?? '', 'days' => $params['days'] ?? '', 'reference' => $params['reference'] ?? '',
            'status' => $status, 'starts_at' => isset($params['starts_at']) ? Carbon::parse($params['starts_at'])->format('d.m.Y H:i') : '',
        ]);
    }
}

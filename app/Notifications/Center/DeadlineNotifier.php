<?php

namespace App\Notifications\Center;

use App\Enums\UserStatus;
use App\Models\Device;
use App\Models\DueDate;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Erinnerungen an Fristen (DB-088): bei 90, 30 und 7 Tagen vor Fälligkeit und bei Überfälligkeit, je Frist und Fälligkeitsdatum genau einmal je
 * Empfänger (Schlüssel enthält Gegenstand, Fälligkeitsdatum und Stufe; eine neue Fälligkeit nach Erledigung erinnert wieder). Empfänger sind aktive
 * Benutzer des Mandanten, die den Bereich ansehen dürfen und das Gerät sehen (Kundenorganisation und Standort). Der Lauf ist idempotent.
 */
class DeadlineNotifier
{
    /** Gegenstandsart der Frist → Recht, das zum Empfang berechtigt. */
    private const PERMISSION = ['maintenance_plan' => 'maintenance.view', 'instrument' => 'instruments.view', 'warranty' => 'warranties.view'];

    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    /** @return array{checked: int, delivered: int} */
    public function run(): array
    {
        $checked = $delivered = 0;
        $users = [];
        DueDate::query()->whereIn('status', ['soon', 'overdue'])->whereNotNull('days_remaining')->whereNotNull('device_id')->orderBy('id')->each(function (DueDate $d) use (&$checked, &$delivered, &$users) {
            $stage = $this->stage((int) $d->days_remaining);
            $perm = self::PERMISSION[$d->subject_type] ?? null;
            if ($stage === null || $perm === null) {
                return;
            }
            $checked++;
            $device = Device::query()->find($d->device_id);
            if (! $device) {
                return;
            }
            $key = 'deadline:'.$d->subject_type.':'.$d->subject_id.':'.($d->due_on?->toDateString() ?? 'none').':'.$stage;
            $event = $stage === 'overdue' ? 'deadline.overdue' : 'deadline.soon';
            foreach ($this->recipients($d->tenant_id, $users, $perm, $device) as $user) {
                $delivered += $this->dispatcher->notify($user, $event, 'deadline', $key, [
                    'device_id' => $device->id, 'device_name' => $device->name, 'kind' => $d->kind, 'due_on' => $d->due_on?->toDateString(), 'days' => (int) $d->days_remaining, 'stage' => $stage,
                ], '/geraete/'.$device->id) === [] ? 0 : 1;
            }
        });

        return ['checked' => $checked, 'delivered' => $delivered];
    }

    /** Höchste erreichte Stufe: überfällig, 7, 30, 90 oder keine. */
    public function stage(int $days): ?string
    {
        if ($days < 0) {
            return 'overdue';
        }
        $reached = array_filter(config('notifications.deadline_thresholds'), fn (int $t) => $days <= $t);

        return $reached === [] ? null : (string) min($reached);
    }

    /**
     * @param  array<string, Collection<int, User>>  $cache
     * @return Collection<int, User>
     */
    private function recipients(string $tenantId, array &$cache, string $permission, Device $device): Collection
    {
        $cache[$tenantId] ??= User::query()->where('tenant_id', $tenantId)->where('status', UserStatus::Active->value)->get();

        return $cache[$tenantId]->filter(fn (User $u) => $u->hasPermission($permission) && ($u->contextOrganizationIds() === null || in_array($device->organization_id, $u->contextOrganizationIds(), true)) && Device::query()->visibleTo($u)->where('tenant_id', $tenantId)->whereKey($device->id)->exists())->values();
    }
}

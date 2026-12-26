<?php

namespace App\Maintenance;

use App\Models\Device;
use App\Models\MaintenanceTask;
use App\Models\Organization;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Kalenderdaten (DB-076): offene Wartungs- und Prüfaufgaben im Zeitraum, nach geplantem Termin, sonst Fälligkeit.
 * Wer Aufgaben nicht verwalten darf (Techniker), sieht nur die ihm zugewiesenen. Ein Termin verschiebt nie die Frist (`due_on`).
 */
class CalendarQuery
{
    public const LIMIT = 500;

    /**
     * @param  array<string, mixed>  $filters  from, to, organization_id, site_id, assignee_id
     * @return Collection<int, array<string, mixed>>
     */
    public function items(User $user, array $filters): Collection
    {
        $devices = Device::query()->visibleTo($user);
        if (! empty($filters['organization_id'])) {
            $devices->where('organization_id', $filters['organization_id']);
        }
        if (! empty($filters['site_id'])) {
            $devices->where('site_id', $filters['site_id']);
        }
        $q = MaintenanceTask::query()->where('status', 'open')->whereIn('device_id', $devices->select('devices.id'));
        if (! $user->hasPermission('maintenance.manage')) {
            $q->where('assignee_id', $user->id);
        } elseif (! empty($filters['assignee_id'])) {
            $q->where('assignee_id', $filters['assignee_id']);
        }
        if (! empty($filters['from'])) {
            $q->whereRaw('COALESCE(planned_for, due_on) >= ?', [$filters['from']]);
        }
        if (! empty($filters['to'])) {
            $q->whereRaw('COALESCE(planned_for, due_on) <= ?', [$filters['to']]);
        }
        $tasks = $q->orderByRaw('COALESCE(planned_for, due_on) IS NULL')->orderByRaw('COALESCE(planned_for, due_on)')->orderBy('id')->limit(self::LIMIT)->get();
        $dev = Device::query()->whereIn('id', $tasks->pluck('device_id'))->get(['id', 'name', 'site_id', 'organization_id'])->keyBy('id');
        $sites = Site::query()->whereIn('id', $dev->pluck('site_id'))->pluck('name', 'id');
        $orgs = Organization::query()->whereIn('id', $dev->pluck('organization_id'))->pluck('name', 'id');
        $people = User::query()->whereIn('id', $tasks->pluck('assignee_id')->filter())->pluck('name', 'id');

        return $tasks->map(function (MaintenanceTask $t) use ($dev, $sites, $orgs, $people) {
            $d = $dev[$t->device_id] ?? null;

            return [
                'id' => $t->id, 'kind' => $t->kind, 'title' => $t->title, 'date' => ($t->planned_for ?? $t->due_on)?->toDateString(), 'planned_for' => $t->planned_for?->toDateString(), 'due_on' => $t->due_on?->toDateString(),
                'overdue' => $t->due_on !== null && $t->due_on->isBefore(today()), 'device_id' => $t->device_id, 'device_name' => $d?->name, 'site_id' => $d?->site_id, 'site_name' => $d ? ($sites[$d->site_id] ?? null) : null,
                'organization_id' => $d?->organization_id, 'organization_name' => $d ? ($orgs[$d->organization_id] ?? null) : null, 'assignee_id' => $t->assignee_id, 'assignee_name' => $t->assignee_id ? ($people[$t->assignee_id] ?? null) : null,
            ];
        });
    }
}

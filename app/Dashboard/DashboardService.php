<?php

namespace App\Dashboard;

use App\Enums\OperatingStatus;
use App\Models\Device;
use App\Models\DeviceType;
use App\Models\DueDate;
use App\Models\MaintenanceTask;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Kennzahlen und Listen des Dashboards (DB-077, Konzept 3.2). Alle Zahlen und Listen gehen von derselben, auf den Benutzer und die Filter
 * eingeschränkten Gerätemenge aus (`devices()`); dadurch stimmen Kennzahl und Liste überein. Kundenbenutzer sehen nur Geräte ihrer Organisation
 * (Mandanten- und Organisationsbereich gelten global) und weder Messmittel noch interne Zuständigkeiten.
 */
class DashboardService
{
    public const FILTERS = ['site_id', 'manufacturer_id', 'device_type_id', 'category_id', 'status'];

    /** Fristarten, die auf dem Dashboard erscheinen. */
    private const KINDS = ['maintenance', 'inspection'];

    /** Zeitraum der anstehenden Termine in Tagen. */
    public const APPOINTMENT_DAYS = 14;

    /** @param  array<string, mixed>  $filters */
    public function devices(User $user, array $filters = []): Builder
    {
        $q = Device::query()->visibleTo($user);
        foreach (['site_id', 'manufacturer_id', 'device_type_id'] as $f) {
            if (! empty($filters[$f])) {
                $q->where($f, $filters[$f]);
            }
        }
        if (! empty($filters['category_id'])) {
            $q->whereIn('device_type_id', DeviceType::query()->where('category_id', $filters['category_id'])->select('id'));
        }
        if (! empty($filters['status'])) {
            $q->where('operating_status', $filters['status']);
        }

        return $q;
    }

    /** Service (interne Inhalte sichtbar) oder Kunde. */
    public function scope(User $user): string
    {
        return $user->hasPermission('content.view_internal') ? 'service' : 'customer';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function summary(User $user, array $filters = []): array
    {
        $devices = $this->devices($user, $filters);
        $row = (clone $devices)->selectRaw(
            'count(*) as registered, '
            .'sum(case when decommissioned_on is null and operating_status = ? then 1 else 0 end) as active, '
            .'sum(case when decommissioned_on is null and operating_status = ? then 1 else 0 end) as blocked, '
            .'sum(case when decommissioned_on is null and operating_status = ? then 1 else 0 end) as fault, '
            .'sum(case when decommissioned_on is null and operating_status = ? then 1 else 0 end) as unclear',
            [OperatingStatus::Active->value, OperatingStatus::Blocked->value, OperatingStatus::Fault->value, OperatingStatus::Unclear->value],
        )->first();
        $deadlines = $this->deadlines($user, $filters)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $today = today()->toDateString();
        $to = today()->addDays(self::APPOINTMENT_DAYS)->toDateString();
        $out = [
            'scope' => $this->scope($user),
            'filters' => array_filter(array_intersect_key($filters, array_flip(self::FILTERS))),
            'counts' => [
                'devices_registered' => (int) $row->registered,
                'devices_active' => (int) $row->active,
                'devices_blocked' => (int) $row->blocked,
                'devices_fault' => (int) $row->fault,
                'devices_unclear' => (int) $row->unclear,
                'deadlines_soon' => (int) ($deadlines['soon'] ?? 0),
                'deadlines_overdue' => (int) ($deadlines['overdue'] ?? 0),
                'appointments' => $this->appointments($user, $filters, false)->whereBetween('planned_for', [$today, $to])->count(),
                'service_requests' => ServiceRequest::query()->whereNotIn('status', ['completed', 'cancelled'])->whereIn('device_id', $this->devices($user, $filters)->select('devices.id'))->count(),
                'warranties_expiring' => DueDate::query()->where('kind', 'warranty')->where('status', 'soon')->whereIn('device_id', $this->devices($user, $filters)->select('devices.id'))->count(),
            ],
            'appointment_days' => self::APPOINTMENT_DAYS,
        ];
        if ($user->hasPermission('instruments.view')) {
            $i = DueDate::query()->where('subject_type', 'instrument')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $out['counts']['instruments_soon'] = (int) ($i['soon'] ?? 0);
            $out['counts']['instruments_overdue'] = (int) ($i['overdue'] ?? 0);
        }

        return $out;
    }

    /**
     * Fristen der sichtbaren Geräte (Wartung, Prüfung); Grundlage der Kennzahlen und der Fristenliste.
     *
     * @param  array<string, mixed>  $filters
     */
    public function deadlines(User $user, array $filters = []): Builder
    {
        return DueDate::query()->whereIn('kind', self::KINDS)->whereIn('device_id', $this->devices($user, $filters)->select('devices.id'));
    }

    /**
     * Fristenliste: überfällige zuerst, dann nach Fälligkeit; mit Gerät und offener Aufgabe zur Navigation.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function deadlineList(User $user, array $filters, ?string $status, int $limit): Collection
    {
        $q = $this->deadlines($user, $filters)->whereIn('status', $status ? [$status] : ['soon', 'overdue'])->orderByRaw("case status when 'overdue' then 0 else 1 end")->orderBy('due_on')->orderBy('id')->limit($limit);
        $rows = $q->get();
        $devices = Device::query()->whereIn('id', $rows->pluck('device_id'))->pluck('name', 'id');
        $tasks = MaintenanceTask::query()->where('status', 'open')->whereIn('maintenance_plan_id', $rows->pluck('subject_id'))->pluck('id', 'maintenance_plan_id');

        return $rows->map(fn (DueDate $r) => [
            'id' => $r->id, 'device_id' => $r->device_id, 'device_name' => $devices[$r->device_id] ?? null, 'kind' => $r->kind, 'status' => $r->status, 'due_on' => $r->due_on?->toDateString(),
            'days_remaining' => $r->days_remaining, 'task_id' => $tasks[$r->subject_id] ?? null,
        ]);
    }

    /**
     * Offene Aufgaben mit Termin; für Techniker auf die eigenen beschränkbar.
     *
     * @param  array<string, mixed>  $filters
     */
    public function appointments(User $user, array $filters, bool $mine): Builder
    {
        $q = MaintenanceTask::query()->where('status', 'open')->whereNotNull('planned_for')->whereIn('device_id', $this->devices($user, $filters)->select('devices.id'));
        if ($mine) {
            $q->where('assignee_id', $user->id);
        }

        return $q;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function appointmentList(User $user, array $filters, bool $mine, int $limit): Collection
    {
        $rows = $this->appointments($user, $filters, $mine)->whereBetween('planned_for', [today()->toDateString(), today()->addDays(self::APPOINTMENT_DAYS)->toDateString()])->orderBy('planned_for')->orderBy('id')->limit($limit)->get();
        $devices = Device::query()->whereIn('id', $rows->pluck('device_id'))->pluck('name', 'id');

        return $rows->map(fn (MaintenanceTask $t) => ['id' => $t->id, 'kind' => $t->kind, 'title' => $t->title, 'planned_for' => $t->planned_for->toDateString(), 'due_on' => $t->due_on?->toDateString(), 'device_id' => $t->device_id, 'device_name' => $devices[$t->device_id] ?? null]);
    }

    /**
     * Geräte mit bestimmtem Status (gesperrt, Störung, unklar) für die Übersicht.
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function deviceList(User $user, array $filters, string $status, int $limit): Collection
    {
        return $this->devices($user, array_merge($filters, ['status' => $status]))->whereNull('decommissioned_on')->with('site:id,name')->orderBy('name')->orderBy('id')->limit($limit)
            ->get(['id', 'name', 'site_id', 'operating_status', 'serial_number'])
            ->map(fn (Device $d) => ['id' => $d->id, 'name' => $d->name, 'serial_number' => $d->serial_number, 'site_name' => $d->site?->name, 'status' => $d->operating_status->value]);
    }
}

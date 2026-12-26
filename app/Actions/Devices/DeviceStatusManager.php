<?php

namespace App\Actions\Devices;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\OperatingStatus;
use App\Models\Device;
use App\Models\DeviceStatusEvent;
use App\Models\MaintenanceTask;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Betriebsstatus als Ereignisse (Konzept 7.4). Einzige Stelle, die den Betriebsstatus schreibt.
 *
 * - Sperren darf, wer Geräte verwalten darf; **aufheben** nur eine berechtigte Rolle (devices.release) und nur mit Begründung.
 * - Solange ein Gerät gesperrt ist, ändert nichts den Status außer der Freigabe: weder ein erledigter Termin noch eine Wartung
 *   und kein Fristenereignis (Fristenstatus und Betriebsstatus sind getrennt; ein geplanter Termin hebt nie eine Sperre auf).
 * - Außer Betrieb wird nur über DeviceManager::decommission gesetzt.
 */
class DeviceStatusManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Status Aktiv, Störung oder Unklar setzen; bei gesperrtem Gerät nicht möglich. */
    public function set(User $user, Device $device, OperatingStatus $to, string $reason): Device
    {
        if (! in_array($to, [OperatingStatus::Active, OperatingStatus::Fault, OperatingStatus::Unclear], true)) {
            $this->fail('status', 'devices.status_not_settable');
        }
        $this->assertChangeable($device);
        if ($device->operating_status === OperatingStatus::Blocked) {
            $this->fail('status', 'devices.blocked_use_release');
        }

        return $this->apply($user, $device, $to, $reason);
    }

    /** @param  array{type: string, id: string}|null  $source  z. B. die Prüfung, die zur Sperre führte */
    public function block(User $user, Device $device, string $reason, ?array $source = null): Device
    {
        $this->assertChangeable($device);
        if ($device->operating_status === OperatingStatus::Blocked) {
            $this->fail('status', 'devices.already_blocked');
        }

        return $this->apply($user, $device, OperatingStatus::Blocked, $reason, $source);
    }

    /**
     * Sperre aufheben. Wurde das Gerät wegen einer Prüfung gesperrt, braucht die Freigabe als Nachweis eine spätere, nicht durchgefallene Prüfung
     * desselben Geräts (`inspection_task_id`). Es gibt keine automatische Freigabe: auch eine bestandene Prüfung hebt die Sperre nie von selbst auf.
     */
    public function release(User $user, Device $device, string $reason, ?string $inspectionTaskId = null): Device
    {
        $this->assertChangeable($device);
        if ($device->operating_status !== OperatingStatus::Blocked) {
            $this->fail('status', 'devices.not_blocked');
        }
        $block = DeviceStatusEvent::query()->where('device_id', $device->id)->where('status', OperatingStatus::Blocked->value)->orderByDesc('occurred_at')->orderByDesc('created_at')->first();
        $source = null;
        if ($block?->source_type === 'inspection_task') {
            $source = $this->evidence($device, $block, $inspectionTaskId);
        } elseif ($inspectionTaskId !== null) {
            $source = $this->evidence($device, $block, $inspectionTaskId);
        }

        return $this->apply($user, $device, OperatingStatus::Active, $reason, $source);
    }

    /**
     * Nachweis der Freigabe: abgeschlossene Prüfung dieses Geräts, die nicht vor der Sperre stattfand und nicht durchgefallen ist.
     *
     * @return array{type: string, id: string}
     */
    private function evidence(Device $device, ?DeviceStatusEvent $block, ?string $taskId): array
    {
        $task = $taskId === null ? null : MaintenanceTask::query()->where('device_id', $device->id)->where('kind', 'inspection')->where('status', 'done')->whereKey($taskId)->first();
        $since = $block?->occurred_at?->toDateString();
        if (! $task || ! in_array($task->result, ['passed', 'passed_with_findings'], true) || ($since !== null && $task->completed_on->toDateString() < $since)) {
            $this->fail('inspection_task_id', $taskId === null ? 'devices.release_needs_inspection' : 'devices.release_inspection_invalid');
        }

        return ['type' => 'inspection_task', 'id' => $task->id];
    }

    /** Für die Außerbetriebnahme: schreibt Ereignis und Audit, ohne die Sperre zu prüfen (Außerbetriebnahme geht auch bei gesperrtem Gerät). */
    public function applyDecommission(User $user, Device $device, string $reason): void
    {
        $this->record($user, $device, OperatingStatus::OutOfService, $reason);
    }

    /** @param  array{type: string, id: string}|null  $source */
    private function apply(User $user, Device $device, OperatingStatus $to, string $reason, ?array $source = null): Device
    {
        if ($device->operating_status === $to) {
            $this->fail('status', 'devices.status_unchanged');
        }
        DB::transaction(fn () => $this->record($user, $device, $to, $reason, $source));

        return $device->refresh();
    }

    /** @param  array{type: string, id: string}|null  $source */
    private function record(User $user, Device $device, OperatingStatus $to, string $reason, ?array $source = null): void
    {
        $previous = $device->operating_status;
        $device->update(['operating_status' => $to]);
        DeviceStatusEvent::query()->create([
            'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'status' => $to,
            'previous_status' => $previous, 'reason' => $reason, 'source_type' => $source['type'] ?? null, 'source_id' => $source['id'] ?? null, 'user_id' => $user->id, 'user_name' => $user->name, 'occurred_at' => now(),
        ]);
        $this->audit->record(AuditEventType::StatusChanged, $device, ['from' => $previous->value, 'to' => $to->value, 'reason' => $reason] + ($source ? ['source' => $source['type'].':'.$source['id']] : []));
    }

    private function assertChangeable(Device $device): void
    {
        if ($device->isDecommissioned()) {
            $this->fail('device', 'devices.decommissioned');
        }
    }

    private function fail(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __($key)]);
    }
}

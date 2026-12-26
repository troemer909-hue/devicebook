<?php

namespace App\Service;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Events\ServiceRequestChanged;
use App\Models\Device;
use App\Models\MaintenanceTask;
use App\Models\ServiceCounter;
use App\Models\ServiceMessage;
use App\Models\ServiceRequest;
use App\Models\ServiceStatusChange;
use App\Models\TenantSetting;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Serviceanfragen: Anlegen, Statusautomat (ServiceWorkflow), Zuweisung, Antworten, Wiedereröffnung und Dokumentation der Arbeiten (Konzept 12).
 * Die Rechte an der Aktion prüft die Policy; hier gelten die fachlichen Regeln, vor allem wer welchen Übergang auslösen darf.
 */
class ServiceRequestManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Akteursklassen des Benutzers für den Statusautomaten. */
    public function actors(User $user): array
    {
        $actors = [];
        if ($user->hasPermission('service.manage')) {
            $actors[] = 'leader';
        }
        if ($user->hasPermission('service.work')) {
            $actors[] = 'tech';
        }
        if (! $user->hasPermission('content.view_internal')) {
            $actors[] = 'customer';
        }

        return $actors;
    }

    /** @return list<string> Zielstatus, die dieser Benutzer von hier aus wählen darf */
    public function allowedTargets(User $user, ServiceRequest $request): array
    {
        $targets = ServiceWorkflow::targets($request->status, $this->actors($user));
        // Vier-Augen-Prinzip: wer die Abschlussprüfung angestoßen hat, darf nicht selbst abschließen
        if ($request->status === 'review' && $this->fourEyes() && $request->review_requested_by === $user->id) {
            $targets = array_values(array_diff($targets, ['completed']));
        }

        return $targets;
    }

    public function fourEyes(): bool
    {
        $v = TenantSetting::query()->where('key', 'service.four_eyes')->value('value');

        return (bool) ($v ?? (config('tenant.defaults')['service.four_eyes'] ?? true));
    }

    /**
     * @param  array<string, mixed>  $data  device_id, title, description?, priority?
     */
    public function create(User $user, array $data): ServiceRequest
    {
        $device = Device::query()->visibleTo($user)->find($data['device_id'] ?? null);
        if (! $device) {
            throw ValidationException::withMessages(['device_id' => __('service.device_unknown')]);
        }
        if ($device->isDecommissioned()) {
            throw ValidationException::withMessages(['device_id' => __('devices.decommissioned')]);
        }

        return $this->insert($user, $device, [
            'title' => $data['title'], 'description' => $data['description'] ?? null, 'priority' => $data['priority'] ?? 'normal',
            'content_language' => $user->locale ?? 'de',
        ]);
    }

    /** Fortlaufende Nummer je Mandant aus dem eigenen Zähler (gesperrt, solange die Transaktion läuft). */
    private function insert(User $user, Device $device, array $attrs): ServiceRequest
    {
        $created = DB::transaction(function () use ($user, $device, $attrs) {
            ServiceCounter::query()->firstOrCreate(['tenant_id' => $device->tenant_id], ['last_number' => 0]);
            $counter = ServiceCounter::query()->where('tenant_id', $device->tenant_id)->lockForUpdate()->firstOrFail();
            $number = $counter->last_number + 1;
            ServiceCounter::query()->where('tenant_id', $device->tenant_id)->update(['last_number' => $number]);
            $request = ServiceRequest::query()->create($attrs + [
                'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id,
                'number' => $number, 'status' => 'new', 'requested_by' => $user->id, 'requested_by_name' => $user->name,
            ]);
            $this->log($request, null, 'new', null, $user);
            $this->audit->record(AuditEventType::ServiceCreated, $request, ['number' => $request->number, 'priority' => $request->priority, 'reopened_from' => $request->reopened_from_id], $user);

            return $request->refresh();
        });
        ServiceRequestChanged::dispatch($created->tenant_id, $created->id, 'created', $user->id, $created->id, 'new');

        return $created;
    }

    public function transition(User $user, ServiceRequest $request, string $to, ?string $reason): ServiceRequest
    {
        $from = $request->status;
        if (! in_array($to, ServiceWorkflow::targets($from, $this->actors($user)), true)) {
            throw ValidationException::withMessages(['status' => __('service.transition_not_allowed', ['from' => $from, 'to' => $to])]);
        }
        if ($from === 'review' && $to === 'completed' && $this->fourEyes() && $request->review_requested_by === $user->id) {
            throw ValidationException::withMessages(['status' => __('service.four_eyes')]);
        }
        $reason = $reason !== null ? trim($reason) : null;
        if (ServiceWorkflow::needsReason($from, $to) && ($reason === null || $reason === '')) {
            throw ValidationException::withMessages(['reason' => __('service.reason_required')]);
        }

        $updated = DB::transaction(function () use ($user, $request, $from, $to, $reason) {
            $request->forceFill([
                'status' => $to,
                'review_requested_by' => $to === 'review' ? $user->id : ($from === 'review' ? null : $request->review_requested_by),
                'closed_at' => in_array($to, ['completed', 'cancelled'], true) ? now() : null,
            ])->save();
            $this->log($request, $from, $to, $reason, $user);
            $this->audit->record(AuditEventType::ServiceStatusChanged, $request, ['from' => $from, 'to' => $to], $user);

            return $request->refresh();
        });
        ServiceRequestChanged::dispatch($updated->tenant_id, $updated->id, 'status', $user->id, $updated->id.':'.$from.'>'.$to.':'.now()->format('Uu'), $to);

        return $updated;
    }

    public function assign(User $user, ServiceRequest $request, ?string $assigneeId): ServiceRequest
    {
        if ($request->status === 'completed' || $request->status === 'cancelled') {
            throw ValidationException::withMessages(['status' => __('service.closed')]);
        }
        if ($assigneeId !== null) {
            $assignee = User::query()->whereKey($assigneeId)->where('tenant_id', $request->tenant_id)->first();
            if (! $assignee || ! $assignee->hasPermission('service.work')) {
                throw ValidationException::withMessages(['assignee_id' => __('service.assignee_unknown')]);
            }
        }
        $request->forceFill(['assignee_id' => $assigneeId])->save();
        $this->audit->record(AuditEventType::ServiceAssigned, $request, ['assignee_id' => $assigneeId], $user);
        if ($assigneeId !== null) {
            ServiceRequestChanged::dispatch($request->tenant_id, $request->id, 'assigned', $user->id, $assigneeId.':'.now()->format('Uu'));
        }

        return $request->refresh();
    }

    /**
     * Antwort im Vorgang. Kunden schreiben nur sichtbar für den Kunden; ihre Antwort auf eine Rückfrage führt den Vorgang zurück in Bearbeitung.
     */
    public function reply(User $user, ServiceRequest $request, string $body, string $visibility): ServiceMessage
    {
        if (in_array($request->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => __('service.closed')]);
        }
        $customer = ! $user->hasPermission('content.view_internal');
        if ($customer) {
            $visibility = 'customer';
        }

        $message = DB::transaction(function () use ($user, $request, $body, $visibility, $customer) {
            $message = ServiceMessage::query()->create([
                'tenant_id' => $request->tenant_id, 'organization_id' => $request->organization_id, 'service_request_id' => $request->id, 'visibility' => $visibility,
                'body' => $body, 'author_id' => $user->id, 'author_name' => $user->name, 'content_language' => $user->locale ?? 'de',
            ]);
            if ($customer && $request->status === 'query') {
                $request->forceFill(['status' => 'in_progress'])->save();
                $this->log($request, 'query', 'in_progress', null, $user);
                $this->audit->record(AuditEventType::ServiceStatusChanged, $request, ['from' => 'query', 'to' => 'in_progress'], $user);
            }

            return $message;
        });
        ServiceRequestChanged::dispatch($request->tenant_id, $request->id, 'reply', $user->id, $message->id, null, $message->visibility);

        return $message;
    }

    /** Wiedereröffnung ist ein neuer Vorgang mit Verweis auf den abgeschlossenen oder stornierten (Konzept 12.2). */
    public function reopen(User $user, ServiceRequest $request, string $reason): ServiceRequest
    {
        if (! in_array($request->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => __('service.reopen_only_final')]);
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('service.reason_required')]);
        }
        $device = Device::query()->find($request->device_id);
        if (! $device || $device->isDecommissioned()) {
            throw ValidationException::withMessages(['device_id' => __('devices.decommissioned')]);
        }
        $new = $this->insert($user, $device, [
            'title' => $request->title, 'description' => $request->description, 'priority' => $request->priority, 'content_language' => $request->content_language,
            'reopened_from_id' => $request->id, 'reopen_reason' => $reason,
        ]);
        $this->audit->record(AuditEventType::ServiceReopened, $request, ['new_request' => $new->id, 'reason' => $reason], $user);

        return $new;
    }

    /**
     * @param  array<string, mixed>  $data  performed_on, work_done, duration_minutes?
     */
    public function documentWork(User $user, ServiceRequest $request, array $data): WorkOrder
    {
        if (! in_array($request->status, ['in_work', 'awaiting_parts'], true)) {
            throw ValidationException::withMessages(['status' => __('service.work_not_now')]);
        }
        $order = WorkOrder::query()->create([
            'tenant_id' => $request->tenant_id, 'organization_id' => $request->organization_id, 'service_request_id' => $request->id, 'device_id' => $request->device_id,
            'technician_id' => $user->id, 'performed_on' => $data['performed_on'], 'work_done' => $data['work_done'], 'duration_minutes' => $data['duration_minutes'] ?? null,
            'content_language' => $user->locale ?? 'de',
        ]);
        $this->audit->record(AuditEventType::ServiceWorkDocumented, $request, ['work_order' => $order->id], $user);

        return $order;
    }

    /** Eine abgeschlossene Wartung oder Prüfung desselben Geräts mit dem Vorgang verknüpfen; sie erscheint dann im Abschlussbericht. */
    public function linkTask(User $user, ServiceRequest $request, string $taskId): MaintenanceTask
    {
        if (in_array($request->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => __('service.closed')]);
        }
        $task = MaintenanceTask::query()->where('device_id', $request->device_id)->where('status', 'done')->find($taskId);
        if (! $task) {
            throw ValidationException::withMessages(['task_id' => __('service.task_unknown')]);
        }
        $task->forceFill(['service_request_id' => $request->id])->save();
        $this->audit->record(AuditEventType::ServiceWorkDocumented, $request, ['linked_task' => $task->id], $user);

        return $task;
    }

    private function log(ServiceRequest $request, ?string $from, string $to, ?string $reason, User $user): void
    {
        ServiceStatusChange::query()->create([
            'tenant_id' => $request->tenant_id, 'organization_id' => $request->organization_id, 'service_request_id' => $request->id, 'from_status' => $from, 'to_status' => $to,
            'reason' => $reason, 'user_id' => $user->id, 'user_name' => $user->name, 'occurred_at' => now(),
        ]);
    }
}

<?php

namespace App\Maintenance;

use App\Actions\Devices\CounterManager;
use App\Actions\Devices\DeviceStatusManager;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Deadlines\DeadlineCalculator;
use App\Deadlines\DeadlineInput;
use App\Deadlines\DeadlineResult;
use App\Deadlines\DeadlineStatus;
use App\Deadlines\RuleSpec;
use App\DueDates\DueDateStore;
use App\Enums\ReleaseStatus;
use App\Instruments\InstrumentManager;
use App\Models\Checklist;
use App\Models\ChecklistVersion;
use App\Models\DeadlineRequirement;
use App\Models\DeadlineRuleVersion;
use App\Models\Device;
use App\Models\Finding;
use App\Models\InspectionType;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\ResultVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Wartungspläne und -aufgaben (Konzept 10). Aus der freigegebenen Fristregel eines Plans wird mit dem reinen DeadlineCalculator die Fälligkeit
 * berechnet; daraus entsteht höchstens eine offene Aufgabe je Plan (idempotent). Ein geplanter Termin ändert die Fälligkeit nicht; nur eine
 * dokumentierte Durchführung (complete) verschiebt die nächste Frist.
 */
class MaintenanceManager
{
    public const KINDS = ['maintenance', 'calibration', 'other'];

    public function __construct(private readonly DeadlineCalculator $calculator, private readonly CounterManager $counters, private readonly AuditLogger $audit, private readonly InstrumentManager $instruments, private readonly DeviceStatusManager $statuses, private readonly DueDateStore $dueDates) {}

    /** @param  array<string, mixed>  $data */
    public function createPlan(User $user, Device $device, array $data, string $kind = 'maintenance'): MaintenancePlan
    {
        $this->assertOpen($device);
        $req = $this->requirement($device, (string) $data['deadline_requirement_id'], $kind);
        if ($kind === 'inspection' && ! InspectionType::query()->whereKey($data['inspection_type_id'] ?? null)->exists()) {
            throw ValidationException::withMessages(['inspection_type_id' => __('maintenance.inspection_type_unknown')]);
        }
        if (MaintenancePlan::query()->where('device_id', $device->id)->where('deadline_requirement_id', $req->id)->exists()) {
            throw ValidationException::withMessages(['deadline_requirement_id' => __('maintenance.plan_exists')]);
        }
        $rule = $this->approvedRule($req);
        $own = $this->ownInterval($rule, $data);
        $this->assertChecklist($device, $data['checklist_id'] ?? null);
        $this->assertAssignee($device, $data['assignee_id'] ?? null);

        return DB::transaction(function () use ($user, $device, $req, $data, $own, $kind) {
            $plan = MaintenancePlan::query()->create([
                'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'deadline_requirement_id' => $req->id, 'active' => true, 'kind' => $kind, 'inspection_type_id' => $kind === 'inspection' ? $data['inspection_type_id'] : null,
                'checklist_id' => $data['checklist_id'] ?? null, 'assignee_id' => $data['assignee_id'] ?? null, 'notes' => $data['notes'] ?? null,
                'content_language' => $data['content_language'] ?? $user->locale->value, ...$own,
            ]);
            $this->generate($plan);

            return $plan->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function updatePlan(MaintenancePlan $plan, array $data): MaintenancePlan
    {
        $device = $plan->device;
        $rule = $this->approvedRule($plan->requirement);
        $changes = array_intersect_key($data, array_flip(['checklist_id', 'assignee_id', 'active', 'notes']));
        if (array_key_exists('checklist_id', $changes)) {
            $this->assertChecklist($device, $changes['checklist_id']);
        }
        if (array_key_exists('assignee_id', $changes)) {
            $this->assertAssignee($device, $changes['assignee_id']);
        }
        if (array_intersect(array_keys($data), ['interval_time_value', 'interval_time_unit', 'interval_counter', 'interval_reason']) !== []) {
            $changes += $this->ownInterval($rule, $data + $plan->only(['interval_time_value', 'interval_time_unit', 'interval_counter', 'interval_reason']));
        }

        return DB::transaction(function () use ($plan, $changes) {
            $plan->update($changes);
            $this->generate($plan);

            return $plan->refresh();
        });
    }

    /**
     * Fälligkeit und Aufgabe des Plans aktualisieren. Idempotent: Es gibt höchstens eine offene Aufgabe je Plan; wiederholte Läufe ändern nur
     * deren Fälligkeit, wenn sich Regel, Intervall oder Zählerstand geändert haben. Rückgabe: die offene Aufgabe oder null (nicht bewertbar/inaktiv).
     */
    public function generate(MaintenancePlan $plan): ?MaintenanceTask
    {
        $this->syncDueDate($plan);
        $open = MaintenanceTask::query()->where('maintenance_plan_id', $plan->id)->where('status', 'open')->first();
        $device = $plan->device;
        if (! $plan->active || $device->isDecommissioned()) {
            return $open;
        }
        $rule = $this->approvedRule($plan->requirement, false);
        if (! $rule) {
            return $open;
        }
        $result = $this->evaluate($plan, $rule);
        if ($result->status === DeadlineStatus::NotAssessable) {
            return $open;
        }
        $checklistVersion = $plan->checklist_id ? $this->usableVersion($plan->checklist_id) : null;
        $values = ['rule_version_id' => $rule->id, 'checklist_version_id' => $checklistVersion?->id, 'due_on' => $result->dueDate, 'due_counter' => $result->dueCounter, 'title' => $plan->requirement->name, 'kind' => $plan->kind, 'inspection_type_id' => $plan->inspection_type_id];
        if ($open) {
            $open->update($values + ['assignee_id' => $open->assignee_id ?? $plan->assignee_id]);

            return $open;
        }

        return MaintenanceTask::query()->create($values + [
            'tenant_id' => $plan->tenant_id, 'organization_id' => $plan->organization_id, 'device_id' => $plan->device_id, 'maintenance_plan_id' => $plan->id, 'status' => 'open',
            'open_key' => $plan->id, 'assignee_id' => $plan->assignee_id, 'content_language' => $plan->content_language->value,
        ]);
    }

    /** Gespeicherten Fristenstatus (due_dates) des Plans nachführen; bei inaktivem Plan oder außer Betrieb genommenem Gerät entfällt er. */
    public function syncDueDate(MaintenancePlan $plan): void
    {
        $device = $plan->device;
        if (! $plan->active || $device->isDecommissioned()) {
            $this->dueDates->forget('maintenance_plan', $plan->id);

            return;
        }
        $r = $this->evaluate($plan);
        $this->dueDates->record('maintenance_plan', $plan, $plan->kind, $device->id, $plan->organization_id, $device->site?->timezone ?: 'Europe/Berlin', [
            'status' => $r->status->value, 'due_on' => $r->dueDate, 'due_counter' => $r->dueCounter, 'days_remaining' => $r->daysRemaining, 'reason' => $r->reason,
        ]);
    }

    /** Alle aktiven Pläne (optional eines Geräts) durchgehen, z. B. im Job oder nach einem neuen Zählerstand. Rückgabe: Anzahl offener Aufgaben. */
    public function generateAll(?string $deviceId = null): int
    {
        $n = 0;
        MaintenancePlan::query()->where('active', true)->when($deviceId, fn ($q) => $q->where('device_id', $deviceId))->with(['device', 'requirement'])->each(function (MaintenancePlan $plan) use (&$n) {
            if ($this->generate($plan)) {
                $n++;
            }
        });

        return $n;
    }

    /** Fälligkeit des Plans nach der wirksamen Regel (mit individuellem Intervall). */
    public function evaluate(MaintenancePlan $plan, ?DeadlineRuleVersion $rule = null, ?string $plannedFor = null): DeadlineResult
    {
        $rule ??= $this->approvedRule($plan->requirement, false);
        if (! $rule) {
            return $this->calculator->calculate(null, $this->input($plan, null, $plannedFor));
        }
        $spec = $this->spec($plan, $rule);

        return $this->calculator->calculate($spec, $this->input($plan, $rule, $plannedFor));
    }

    /** Termin und Zuständigen festlegen. Die Fälligkeit bleibt unberührt. */
    public function schedule(MaintenanceTask $task, array $data): MaintenanceTask
    {
        $this->assertOpenTask($task);
        $changes = array_intersect_key($data, array_flip(['planned_for', 'planned_note', 'assignee_id']));
        if (array_key_exists('assignee_id', $changes)) {
            $this->assertAssignee($task->device, $changes['assignee_id']);
        }
        $task->update($changes);

        return $task->refresh();
    }

    /**
     * Durchführung dokumentieren: schließt die Aufgabe, hält Datum und Zählerstand im Plan fest und erzeugt die nächste Aufgabe.
     *
     * @param  array<string, mixed>  $data
     */
    public function complete(User $user, MaintenanceTask $task, array $data): MaintenanceTask
    {
        $this->assertOpenTask($task);
        $plan = $task->plan;
        $device = $task->device;
        $done = (string) $data['completed_on'];
        $rule = $task->rule_version_id ? DeadlineRuleVersion::query()->find($task->rule_version_id) : null;
        [$results, $deviations, $measurements] = $this->validateResults($task, (array) ($data['results'] ?? []));
        $inspection = $task->kind === 'inspection';
        $findings = $inspection ? $this->validateFindings($data) : [];

        return DB::transaction(function () use ($user, $task, $plan, $device, $done, $rule, $data, $results, $deviations, $measurements, $inspection, $findings) {
            $key = $rule?->counter_field_key;
            $counter = null;
            if ($key && isset($data['counter_value'])) {
                $counter = $this->counters->record($user, $device, ['counter_key' => $key, 'value' => $data['counter_value'], 'read_on' => $done, 'note' => $data['note'] ?? null])->value;
            } elseif ($key) {
                $counter = collect($this->counters->current($device))->firstWhere('counter_key', $key)?->value;
            }
            $task->update([
                'status' => 'done', 'open_key' => null, 'completed_on' => $done, 'completed_by' => $user->id, 'counter_at_completion' => $counter, 'results' => $results ?: null,
                'measurements' => $measurements ?: null, 'result' => $inspection ? $data['result'] : null, 'has_deviations' => $deviations, 'note' => $data['note'] ?? null,
            ]);
            if ($plan) {
                $plan->update(['last_done_on' => $done, 'last_done_counter' => $counter, 'last_due_on' => $task->due_on?->toDateString()]);
            }
            $this->instruments->recordUsage($device, $inspection ? 'inspection_task' : 'maintenance_task', $task->id, $done, (array) ($data['instrument_ids'] ?? []));
            if ($inspection) {
                $snapshot = $this->createFindings($user, $task, $findings, $done);
                ResultVersion::query()->create(['tenant_id' => $task->tenant_id, 'organization_id' => $task->organization_id, 'maintenance_task_id' => $task->id, 'version' => 1, 'result' => $data['result'],
                    'results' => $results ?: null, 'measurements' => $measurements ?: null, 'findings' => $snapshot ?: null, 'created_by' => $user->id]);
            }
            if ($inspection && ! empty($data['block_device'])) {
                $this->blockAfterInspection($user, $device, $task, (string) $data['result']);
            }
            $this->audit->record($inspection ? AuditEventType::InspectionCompleted : AuditEventType::MaintenanceCompleted, $task, ['plan' => $plan?->id, 'deviations' => $deviations, 'result' => $data['result'] ?? null], $user);
            if ($plan) {
                $this->generate($plan->refresh());
            }

            return $task->refresh();
        });
    }

    /** Gerät wegen einer Prüfung sperren (dokumentiert mit Herkunft); ein bereits gesperrtes Gerät bleibt gesperrt. */
    private function blockAfterInspection(User $user, Device $device, MaintenanceTask $task, string $result): void
    {
        $device->refresh();
        if ($device->operating_status->value === 'blocked') {
            return;
        }
        $this->statuses->block($user, $device, __('maintenance.block_reason', ['title' => $task->title, 'result' => __("maintenance.result_$result")]), ['type' => 'inspection_task', 'id' => $task->id]);
    }

    /**
     * Prüfergebnis korrigieren: Die Ergebnisfassungen werden nie überschrieben, eine Korrektur ist eine neue Fassung mit Begründung.
     * Zusätzliche Mängel können ergänzt werden; bereits erfasste bleiben bestehen.
     *
     * @param  array<string, mixed>  $data
     */
    public function amend(User $user, MaintenanceTask $task, array $data): ResultVersion
    {
        if ($task->kind !== 'inspection' || $task->status !== 'done') {
            throw ValidationException::withMessages(['status' => __('maintenance.amend_only_done_inspection')]);
        }
        if (trim((string) ($data['reason'] ?? '')) === '') {
            throw ValidationException::withMessages(['reason' => __('maintenance.amend_reason_required')]);
        }
        [$results, , $measurements] = $this->validateResults($task, (array) ($data['results'] ?? []));
        $findings = $this->validateFindings($data);

        return DB::transaction(function () use ($user, $task, $data, $results, $measurements, $findings) {
            $snapshot = $this->createFindings($user, $task, $findings, $task->completed_on->toDateString());
            $next = (int) ResultVersion::query()->where('maintenance_task_id', $task->id)->max('version') + 1;
            $version = ResultVersion::query()->create(['tenant_id' => $task->tenant_id, 'organization_id' => $task->organization_id, 'maintenance_task_id' => $task->id, 'version' => $next, 'result' => $data['result'],
                'results' => $results ?: null, 'measurements' => $measurements ?: null, 'findings' => $snapshot ?: null, 'reason' => $data['reason'], 'created_by' => $user->id]);
            $this->audit->record(AuditEventType::InspectionAmended, $task, ['version' => $next, 'result' => $data['result']], $user);

            return $version;
        });
    }

    /** Mangel als erledigt kennzeichnen; Beschreibung und Schwere bleiben unverändert. */
    public function resolveFinding(User $user, Finding $finding, array $data): Finding
    {
        if ($finding->status === 'resolved') {
            throw ValidationException::withMessages(['status' => __('maintenance.finding_resolved')]);
        }
        $finding->update(['status' => 'resolved', 'resolved_on' => $data['resolved_on'], 'resolution' => $data['resolution'] ?? null]);
        $this->audit->record(AuditEventType::FindingResolved, $finding, ['task' => $finding->maintenance_task_id], $user);

        return $finding->refresh();
    }

    /**
     * Ergebnis und Mängel einer Prüfung prüfen: „bestanden“ hat keine Mängel, die anderen Ergebnisse brauchen mindestens einen.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function validateFindings(array $data): array
    {
        $result = $data['result'] ?? null;
        if (! in_array($result, ['passed', 'passed_with_findings', 'failed'], true)) {
            throw ValidationException::withMessages(['result' => __('maintenance.result_invalid')]);
        }
        $findings = array_values((array) ($data['findings'] ?? []));
        if ($result === 'passed' && $findings !== []) {
            throw ValidationException::withMessages(['findings' => __('maintenance.passed_without_findings')]);
        }
        if ($result !== 'passed' && $findings === []) {
            throw ValidationException::withMessages(['findings' => __('maintenance.findings_required')]);
        }

        return $findings;
    }

    /**
     * @param  array<int, array<string, mixed>>  $findings
     * @return array<int, array<string, mixed>> Momentaufnahme für die Ergebnisfassung
     */
    private function createFindings(User $user, MaintenanceTask $task, array $findings, string $doneOn): array
    {
        $snapshot = [];
        foreach ($findings as $f) {
            $finding = Finding::query()->create(['tenant_id' => $task->tenant_id, 'organization_id' => $task->organization_id, 'device_id' => $task->device_id, 'maintenance_task_id' => $task->id,
                'severity' => $f['severity'], 'description' => $f['description'], 'status' => 'open', 'content_language' => $user->locale->value]);
            if (! empty($f['follow_up'])) {
                // Folgeaufgabe: eigenständige Wartungsaufgabe (ohne Plan), Fälligkeit wie angegeben
                $follow = MaintenanceTask::query()->create(['tenant_id' => $task->tenant_id, 'organization_id' => $task->organization_id, 'device_id' => $task->device_id, 'maintenance_plan_id' => null,
                    'title' => __('maintenance.follow_up_title', ['text' => mb_substr((string) $f['description'], 0, 120)]), 'status' => 'open', 'kind' => 'maintenance', 'due_on' => $f['follow_up_due_on'] ?? null,
                    'assignee_id' => $task->assignee_id, 'content_language' => $user->locale->value]);
                $finding->update(['follow_up_task_id' => $follow->id]);
            }
            $snapshot[] = ['id' => $finding->id, 'severity' => $f['severity'], 'description' => $f['description'], 'follow_up_task_id' => $finding->follow_up_task_id];
        }

        return $snapshot;
    }

    public function cancel(User $user, MaintenanceTask $task, ?string $note): MaintenanceTask
    {
        $this->assertOpenTask($task);
        $task->update(['status' => 'cancelled', 'open_key' => null, 'note' => $note]);

        return $task->refresh();
    }

    // ---- Berechnung -------------------------------------------------------------------------------------------------------------------------

    private function spec(MaintenancePlan $plan, DeadlineRuleVersion $rule): RuleSpec
    {
        $a = $rule->only(DeadlineRuleVersion::RULE_FIELDS);
        $a['interval_type'] = $rule->interval_type->value;
        if ($plan->interval_time_value !== null) {
            $a['time_value'] = $plan->interval_time_value;
            $a['time_unit'] = $plan->interval_time_unit;
        }
        if ($plan->interval_counter !== null) {
            $a['counter_interval'] = $plan->interval_counter;
        }

        return RuleSpec::fromArray($a);
    }

    private function input(MaintenancePlan $plan, ?DeadlineRuleVersion $rule, ?string $plannedFor): DeadlineInput
    {
        $device = $plan->device;
        $tz = $device->site?->timezone ?: 'Europe/Berlin';
        $key = $rule?->counter_field_key;
        $current = $key ? collect($this->counters->current($device))->firstWhere('counter_key', $key)?->value : null;

        return new DeadlineInput(
            now: CarbonImmutable::now(new DateTimeZone($tz)), timezone: $tz, lastDoneDate: $plan->last_done_on?->toDateString(), lastDoneCounter: $plan->last_done_counter,
            gridAnchorDate: $plan->last_due_on?->toDateString(), commissioningDate: $device->commissioned_on?->toDateString(), commissioningCounter: $key && $device->commissioned_on ? 0.0 : null,
            currentCounter: $current, plannedDate: $plannedFor ?? MaintenanceTask::query()->where('maintenance_plan_id', $plan->id)->where('status', 'open')->value('planned_for')?->toDateString(),
        );
    }

    // ---- Prüfungen --------------------------------------------------------------------------------------------------------------------------

    private function requirement(Device $device, string $id, string $kind = 'maintenance'): DeadlineRequirement
    {
        $req = DeadlineRequirement::query()->whereKey($id)->first();
        $fail = fn (string $m) => throw ValidationException::withMessages(['deadline_requirement_id' => __($m)]);
        if (! $req || $req->device_type_id !== $device->device_type_id || ($req->device_model_id && $req->device_model_id !== $device->device_model_id)) {
            $fail('maintenance.requirement_unknown');
        }
        if (! in_array($req->kind, $kind === 'inspection' ? ['inspection'] : self::KINDS, true)) {
            $fail('maintenance.requirement_kind');
        }

        return $req;
    }

    private function approvedRule(DeadlineRequirement $req, bool $must = true): ?DeadlineRuleVersion
    {
        $rule = DeadlineRuleVersion::query()->where('deadline_requirement_id', $req->id)->where('status', ReleaseStatus::Approved->value)->orderByDesc('version')->first();
        if (! $rule && $must) {
            throw ValidationException::withMessages(['deadline_requirement_id' => __('maintenance.no_approved_rule')]);
        }

        return $rule;
    }

    /**
     * Individuelles Intervall prüfen: nur Angaben, die zur Intervallart der Regel passen; eine Begründung ist Pflicht.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function ownInterval(DeadlineRuleVersion $rule, array $data): array
    {
        $time = ($data['interval_time_value'] ?? null) !== null || ($data['interval_time_unit'] ?? null) !== null;
        $counter = ($data['interval_counter'] ?? null) !== null;
        if (! $time && ! $counter) {
            return ['interval_time_value' => null, 'interval_time_unit' => null, 'interval_counter' => null, 'interval_reason' => null];
        }
        $e = [];
        if ($time && (! $rule->interval_type->usesTime() || empty($data['interval_time_value']) || empty($data['interval_time_unit']))) {
            $e['interval_time_value'] = __('maintenance.interval_time_invalid');
        }
        if ($counter && (! $rule->interval_type->usesCounter() || (float) $data['interval_counter'] <= 0)) {
            $e['interval_counter'] = __('maintenance.interval_counter_invalid');
        }
        if (trim((string) ($data['interval_reason'] ?? '')) === '') {
            $e['interval_reason'] = __('maintenance.interval_reason_required');
        }
        if ($e !== []) {
            throw ValidationException::withMessages(array_map(fn ($m) => [$m], $e));
        }

        return [
            'interval_time_value' => $time ? (int) $data['interval_time_value'] : null, 'interval_time_unit' => $time ? $data['interval_time_unit'] : null,
            'interval_counter' => $counter ? (float) $data['interval_counter'] : null, 'interval_reason' => $data['interval_reason'],
        ];
    }

    private function assertChecklist(Device $device, ?string $id): void
    {
        if ($id === null) {
            return;
        }
        $list = Checklist::query()->whereKey($id)->first();
        if (! $list || $list->device_type_id !== $device->device_type_id || ($list->device_model_id && $list->device_model_id !== $device->device_model_id) || ! $this->usableVersion($list->id)) {
            throw ValidationException::withMessages(['checklist_id' => __('maintenance.checklist_unusable')]);
        }
    }

    private function usableVersion(string $checklistId): ?ChecklistVersion
    {
        return ChecklistVersion::query()->where('checklist_id', $checklistId)->where('status', ReleaseStatus::Approved->value)->orderByDesc('version')->first();
    }

    private function assertAssignee(Device $device, ?string $userId): void
    {
        if ($userId === null) {
            return;
        }
        $ok = User::query()->whereKey($userId)->where('tenant_id', $device->tenant_id)->exists();
        if (! $ok) {
            throw ValidationException::withMessages(['assignee_id' => __('maintenance.assignee_unknown')]);
        }
    }

    private function assertOpen(Device $device): void
    {
        if ($device->isDecommissioned()) {
            throw ValidationException::withMessages(['device' => __('devices.decommissioned')]);
        }
    }

    private function assertOpenTask(MaintenanceTask $task): void
    {
        if (! $task->isOpen()) {
            throw ValidationException::withMessages(['status' => __('maintenance.task_closed')]);
        }
    }

    /**
     * Ergebnisse gegen die festgeschriebene Checklistenversion der Aufgabe prüfen. Rückgabe: Ergebnisse und Kennzeichen „Abweichung“
     * (Messwert außerhalb des Sollbereichs; ein „Nein“ wertet das System nicht, da die Frage auch negativ gestellt sein kann).
     *
     * @param  array<string, mixed>  $results
     * @return array{0: array<string, mixed>, 1: bool, 2: array<int, array<string, mixed>>}
     */
    private function validateResults(MaintenanceTask $task, array $results): array
    {
        if (! $task->checklist_version_id) {
            if ($results !== []) {
                throw ValidationException::withMessages(['results' => __('maintenance.no_checklist')]);
            }

            return [[], false, []];
        }
        $items = ChecklistVersion::query()->findOrFail($task->checklist_version_id)->items;
        $errors = [];
        $out = [];
        $deviation = false;
        $measurements = [];
        foreach ($results as $key => $_) {
            if (! $items->contains('key', $key)) {
                $errors["results.$key"] = [__('maintenance.result_unknown')];
            }
        }
        foreach ($items as $item) {
            $v = $results[$item->key] ?? null;
            if ($v === null || $v === '') {
                if ($item->required) {
                    $errors["results.$item->key"] = [__('maintenance.result_required', ['label' => $item->label])];
                }

                continue;
            }
            switch ($item->type->value) {
                case 'yes_no':
                    if (! is_bool($v)) {
                        $errors["results.$item->key"] = [__('maintenance.result_boolean')];
                    }
                    break;
                case 'measurement':
                    if (! is_numeric($v)) {
                        $errors["results.$item->key"] = [__('maintenance.result_numeric')];

                        break;
                    }
                    $v = (float) $v;
                    $inRange = ($item->target_min === null && $item->target_max === null) ? null : ! (($item->target_min !== null && $v < $item->target_min) || ($item->target_max !== null && $v > $item->target_max));
                    $deviation = $deviation || $inRange === false;
                    // Soll-/Istwert mit Quelle (Momentaufnahme der festgeschriebenen Checklistenversion)
                    $measurements[] = ['key' => $item->key, 'label' => $item->label, 'unit' => $item->unit, 'actual' => $v, 'nominal' => $item->target_nominal, 'min' => $item->target_min, 'max' => $item->target_max,
                        'source_kind' => $item->source_kind, 'source_text' => $item->source_text, 'in_range' => $inRange];
                    break;
                default:
                    $v = (string) $v;
            }
            $out[$item->key] = $v;
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [$out, $deviation, $measurements];
    }
}

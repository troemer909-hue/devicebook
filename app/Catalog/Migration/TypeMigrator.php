<?php

namespace App\Catalog\Migration;

use App\Enums\ReleaseStatus;
use App\Jobs\RunTypeMigration;
use App\Models\ArchivedFieldValue;
use App\Models\DeviceTypeVersion;
use App\Models\TypeMigrationRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Migration von Geräten auf eine neue Typversion, einzeln oder gesammelt (Konzept 6.2). Ein Probelauf schreibt nichts und liefert den Bericht;
 * die Ausführung läuft als Job, ist wiederholbar (migrierte Geräte werden nicht erneut angefasst), archiviert entfernte Werte und
 * markiert Geräte mit fehlenden Pflichtwerten als unvollständig.
 */
class TypeMigrator
{
    public function __construct(private readonly MigrationPlanner $planner, private readonly DeviceValueStore $store) {}

    /** @param  string[]|null  $deviceIds */
    public function start(DeviceTypeVersion $target, string $mode, ?array $deviceIds, User $by): TypeMigrationRun
    {
        if ($target->status === ReleaseStatus::Withdrawn || ($mode === 'execute' && $target->status !== ReleaseStatus::Approved)) {
            throw ValidationException::withMessages(['id' => __('catalog.migration_target_not_approved')]);
        }
        $run = TypeMigrationRun::query()->create([
            'device_type_id' => $target->device_type_id, 'target_version_id' => $target->id, 'mode' => $mode, 'status' => 'queued',
            'device_ids' => $deviceIds ?: null, 'initiated_by_user_id' => $by->id, 'initiated_by_name' => $by->name,
        ]);
        RunTypeMigration::dispatch($run->id);

        return $run->refresh();
    }

    /** Wird vom Job aufgerufen; idempotent für abgeschlossene Läufe. */
    public function process(TypeMigrationRun $run): void
    {
        if ($run->status === 'done') {
            return;
        }
        $run->update(['status' => 'running', 'started_at' => now()]);
        $target = DeviceTypeVersion::query()->findOrFail($run->target_version_id);
        $execute = $run->mode === 'execute';
        $versions = [$target->id => $target];
        $rows = [];
        $count = ['total' => 0, 'migrated' => 0, 'incomplete' => 0, 'failed' => 0];
        foreach ($this->store->devicesToMigrate($run->device_type_id, $target->id, $run->device_ids) as $device) {
            $count['total']++;
            try {
                $from = $versions[$device->typeVersionId] ??= DeviceTypeVersion::query()->findOrFail($device->typeVersionId);
                $plan = $this->planner->plan($device, $from, $target);
                if ($execute) {
                    DB::transaction(fn () => $this->apply($run, $plan, $target));
                    $count['migrated']++;
                }
                $count['incomplete'] += $plan->incomplete() ? 1 : 0;
                $rows[] = $this->row($plan, 'ok');
            } catch (Throwable $e) {
                $count['failed']++;
                $rows[] = ['device_id' => $device->id, 'from_version_id' => $device->typeVersionId, 'result' => 'failed', 'incomplete' => false, 'missing_required' => [], 'archived' => []];
                report($e);
            }
        }
        $run->update([...$count, 'report' => $rows, 'status' => 'done', 'finished_at' => now()]);
    }

    public function fail(TypeMigrationRun $run, string $error): void
    {
        $run->update(['status' => 'failed', 'error' => mb_substr($error, 0, 255), 'finished_at' => now()]);
    }

    private function apply(TypeMigrationRun $run, DevicePlan $plan, DeviceTypeVersion $target): void
    {
        foreach ($plan->archived as $a) {
            ArchivedFieldValue::query()->create([
                'device_id' => $plan->deviceId, 'run_id' => $run->id, 'from_version_id' => $plan->fromVersionId, 'to_version_id' => $target->id,
                'field_key' => $a['key'], 'label' => $a['label'], 'field_type' => $a['type'], 'reason' => $a['reason'], 'value' => $a['value'],
            ]);
        }
        $this->store->saveMigrated($plan->deviceId, $target->id, $plan->values, $plan->incomplete());
    }

    /** Berichtszeile ohne die archivierten Werte selbst (diese stehen im Archiv). */
    private function row(DevicePlan $plan, string $result): array
    {
        return [
            'device_id' => $plan->deviceId, 'from_version_id' => $plan->fromVersionId, 'result' => $result, 'incomplete' => $plan->incomplete(),
            'missing_required' => $plan->missingRequired,
            'archived' => array_map(fn ($a) => ['key' => $a['key'], 'label' => $a['label'], 'reason' => $a['reason'], 'errors' => $a['errors']], $plan->archived),
        ];
    }
}

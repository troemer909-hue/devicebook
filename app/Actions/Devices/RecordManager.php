<?php

namespace App\Actions\Devices;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Models\Device;
use App\Models\Installation;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Installation und Einweisung (DB-063, Konzept 7.2). Nachweisdokumente liegen im Dokumentenzentrum (versioniert, gescannt) und sind über
 * document_links mit dem Eintrag verknüpft. Personenbezogenes (Einweiser, Teilnehmer) fällt unter das Löschkonzept: Anonymisierung nach Frist
 * oder auf Anforderung; Datum, Thema und Nachweise bleiben.
 */
class RecordManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data */
    public function installation(User $user, Device $device, array $data): Installation
    {
        $this->assertOpen($device);

        return Installation::query()->create([
            'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'installed_on' => $data['installed_on'],
            'performed_by' => $data['performed_by'] ?? null, 'notes' => $data['notes'] ?? null, 'content_language' => $data['content_language'] ?? $user->locale->value, 'created_by' => $user->id,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    public function updateInstallation(Installation $installation, array $data): Installation
    {
        $installation->update(array_intersect_key($data, array_flip(['installed_on', 'performed_by', 'notes'])));

        return $installation->refresh();
    }

    /** @param  array<string, mixed>  $data */
    public function training(User $user, Device $device, array $data): Training
    {
        $this->assertOpen($device);

        return DB::transaction(function () use ($user, $device, $data) {
            $training = Training::query()->create([
                'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'trained_on' => $data['trained_on'], 'topic' => $data['topic'],
                'trainer_name' => $data['trainer_name'] ?? null, 'notes' => $data['notes'] ?? null, 'content_language' => $data['content_language'] ?? $user->locale->value, 'created_by' => $user->id,
            ]);
            $this->setParticipants($training, $data['participants'] ?? []);
            $this->audit->record(AuditEventType::TrainingParticipantsChanged, $training, ['participants' => count($data['participants'] ?? [])], $user);

            return $training->load('participants');
        });
    }

    /** @param  array<string, mixed>  $data */
    public function updateTraining(User $user, Training $training, array $data): Training
    {
        if ($training->isAnonymized()) {
            throw ValidationException::withMessages(['training' => __('records.training_anonymized')]);
        }

        return DB::transaction(function () use ($user, $training, $data) {
            $training->update(array_intersect_key($data, array_flip(['trained_on', 'topic', 'trainer_name', 'notes'])));
            if (array_key_exists('participants', $data)) {
                $this->setParticipants($training, $data['participants']);
                $this->audit->record(AuditEventType::TrainingParticipantsChanged, $training, ['participants' => count($data['participants'])], $user);
            }

            return $training->refresh()->load('participants');
        });
    }

    /** Personenbezogenes sofort unkenntlich machen (Anforderung nach Löschkonzept). Der Eintrag selbst bleibt. */
    public function anonymize(?User $user, Training $training): Training
    {
        if ($training->isAnonymized()) {
            return $training;
        }
        DB::transaction(function () use ($training) {
            TrainingParticipant::query()->where('training_id', $training->id)->update(['name' => config('records.anonymized_label'), 'role' => null]);
            $training->forceFill(['trainer_name' => $training->trainer_name === null ? null : config('records.anonymized_label'), 'anonymized_at' => now()])->save();
        });
        $this->audit->record(AuditEventType::TrainingAnonymized, $training, ['reason' => $user === null ? 'retention' : 'request'], $user);

        return $training->refresh()->load('participants');
    }

    /** Frist abgelaufen: Einweisungen älter als die Aufbewahrungsfrist anonymisieren. */
    public function anonymizeExpired(): int
    {
        $limit = now()->subYears((int) config('records.training_retention_years'))->toDateString();
        $n = 0;
        foreach (Training::query()->whereNull('anonymized_at')->where('trained_on', '<', $limit)->get() as $training) {
            $this->anonymize(null, $training);
            $n++;
        }

        return $n;
    }

    /** @param  array<int, array{name: string, role?: ?string}>  $participants */
    private function setParticipants(Training $training, array $participants): void
    {
        TrainingParticipant::query()->where('training_id', $training->id)->delete();
        foreach ($participants as $p) {
            TrainingParticipant::query()->create(['tenant_id' => $training->tenant_id, 'organization_id' => $training->organization_id, 'training_id' => $training->id, 'name' => $p['name'], 'role' => $p['role'] ?? null]);
        }
    }

    private function assertOpen(Device $device): void
    {
        if ($device->isDecommissioned()) {
            throw ValidationException::withMessages(['device' => __('devices.decommissioned')]);
        }
    }
}

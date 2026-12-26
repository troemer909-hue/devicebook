<?php

namespace App\DueDates;

use App\Events\DeadlineStatusChanged;
use App\Models\DueDate;
use App\Models\DueDateChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Schreibt den Fristenstatus (Tabelle due_dates) und erzeugt bei jedem Statuswechsel genau ein Ereignis.
 * Idempotent: Wer denselben Status erneut meldet, ändert nur den Bewertungszeitpunkt, es entsteht kein Wechsel.
 */
class DueDateStore
{
    /**
     * @param  array{status: string, due_on?: ?string, due_counter?: ?float, days_remaining?: ?int, reason?: ?string}  $result
     */
    public function record(string $type, Model $subject, string $kind, ?string $deviceId, ?string $organizationId, string $timezone, array $result): DueDate
    {
        return DB::transaction(function () use ($type, $subject, $kind, $deviceId, $organizationId, $timezone, $result) {
            $now = now();
            $row = DueDate::query()->where('subject_type', $type)->where('subject_id', $subject->getKey())->first();
            $values = [
                'organization_id' => $organizationId, 'device_id' => $deviceId, 'kind' => $kind, 'due_on' => $result['due_on'] ?? null, 'due_counter' => $result['due_counter'] ?? null,
                'days_remaining' => $result['days_remaining'] ?? null, 'status' => $result['status'], 'reason' => $result['reason'] ?? null, 'timezone' => $timezone, 'evaluated_at' => $now,
            ];
            $from = $row?->status;
            if ($row === null) {
                $row = DueDate::query()->create($values + ['tenant_id' => $subject->tenant_id, 'subject_type' => $type, 'subject_id' => $subject->getKey(), 'status_since' => $now]);
            } else {
                $row->update($values + ($from !== $result['status'] ? ['status_since' => $now] : []));
            }
            if ($from !== $result['status']) {
                $this->changed($row, $from, $now);
            }

            return $row;
        });
    }

    /** Frist entfällt (Plan inaktiv, Gerät außer Betrieb, Messmittel ausgemustert): gespeicherten Stand entfernen; der Verlauf der Wechsel bleibt. */
    public function forget(string $type, string $subjectId): void
    {
        DueDate::query()->where('subject_type', $type)->where('subject_id', $subjectId)->delete();
    }

    /**
     * Zeilen eines Typs löschen, deren Gegenstand nicht mehr in der Liste der aktuell fristrelevanten steht.
     *
     * @param  array<int, string>  $keepIds
     */
    public function prune(string $type, array $keepIds): int
    {
        return DueDate::query()->where('subject_type', $type)->whereNotIn('subject_id', $keepIds)->delete();
    }

    private function changed(DueDate $row, ?string $from, $now): void
    {
        DueDateChange::query()->create([
            'tenant_id' => $row->tenant_id, 'organization_id' => $row->organization_id, 'device_id' => $row->device_id, 'subject_type' => $row->subject_type, 'subject_id' => $row->subject_id,
            'kind' => $row->kind, 'from_status' => $from, 'to_status' => $row->status, 'due_on' => $row->due_on?->toDateString(), 'occurred_at' => $now,
        ]);
        // Ein erstes „in Ordnung“ oder „nicht bewertbar“ ist kein Anlass für eine Benachrichtigung
        if ($from === null && in_array($row->status, ['ok', 'not_assessable'], true)) {
            return;
        }
        DeadlineStatusChanged::dispatch($row->tenant_id, $row->subject_type, $row->subject_id, $row->device_id, $row->kind, $from, $row->status, $row->due_on?->toDateString());
    }
}

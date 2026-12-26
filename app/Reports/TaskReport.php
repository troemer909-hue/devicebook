<?php

namespace App\Reports;

use App\Models\ChecklistVersion;
use App\Models\Device;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentVersion;
use App\Models\InstrumentUsage;
use App\Models\MaintenanceTask;
use App\Models\MeasuringInstrument;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Gemeinsame Grundlage von Wartungs- und Prüfprotokoll (DB-074/075): Kopfdaten, Ergebnisse je Checklistenpunkt mit Soll, Ist und Quelle,
 * Messmittel mit Kalibrierstand am Einsatztag, Fotos. Der Gegenstand ist eine **abgeschlossene** Aufgabe; das Protokoll hängt nur von
 * gespeicherten Daten ab (nicht von „jetzt“) und ändert sich daher nur, wenn sich die Daten ändern (z. B. eine korrigierte Ergebnisfassung).
 */
abstract class TaskReport implements ReportDefinition
{
    abstract protected function kind(): string;

    public function subject(string $subjectId): ?Model
    {
        return MaintenanceTask::query()->where('kind', $this->kind())->where('status', 'done')->find($subjectId);
    }

    public function device(Model $subject): Device
    {
        /** @var MaintenanceTask $subject */
        return Device::query()->with(['site', 'organization', 'type', 'manufacturer'])->findOrFail($subject->device_id);
    }

    /** @return list<array{0: string, 1: string}> */
    protected function facts(MaintenanceTask $task, Device $d, string $locale): array
    {
        $t = fn (string $key) => __($key, [], $locale);
        $by = $task->completed_by ? User::query()->find($task->completed_by)?->name : null;

        return array_values(array_filter([
            [$t('reports.device'), $d->name],
            [$t('reports.serial_number'), (string) $d->serial_number],
            [$t('reports.inventory_number'), (string) $d->inventory_number],
            [$t('reports.device_type'), (string) $d->type?->name],
            [$t('reports.manufacturer'), (string) $d->manufacturer?->name],
            [$t('reports.organization'), (string) $d->organization?->name],
            [$t('reports.site'), (string) $d->site?->name],
            [$t('reports.task.title'), $task->title],
            [$t('reports.due_on'), (string) $task->due_on?->toDateString()],
            [$t('reports.task.completed_on'), (string) $task->completed_on?->toDateString()],
            [$t('reports.task.responsible'), (string) $by],
            [$t('reports.task.counter'), $task->counter_at_completion !== null ? (string) (float) $task->counter_at_completion : ''],
        ], fn ($r) => $r[1] !== ''));
    }

    /**
     * Ergebnisse je Punkt der festgeschriebenen Checklistenversion: Punkt, Soll mit Einheit, Ist, Quelle, Bewertung.
     *
     * @param  array<string, mixed>  $results
     * @return array<string, mixed>|null
     */
    protected function resultsSection(MaintenanceTask $task, array $results, string $locale): ?array
    {
        if (! $task->checklist_version_id) {
            return null;
        }
        $t = fn (string $key) => __($key, [], $locale);
        $rows = [];
        foreach (ChecklistVersion::query()->find($task->checklist_version_id)?->items ?? [] as $i) {
            $v = $results[$i->key] ?? null;
            $u = $i->unit ? ' '.$i->unit : '';
            $target = $this->target($i, $u);
            $ist = match (true) {
                $v === null || $v === '' => '–',
                $i->type->value === 'yes_no' => $t($v ? 'reports.yes' : 'reports.no'),
                $i->type->value === 'photo' => $t('reports.task.photo_attached'),
                $i->type->value === 'measurement' => $this->num($v).$u,
                default => (string) $v,
            };
            $rate = '';
            if ($i->type->value === 'measurement' && is_numeric($v) && ($i->target_min !== null || $i->target_max !== null)) {
                $ok = ! (($i->target_min !== null && $v < $i->target_min) || ($i->target_max !== null && $v > $i->target_max));
                $rate = $t($ok ? 'reports.task.in_range' : 'reports.task.out_of_range');
            }
            $source = $i->source_text ? trim(($i->source_kind ? $t('reports.source_kind.'.$i->source_kind).': ' : '').$i->source_text) : '';
            $rows[] = [$i->label, $target, $ist, $source, $rate];
        }

        return ['heading' => $t('reports.task.results'), 'table' => ['columns' => [$t('reports.task.item'), $t('reports.task.target'), $t('reports.task.actual'), $t('reports.task.source'), $t('reports.task.rating')], 'rows' => $rows]];
    }

    private function target(object $i, string $u): string
    {
        $p = [];
        if ($i->target_nominal !== null) {
            $p[] = $this->num($i->target_nominal).$u;
        }
        if ($i->target_min !== null && $i->target_max !== null) {
            $p[] = '('.$this->num($i->target_min).' – '.$this->num($i->target_max).$u.')';
        } elseif ($i->target_min !== null) {
            $p[] = '(≥ '.$this->num($i->target_min).$u.')';
        } elseif ($i->target_max !== null) {
            $p[] = '(≤ '.$this->num($i->target_max).$u.')';
        }

        return implode(' ', $p);
    }

    private function num(mixed $v): string
    {
        return rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');
    }

    /** @return array<string, mixed>|null */
    protected function instrumentsSection(MaintenanceTask $task, string $locale): ?array
    {
        $usages = InstrumentUsage::query()->whereIn('usable_type', ['maintenance_task', 'inspection_task'])->where('usable_id', $task->id)->get();
        if ($usages->isEmpty()) {
            return null;
        }
        $t = fn (string $key) => __($key, [], $locale);
        $names = MeasuringInstrument::query()->whereIn('id', $usages->pluck('measuring_instrument_id'))->get()->keyBy('id');
        $rows = $usages->map(function (InstrumentUsage $u) use ($names, $t) {
            $i = $names[$u->measuring_instrument_id] ?? null;

            return [(string) $i?->name, (string) $i?->serial_number, $t($u->calibration_valid ? 'reports.task.calibration_valid' : 'reports.task.calibration_invalid')];
        })->sortBy(fn ($r) => $r[0].$r[1])->values()->all();

        return ['heading' => $t('reports.task.instruments'), 'table' => ['columns' => [$t('reports.task.instrument'), $t('reports.serial_number'), $t('reports.task.calibration')], 'rows' => $rows]];
    }

    /**
     * Fotos der Checkliste (Dokumente desselben Geräts, PNG oder JPEG) als eingebettete Bilder.
     *
     * @param  array<string, mixed>  $results
     * @return array<string, mixed>|null
     */
    protected function photosSection(MaintenanceTask $task, array $results, string $locale): ?array
    {
        if (! $task->checklist_version_id) {
            return null;
        }
        $images = [];
        foreach (ChecklistVersion::query()->find($task->checklist_version_id)?->items ?? [] as $i) {
            $id = $i->type->value === 'photo' ? ($results[$i->key] ?? null) : null;
            if (! is_string($id)) {
                continue;
            }
            $uri = $this->photo($id, $task->device_id);
            if ($uri !== null) {
                $images[] = ['caption' => $i->label, 'src' => $uri];
            }
        }

        return $images === [] ? null : ['heading' => __('reports.task.photos', [], $locale), 'images' => $images];
    }

    private function photo(string $documentId, string $deviceId): ?string
    {
        $doc = Document::query()->find($documentId);
        if (! $doc || ! DocumentLink::query()->where('document_id', $doc->id)->where('linkable_type', 'device')->where('linkable_id', $deviceId)->exists()) {
            return null;
        }
        $v = $doc->current_version_id ? DocumentVersion::query()->find($doc->current_version_id) : null;
        if (! $v || ! $v->isDeliverable() || ! in_array($v->mime, ['image/png', 'image/jpeg'], true) || ! Storage::disk('local')->exists($v->storage_path)) {
            return null;
        }

        return 'data:'.$v->mime.';base64,'.base64_encode(Storage::disk('local')->get($v->storage_path));
    }

    /** @return array<string, mixed>|null */
    protected function noteSection(MaintenanceTask $task, string $locale): ?array
    {
        return $task->note ? ['heading' => __('reports.task.note', [], $locale), 'text' => $task->note] : null;
    }
}

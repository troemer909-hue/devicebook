<?php

namespace App\Http\Resources;

use App\Models\ChecklistVersion;
use App\Models\InstrumentUsage;
use App\Models\MaintenanceTask;
use App\Models\MeasuringInstrument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenanceTask */
class MaintenanceTaskResource extends JsonResource
{
    private bool $withChecklist = false;

    /** Detailansicht: die Punkte der festgeschriebenen Checklistenversion zum Ausfüllen (auch ohne Katalogrecht). */
    public function withChecklist(): static
    {
        $this->withChecklist = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'block_recommended' => $this->kind === 'inspection' && $this->result === 'failed' && $this->device?->operating_status?->value === 'active', 'id' => $this->id, 'kind' => $this->kind, 'inspection_type_id' => $this->inspection_type_id, 'result' => $this->result, 'measurements' => $this->measurements, 'device_id' => $this->device_id, 'maintenance_plan_id' => $this->maintenance_plan_id, 'title' => $this->title, 'status' => $this->status,
            'due_on' => $this->due_on?->toDateString(), 'due_counter' => $this->due_counter, 'overdue' => $this->isOpen() && $this->due_on !== null && $this->due_on->isBefore(today()),
            'planned_for' => $this->planned_for?->toDateString(), 'planned_note' => $this->planned_note, 'assignee_id' => $this->assignee_id, 'checklist_version_id' => $this->checklist_version_id,
            'completed_on' => $this->completed_on?->toDateString(), 'counter_at_completion' => $this->counter_at_completion, 'has_deviations' => $this->has_deviations, 'results' => $this->results, 'note' => $this->note,
            ...($this->withChecklist ? ['checklist_items' => $this->checklistItems()] : []),
            ...$this->instruments($request),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function checklistItems(): array
    {
        if (! $this->checklist_version_id) {
            return [];
        }

        return ChecklistVersion::query()->find($this->checklist_version_id)?->items->map(fn ($i) => [
            'key' => $i->key, 'type' => $i->type->value, 'label' => $i->label, 'help_text' => $i->help_text, 'required' => (bool) $i->required, 'unit' => $i->unit,
            'target_nominal' => $i->target_nominal, 'target_min' => $i->target_min, 'target_max' => $i->target_max, 'source_kind' => $i->source_kind, 'source_text' => $i->source_text,
        ])->values()->all() ?? [];
    }

    /** Eingesetzte Messmittel: Warnungen sieht jeder mit Zugriff auf die Aufgabe, Namen nur wer Messmittel sehen darf. */
    private function instruments(Request $request): array
    {
        $usages = InstrumentUsage::query()->whereIn('usable_type', ['maintenance_task', 'inspection_task'])->where('usable_id', $this->id)->get();
        $out = ['instrument_warnings' => $usages->where('calibration_valid', false)->count()];
        if ($request->user()?->hasPermission('instruments.view')) {
            $names = MeasuringInstrument::query()->whereIn('id', $usages->pluck('measuring_instrument_id'))->pluck('name', 'id');
            $out['instruments'] = $usages->map(fn ($u) => ['id' => $u->measuring_instrument_id, 'name' => $names[$u->measuring_instrument_id] ?? null, 'calibration_valid' => $u->calibration_valid, 'reason' => $u->reason])->values();
        }

        return $out;
    }
}

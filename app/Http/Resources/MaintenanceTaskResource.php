<?php

namespace App\Http\Resources;

use App\Models\InstrumentUsage;
use App\Models\MaintenanceTask;
use App\Models\MeasuringInstrument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MaintenanceTask */
class MaintenanceTaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'block_recommended' => $this->kind === 'inspection' && $this->result === 'failed' && $this->device?->operating_status?->value === 'active', 'id' => $this->id, 'kind' => $this->kind, 'inspection_type_id' => $this->inspection_type_id, 'result' => $this->result, 'measurements' => $this->measurements, 'device_id' => $this->device_id, 'maintenance_plan_id' => $this->maintenance_plan_id, 'title' => $this->title, 'status' => $this->status,
            'due_on' => $this->due_on?->toDateString(), 'due_counter' => $this->due_counter, 'overdue' => $this->isOpen() && $this->due_on !== null && $this->due_on->isBefore(today()),
            'planned_for' => $this->planned_for?->toDateString(), 'planned_note' => $this->planned_note, 'assignee_id' => $this->assignee_id, 'checklist_version_id' => $this->checklist_version_id,
            'completed_on' => $this->completed_on?->toDateString(), 'counter_at_completion' => $this->counter_at_completion, 'has_deviations' => $this->has_deviations, 'results' => $this->results, 'note' => $this->note,
            ...$this->instruments($request),
        ];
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

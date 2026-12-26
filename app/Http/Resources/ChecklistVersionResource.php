<?php

namespace App\Http\Resources;

use App\Models\ChecklistVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ChecklistVersion */
class ChecklistVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'checklist_id' => $this->checklist_id, 'version' => $this->version, 'status' => $this->status->value, 'notes' => $this->notes, 'content_language' => $this->content_language->value,
            'usable' => $this->isUsable(), 'approved_by' => $this->approved_by_name, 'approved_at' => $this->approved_at?->toIso8601String(), 'withdrawn_at' => $this->withdrawn_at?->toIso8601String(),
            'items' => $this->items->map(fn ($i) => [
                'id' => $i->id, 'sort_order' => $i->sort_order, 'key' => $i->key, 'type' => $i->type->value, 'label' => $i->label, 'help_text' => $i->help_text, 'required' => $i->required, 'unit' => $i->unit,
                'target_nominal' => $i->target_nominal, 'target_min' => $i->target_min, 'target_max' => $i->target_max, 'source_kind' => $i->source_kind, 'source_text' => $i->source_text,
            ])->values(),
        ];
    }
}

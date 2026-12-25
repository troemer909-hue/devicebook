<?php

namespace App\Http\Resources;

use App\Models\DeviceHandover;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DeviceHandover */
class DeviceHandoverResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $service = $request->user()?->hasPermission('devices.handover') === true;

        return [
            'id' => $this->id, 'device_id' => $this->device_id, 'reason' => $this->reason, 'handover_date' => $this->handover_date->toDateString(), 'categories' => $this->categories,
            'open_items' => $this->open_items, 'device_ids' => $this->device_ids, 'note' => $this->note, 'performed_by_name' => $this->performed_by_name, 'created_at' => $this->created_at?->toIso8601String(),
            // Wer das Gerät übernommen hat, sehen nur Serviceorganisation (nicht der Vorbesitzer)
            'to_organization_id' => $this->when($service, $this->to_organization_id),
            'to_organization_name' => $this->when($service, fn () => $this->target?->name),
            'archive' => $this->when($this->additional['with_archive'] ?? false, fn () => $this->archive + ['documents' => $this->retainedDocuments()]),
        ];
    }

    /** Zurückbehaltene Dokumente mit der aktuellen, freigegebenen Fassung (nur sichtbare). */
    private function retainedDocuments(): array
    {
        $ids = array_column($this->archive['retained_documents'] ?? [], 'id');

        return Document::query()->whereIn('id', $ids)->get()->filter(fn ($d) => request()->user()?->can('view', $d))->map(fn ($d) => [
            'id' => $d->id, 'title' => $d->title, 'document_type' => $d->document_type, 'current_version_id' => $d->current_version_id,
        ])->values()->all();
    }
}

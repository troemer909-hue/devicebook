<?php

namespace App\Http\Resources;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\Installation;
use App\Models\Training;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Installation oder Einweisung samt verknüpften Nachweisdokumenten. Teilnehmernamen sehen nur Benutzer mit Bearbeitungsrecht (Datensparsamkeit). */
class RecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $r = $this->resource;
        $base = ['id' => $r->id, 'device_id' => $r->device_id, 'notes' => $r->notes, 'content_language' => $r->content_language->value, 'created_at' => $r->created_at?->toIso8601String(), 'documents' => $this->documents($request, $r)];
        if ($r instanceof Installation) {
            return $base + ['type' => 'installation', 'installed_on' => $r->installed_on->toDateString(), 'performed_by' => $r->performed_by];
        }
        /** @var Training $r */
        $people = $request->user()?->hasPermission('devices.manage') === true;
        $r->loadMissing('participants');

        return $base + [
            'type' => 'training', 'trained_on' => $r->trained_on->toDateString(), 'topic' => $r->topic, 'anonymized' => $r->isAnonymized(), 'participant_count' => $r->participants->count(),
            'trainer_name' => $this->when($people, $r->trainer_name),
            'participants' => $this->when($people, fn () => $r->participants->map(fn ($p) => ['name' => $p->name, 'role' => $p->role])->values()),
        ];
    }

    private function documents(Request $request, mixed $record): array
    {
        $type = $record instanceof Installation ? 'installation' : 'training';
        $ids = DocumentLink::query()->where('linkable_type', $type)->where('linkable_id', $record->id)->pluck('document_id');

        return Document::query()->whereIn('id', $ids)->orderBy('title')->get()->filter(fn (Document $d) => $request->user()?->can('view', $d))->map(fn (Document $d) => [
            'id' => $d->id, 'title' => $d->title, 'document_type' => $d->document_type, 'current_version_id' => $d->current_version_id, 'versions' => $d->versions()->count(),
        ])->values()->all();
    }
}

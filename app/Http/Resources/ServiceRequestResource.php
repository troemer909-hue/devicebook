<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use App\Models\Document;
use App\Models\MaintenanceTask;
use App\Models\ServiceAttachment;
use App\Models\ServiceRequest;
use App\Service\ServiceRequestManager;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ServiceRequest */
class ServiceRequestResource extends JsonResource
{
    private bool $detail = false;

    public function withDetail(): static
    {
        $this->detail = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $user = $request->user();
        $internal = $user->hasPermission('content.view_internal');

        return [
            'id' => $this->id, 'number' => $this->number, 'reference' => $this->reference(), 'title' => $this->title, 'description' => $this->description, 'priority' => $this->priority, 'status' => $this->status,
            'device_id' => $this->device_id, 'device_name' => $this->device?->name, 'organization_id' => $this->organization_id, 'assignee_id' => $this->assignee_id,
            'requested_by_name' => $this->requested_by_name, 'reopened_from_id' => $this->reopened_from_id, 'reopen_reason' => $this->reopen_reason,
            'created_at' => $this->created_at?->toIso8601String(), 'closed_at' => $this->closed_at?->toIso8601String(),
            // Für die Oberfläche: nur die Übergänge, die dieser Benutzer jetzt auslösen darf (Konzept 12.2)
            'allowed_transitions' => $user->hasPermission('service.reply') ? app(ServiceRequestManager::class)->allowedTargets($user, $this->resource) : [],
            ...($this->detail ? [
                'status_changes' => $this->statusChanges->map(fn ($c) => ['from' => $c->from_status, 'to' => $c->to_status, 'reason' => $c->reason, 'user_name' => $c->user_name, 'occurred_at' => $c->occurred_at?->toIso8601String()])->values(),
                // Interne Nachrichten und Arbeitsdokumentation sehen Kundenbenutzer nie
                'messages' => $this->messages->filter(fn ($m) => $internal || $m->visibility === 'customer')->map(fn ($m) => ['id' => $m->id, 'visibility' => $m->visibility, 'body' => $m->body, 'author_name' => $m->author_name, 'created_at' => $m->created_at?->toIso8601String()])->values(),
                'appointments' => AppointmentResource::collection(Appointment::query()->where('service_request_id', $this->id)->where('status', '!=', 'cancelled')->orderBy('starts_at')->get())->resolve($request),
                'linked_tasks' => MaintenanceTask::query()->where('service_request_id', $this->id)->orderBy('completed_on')->get(['id', 'kind', 'title', 'completed_on', 'result'])->map(fn ($t) => ['id' => $t->id, 'kind' => $t->kind, 'title' => $t->title, 'completed_on' => $t->completed_on?->toDateString(), 'result' => $t->result])->values()->all(),
                'attachments' => $this->attachmentList($request),
                'attachment_notice' => __('service.attachment_notice'),
                'work_orders' => $internal ? $this->workOrders->map(fn ($w) => ['id' => $w->id, 'performed_on' => $w->performed_on?->toDateString(), 'work_done' => $w->work_done, 'duration_minutes' => $w->duration_minutes, 'technician_id' => $w->technician_id])->values() : [],
            ] : []),
        ];
    }

    /** Anhänge; interne Dokumente blendet der Sichtbarkeitsbereich der Dokumente für Kundenbenutzer aus. */
    private function attachmentList(Request $request): array
    {
        $attachments = ServiceAttachment::query()->where('service_request_id', $this->id)->orderBy('created_at')->get();
        $documents = Document::query()->whereIn('id', $attachments->pluck('document_id'))->with('versions')->get()->keyBy('id');

        return $attachments->filter(fn ($a) => $documents->has($a->document_id))->map(function ($a) use ($documents) {
            $version = $documents[$a->document_id]->versions->first();

            return ['id' => $a->id, 'message_id' => $a->service_message_id, 'document_id' => $a->document_id, 'version_id' => $version?->id, 'name' => $version?->original_name, 'mime' => $version?->mime, 'reported' => $a->reported];
        })->values()->all();
    }
}

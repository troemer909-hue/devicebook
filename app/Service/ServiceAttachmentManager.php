<?php

namespace App\Service;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Documents\DocumentManager;
use App\Models\Device;
use App\Models\DocumentLink;
use App\Models\DocumentVersion;
use App\Models\ServiceAttachment;
use App\Models\ServiceMessage;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anhänge von Serviceanfragen (DB-081). Die Datei liegt im Dokumentenzentrum (Inhaltsprüfung, Virenscan, Fassungen) am Gerät und
 * ist zusätzlich mit dem Vorgang verknüpft. Die Meldefunktion sperrt die Auslieferung sofort; die Datei bleibt zur Klärung erhalten.
 */
class ServiceAttachmentManager
{
    public function __construct(private readonly DocumentManager $documents, private readonly AuditLogger $audit) {}

    public function add(User $user, ServiceRequest $request, UploadedFile $file, ?string $messageId, string $visibility): ServiceAttachment
    {
        if (in_array($request->status, ['completed', 'cancelled'], true)) {
            throw ValidationException::withMessages(['status' => __('service.closed')]);
        }
        $message = null;
        if ($messageId !== null) {
            $message = ServiceMessage::query()->where('service_request_id', $request->id)->find($messageId);
            if (! $message) {
                throw ValidationException::withMessages(['message_id' => __('service.attachment_not_found')]);
            }
            // Ein Anhang ist so sichtbar wie seine Nachricht: interne Nachricht, interner Anhang
            $visibility = $message->visibility;
        }
        $internal = $user->hasPermission('content.view_internal') && $visibility === 'internal';
        $device = Device::query()->findOrFail($request->device_id);

        return DB::transaction(function () use ($user, $request, $file, $message, $internal, $device) {
            $version = $this->documents->create($user, $device, $file, [
                'title' => $request->reference().' – '.$file->getClientOriginalName(), 'document_type' => str_starts_with((string) $file->getMimeType(), 'image/') ? 'photo' : 'other',
                'visibility' => $internal ? 'internal' : 'customer_visible', 'content_language' => $user->locale ?? 'de',
            ]);
            DocumentLink::query()->create(['tenant_id' => $request->tenant_id, 'organization_id' => $request->organization_id, 'document_id' => $version->document_id, 'linkable_type' => 'service_request', 'linkable_id' => $request->id]);

            return ServiceAttachment::query()->create([
                'tenant_id' => $request->tenant_id, 'organization_id' => $request->organization_id, 'service_request_id' => $request->id, 'service_message_id' => $message?->id,
                'document_id' => $version->document_id, 'uploaded_by' => $user->id,
            ]);
        });
    }

    public function report(User $user, ServiceAttachment $attachment, string $reason): ServiceAttachment
    {
        if ($attachment->reported) {
            throw ValidationException::withMessages(['attachment' => __('service.already_reported')]);
        }
        DB::transaction(function () use ($user, $attachment, $reason) {
            $attachment->forceFill(['reported' => true, 'reported_reason' => $reason, 'reported_by' => $user->id, 'reported_at' => now()])->save();
            // Sperre: nicht mehr ausgelieferte Fassungen; die Dateien bleiben für die Klärung erhalten
            DocumentVersion::query()->where('document_id', $attachment->document_id)->update(['scan_status' => 'blocked']);
            $this->audit->record(AuditEventType::ServiceAttachmentReported, $attachment, ['service_request' => $attachment->service_request_id], $user);
        });

        return $attachment->refresh();
    }
}

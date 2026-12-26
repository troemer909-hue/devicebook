<?php

namespace App\Documents;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Documents\Scan\VirusScanner;
use App\Jobs\ScanDocumentVersion;
use App\Models\Device;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentVersion;
use App\Models\Installation;
use App\Models\Training;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Dokumentenzentrum (DB-055/056). Ablauf eines Uploads: Inhaltsprüfung → Quarantäne (privater Datenträger, Zufallsname) → Scan (Job) →
 * bei sauberem Befund Freigabe (Verschieben in den Dokumentenbereich), bei Fund Entfernen der Datei und Sperre, bei Scanfehler bleibt die Datei
 * in Quarantäne. Ausgeliefert wird nur eine freigegebene Fassung, und jeder Abruf wird protokolliert. Fassungen werden nie überschrieben.
 */
class DocumentManager
{
    public function __construct(private readonly ContentInspector $inspector, private readonly VirusScanner $scanner, private readonly AuditLogger $audit) {}

    /** @param  array{title: string, document_type: string, visibility?: string, content_language?: string, note?: ?string}  $data */
    public function create(User $user, Device $device, UploadedFile $file, array $data): DocumentVersion
    {
        $checked = $this->check($file);
        $version = DB::transaction(function () use ($user, $device, $file, $data, $checked) {
            $document = Document::query()->create([
                'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'title' => $data['title'], 'document_type' => $data['document_type'],
                'visibility' => $this->visibilityFor($user, $data['visibility'] ?? null), 'content_language' => $data['content_language'] ?? null, 'created_by' => $user->id,
            ]);
            DocumentLink::query()->create(['tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'document_id' => $document->id, 'linkable_type' => 'device', 'linkable_id' => $device->id]);
            $this->linkRecord($device, $document, $data['record_type'] ?? null, $data['record_id'] ?? null);

            return $this->storeVersion($user, $document, $file, $checked, $data['note'] ?? null);
        });
        $this->audit->record(AuditEventType::DocumentUploaded, $version->document, ['version' => $version->version_no, 'device' => $device->id, 'name' => $version->original_name], $user);
        ScanDocumentVersion::dispatch($version->id);

        return $version->refresh();
    }

    /** Nachweis zusätzlich an eine Installation oder Einweisung desselben Geräts binden. */
    private function linkRecord(Device $device, Document $document, ?string $type, ?string $id): void
    {
        if ($type === null || $id === null) {
            return;
        }
        $model = $type === 'installation' ? Installation::class : Training::class;
        if (! $model::query()->where('device_id', $device->id)->whereKey($id)->exists()) {
            throw ValidationException::withMessages(['record_id' => __('documents.record_unknown')]);
        }
        DocumentLink::query()->create(['tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'document_id' => $document->id, 'linkable_type' => $type, 'linkable_id' => $id]);
    }

    public function addVersion(User $user, Document $document, UploadedFile $file, ?string $note): DocumentVersion
    {
        $checked = $this->check($file);
        $version = DB::transaction(function () use ($user, $document, $file, $checked, $note) {
            Document::query()->whereKey($document->id)->lockForUpdate()->first();

            return $this->storeVersion($user, $document, $file, $checked, $note);
        });
        $this->audit->record(AuditEventType::DocumentUploaded, $document, ['version' => $version->version_no, 'name' => $version->original_name], $user);
        ScanDocumentVersion::dispatch($version->id);

        return $version->refresh();
    }

    /** @param  array{title?: string, document_type?: string, visibility?: string}  $data */
    public function update(User $user, Document $document, array $data): Document
    {
        if (isset($data['visibility'])) {
            $data['visibility'] = $this->visibilityFor($user, $data['visibility']);
        }
        $old = $document->only(array_keys($data));
        $document->fill($data)->save();
        if ($document->wasChanged()) {
            $this->audit->record(AuditEventType::DocumentUpdated, $document, ['old' => $old, 'new' => $document->only(array_keys($data))], $user);
        }

        return $document;
    }

    /** Scan und Freigabe einer Fassung (idempotent: nur „pending“ und „error“ werden bearbeitet). */
    public function process(DocumentVersion $version): void
    {
        if (! in_array($version->scan_status, ['pending', 'error'], true) || $version->storage_path === null) {
            return;
        }
        $disk = Storage::disk('local');
        $result = $this->scanner->scan($disk->path($version->storage_path));
        if ($result->status === 'clean') {
            $final = 'documents/'.$version->tenant_id.'/'.$version->document_id.'/'.$version->id;
            $disk->makeDirectory(dirname($final));
            $disk->move($version->storage_path, $final);
            $version->update(['storage_path' => $final, 'scan_status' => 'clean', 'scan_detail' => null, 'scanned_at' => now()]);
            $this->refreshCurrent($version->document()->first());

            return;
        }
        if ($result->status === 'infected') {
            $disk->delete($version->storage_path); // Schadcode wird nicht aufbewahrt; Prüfsumme und Befund bleiben
            $version->update(['storage_path' => null, 'scan_status' => 'infected', 'scan_detail' => $result->detail, 'scanned_at' => now()]);
        } else {
            $version->update(['scan_status' => 'error', 'scan_detail' => $result->detail, 'scanned_at' => now()]);
        }
        $this->audit->record(AuditEventType::DocumentBlocked, $version->document()->first(), ['version' => $version->version_no, 'status' => $result->status, 'detail' => $result->detail], null, $version->tenant_id, $version->organization_id);
    }

    /** Pfad und Auslieferungsdaten einer Fassung; protokolliert den Abruf. Nur freigegebene Fassungen. */
    public function download(User $user, DocumentVersion $version, bool $inline): array
    {
        if (! $version->isDeliverable()) {
            throw new HttpException(423, __('documents.'.(in_array($version->scan_status, ['infected', 'blocked'], true) ? 'blocked' : 'not_ready')));
        }
        if (! Storage::disk('local')->exists($version->storage_path)) {
            throw new HttpException(410, __('documents.missing'));
        }
        $inline = $inline && in_array($version->mime, (array) config('documents.previewable'), true);
        $this->audit->record(AuditEventType::DocumentDownloaded, $version->document()->first(), ['version' => $version->version_no, 'inline' => $inline], $user);

        return ['path' => $version->storage_path, 'name' => $version->original_name, 'mime' => $inline ? $version->mime : 'application/octet-stream', 'inline' => $inline];
    }

    /** Wer keine internen Inhalte sehen darf (Kundenbenutzer), legt nur kundensichtbare Dokumente an und setzt nichts auf „intern“. */
    private function visibilityFor(User $user, ?string $requested): string
    {
        return $user->hasPermission('content.view_internal') ? ($requested ?? 'internal') : 'customer_visible';
    }

    /** @return array{mime: string, extension: string} */
    private function check(UploadedFile $file): array
    {
        $checked = $this->inspector->inspect($file);
        if (is_string($checked)) {
            throw ValidationException::withMessages(['file' => __('documents.'.$checked, ['max' => round((int) config('documents.max_size_kb') / 1024)])]);
        }

        return $checked;
    }

    /** @param  array{mime: string, extension: string}  $checked */
    private function storeVersion(User $user, Document $document, UploadedFile $file, array $checked, ?string $note): DocumentVersion
    {
        $no = (int) DocumentVersion::query()->where('document_id', $document->id)->max('version_no') + 1;
        $id = (string) Str::uuid();
        $path = Storage::disk('local')->putFileAs('quarantine/'.$document->tenant_id, $file, $id);

        return DocumentVersion::query()->create([
            'id' => $id, 'tenant_id' => $document->tenant_id, 'organization_id' => $document->organization_id, 'document_id' => $document->id, 'version_no' => $no,
            'original_name' => $this->cleanName($file->getClientOriginalName(), $checked['extension']), 'mime' => $checked['mime'], 'size' => (int) $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()), 'storage_path' => $path, 'scan_status' => 'pending', 'note' => $note,
            'uploaded_by' => $user->id, 'uploaded_by_name' => $user->name,
        ]);
    }

    private function cleanName(string $name, string $extension): string
    {
        $base = pathinfo(basename(str_replace('\\', '/', $name)), PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[\x00-\x1f\x7f"\\\\\/:*?<>|]+/u', '_', $base));

        return mb_substr($base === '' ? 'dokument' : $base, 0, 200).'.'.$extension;
    }

    /** Die aktuelle Fassung ist die jüngste freigegebene. */
    private function refreshCurrent(Document $document): void
    {
        $latest = DocumentVersion::query()->where('document_id', $document->id)->where('scan_status', 'clean')->orderByDesc('version_no')->value('id');
        if ($document->current_version_id !== $latest) {
            $document->update(['current_version_id' => $latest]);
        }
    }
}

<?php

namespace App\Reports;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Documents\DocumentManager;
use App\Jobs\GenerateReport;
use App\Models\Device;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Gemeinsame Erzeugung unveränderlicher PDF-Protokolle (DB-073, Konzept 9). Ablauf: Auftrag anlegen → Job baut das Dokument des Protokolltyps,
 * rendert es und legt es als **neue Fassung** eines Dokuments im Dokumentenzentrum ab (mit SHA-256). Abgeschlossene Protokolle werden nie
 * überschrieben: Ändert sich die Eingabe (z. B. eine korrigierte Ergebnisfassung), entsteht eine weitere Fassung; bei gleicher Eingabe wird
 * das vorhandene Protokoll wiederverwendet.
 */
class ReportManager
{
    public function __construct(private readonly PdfRenderer $renderer, private readonly DocumentManager $documents, private readonly AuditLogger $audit) {}

    /** @return array<string, class-string<ReportDefinition>> */
    public function types(): array
    {
        return (array) config('reports.types');
    }

    public function definition(string $type): ReportDefinition
    {
        $class = $this->types()[$type] ?? null;
        if ($class === null) {
            throw ValidationException::withMessages(['report_type' => __('reports.unknown_type')]);
        }

        return app($class);
    }

    /** Gegenstand finden (im Mandantenkontext des Aufrufers) und Auftrag anlegen. Ein bereits fertiges Protokoll gleicher Eingabe wird wiederverwendet. */
    public function request(User $user, Device $expected, string $type, string $subjectId, string $locale, string $visibility = 'internal'): Report
    {
        $definition = $this->definition($type);
        $subject = $definition->subject($subjectId);
        if ($subject === null) {
            throw ValidationException::withMessages(['subject_id' => __('reports.subject_unknown')]);
        }
        $device = $definition->device($subject);
        if ($device->id !== $expected->id) {
            throw ValidationException::withMessages(['subject_id' => __('reports.subject_unknown')]);
        }
        if ($definition instanceof StoresReportLinks) {
            $visibility = $definition->defaultVisibility();
        }
        $hash = $definition->build($subject, $locale)->hash();
        $existing = Report::query()->where('report_type', $type)->where('subject_id', $subjectId)->where('locale', $locale)->where('input_hash', $hash)->where('status', 'done')->orderByDesc('created_at')->first();
        if ($existing) {
            return $existing;
        }
        $report = Report::query()->create([
            'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'report_type' => $type, 'subject_id' => $subjectId, 'locale' => $locale,
            'visibility' => $visibility, 'status' => 'queued', 'input_hash' => $hash, 'created_by' => $user->id,
        ]);
        GenerateReport::dispatch($report->id);

        return $report->refresh();
    }

    /** Job-Schritt (idempotent: nur wartende Aufträge werden bearbeitet). */
    public function process(Report $report): void
    {
        if ($report->status !== 'queued') {
            return;
        }
        $user = User::query()->find($report->created_by);
        try {
            if ($user === null) {
                throw new \RuntimeException('creator_missing');
            }
            $definition = $this->definition($report->report_type);
            $subject = $definition->subject($report->subject_id) ?? throw new \RuntimeException('subject_missing');
            $device = $definition->device($subject);
            $doc = $definition->build($subject, $report->locale);
            $bytes = $this->renderer->render($doc);
            $version = $this->store($user, $device, $report, $doc, $bytes);
            $report->update(['status' => 'done', 'input_hash' => $doc->hash(), 'pdf_sha256' => hash('sha256', $bytes), 'document_id' => $version->document_id, 'document_version_id' => $version->id, 'error' => null]);
            if ($definition instanceof StoresReportLinks) {
                $definition->stored($subject, $report->refresh());
            }
            $this->audit->record(AuditEventType::ReportGenerated, $report, ['type' => $report->report_type, 'locale' => $report->locale, 'version' => $version->version_no], $user);
        } catch (Throwable $e) {
            $report->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 200)]);
            report($e);
        }
    }

    /** Als Dokumentversion ablegen: gleicher Gegenstand und gleiche Sprache führen das Dokument als neue Fassung fort. */
    private function store(User $user, Device $device, Report $report, ReportDocument $doc, string $bytes): DocumentVersion
    {
        $tmp = tempnam(sys_get_temp_dir(), 'rpt');
        file_put_contents($tmp, $bytes);
        $name = ($doc->filename ?: Str::slug($doc->title) ?: 'protokoll').'.pdf';
        $file = new UploadedFile($tmp, $name, 'application/pdf', null, true);
        try {
            $previous = Report::query()->where('report_type', $report->report_type)->where('subject_id', $report->subject_id)->where('locale', $report->locale)->where('status', 'done')
                ->whereNotNull('document_id')->orderByDesc('created_at')->first();
            $document = $previous?->document_id ? Document::query()->find($previous->document_id) : null;
            if ($document) {
                return $this->documents->addVersion($user, $document, $file, __('reports.version_note', [], $doc->locale));
            }

            return $this->documents->create($user, $device, $file, ['title' => $doc->title, 'document_type' => 'report', 'visibility' => $report->visibility, 'content_language' => $doc->locale, 'note' => null]);
        } finally {
            @unlink($tmp);
        }
    }
}

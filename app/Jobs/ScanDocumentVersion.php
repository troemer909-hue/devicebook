<?php

namespace App\Jobs;

use App\Documents\DocumentManager;
use App\Models\DocumentVersion;
use App\Tenancy\TenantContext;

/** Prüft eine Fassung auf Schadsoftware und gibt sie frei oder sperrt sie (idempotent). */
class ScanDocumentVersion extends TenantJob
{
    public int $timeout = 300;

    public function __construct(public readonly string $versionId)
    {
        parent::__construct();
    }

    public function idempotencyKey(): string
    {
        return static::class.':'.$this->versionId;
    }

    public function handle(DocumentManager $documents): void
    {
        // Systemkontext: der Scan gehört nicht zu einem Benutzer und darf an dessen Sichtbarkeit nicht scheitern; die Fassung ist durch ihre Kennung bestimmt.
        app(TenantContext::class)->runAsSystem('documents.scan', fn () => $documents->process(DocumentVersion::query()->findOrFail($this->versionId)));
    }
}

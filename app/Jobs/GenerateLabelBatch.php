<?php

namespace App\Jobs;

use App\Labels\LabelManager;
use App\Models\LabelBatch;

/** Erzeugt das PDF eines Etikettenauftrags (idempotent: ein fertiger oder laufender Auftrag wird nicht erneut verarbeitet). */
class GenerateLabelBatch extends TenantJob
{
    public int $timeout = 600;

    public function __construct(public readonly string $batchId)
    {
        parent::__construct();
    }

    public function idempotencyKey(): string
    {
        return static::class.':'.$this->batchId;
    }

    public function handle(LabelManager $labels): void
    {
        $labels->process(LabelBatch::query()->findOrFail($this->batchId));
    }
}

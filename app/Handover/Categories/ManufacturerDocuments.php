<?php

namespace App\Handover\Categories;

use App\Handover\DocumentMover;
use App\Handover\HandoverCategory;
use App\Handover\HandoverContext;
use App\Models\Device;

/** Herstellerdokumente und Konformitätsnachweise (Anleitungen, Zertifikate). */
class ManufacturerDocuments implements HandoverCategory
{
    public function key(): string
    {
        return 'manufacturer_documents';
    }

    public function default(): bool
    {
        return true;
    }

    public function mandatory(): bool
    {
        return false;
    }

    private function types(): array
    {
        return config('handover.document_types.manufacturer_documents');
    }

    public function count(Device $device): int
    {
        return DocumentMover::count($device->id, $this->types(), []);
    }

    public function apply(HandoverContext $context, bool $carried): void
    {
        DocumentMover::apply($context, $this->types(), [], $carried);
    }
}

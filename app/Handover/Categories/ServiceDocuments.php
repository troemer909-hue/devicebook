<?php

namespace App\Handover\Categories;

use App\Handover\DocumentMover;
use App\Handover\HandoverCategory;
use App\Handover\HandoverContext;
use App\Models\Device;

/** Berichte, Fotos und sonstige Nachweise zu Wartung, Prüfung und Service (Dokumente, die keiner anderen Kategorie gehören). */
class ServiceDocuments implements HandoverCategory
{
    public function key(): string
    {
        return 'service_documents';
    }

    public function default(): bool
    {
        return true;
    }

    public function mandatory(): bool
    {
        return false;
    }

    private function except(): array
    {
        return array_merge(...array_values(config('handover.document_types')));
    }

    public function count(Device $device): int
    {
        return DocumentMover::count($device->id, null, $this->except());
    }

    public function apply(HandoverContext $context, bool $carried): void
    {
        DocumentMover::apply($context, null, $this->except(), $carried);
    }
}

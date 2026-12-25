<?php

namespace App\Handover\Categories;

use App\Handover\DocumentMover;
use App\Handover\HandoverCategory;
use App\Handover\HandoverContext;
use App\Models\Device;

/** Kaufmännisches: Kaufdatum, Kaufbelege, Rechnungen und Preise. Voreinstellung: nicht übernommen. */
class Commercial implements HandoverCategory
{
    public function key(): string
    {
        return 'commercial';
    }

    public function default(): bool
    {
        return false;
    }

    public function mandatory(): bool
    {
        return false;
    }

    private function types(): array
    {
        return config('handover.document_types.commercial');
    }

    public function count(Device $device): int
    {
        return DocumentMover::count($device->id, $this->types(), []) + ($device->purchased_on !== null ? 1 : 0);
    }

    public function apply(HandoverContext $context, bool $carried): void
    {
        DocumentMover::apply($context, $this->types(), [], $carried);
        if (! $carried) {
            foreach ($context->devices as $device) {
                $device->forceFill(['purchased_on' => null])->save();
            }
        }
    }
}

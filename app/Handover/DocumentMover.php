<?php

namespace App\Handover;

use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentVersion;

/** Dokumente einer Kategorie an den neuen Kunden übergeben oder für den Vorbesitzer zurückbehalten (Verknüpfung mit der Archivkopie). */
final class DocumentMover
{
    /**
     * @param  string[]|null  $types  null = alle Typen außer $except
     * @param  string[]  $except
     */
    public static function apply(HandoverContext $ctx, ?array $types, array $except, bool $carry): void
    {
        foreach ($ctx->devices as $device) {
            $ids = DocumentLink::query()->where('linkable_type', 'device')->where('linkable_id', $device->id)->pluck('document_id');
            $query = Document::query()->whereIn('id', $ids);
            $types !== null ? $query->whereIn('document_type', $types) : $query->whereNotIn('document_type', $except);
            foreach ($query->get() as $doc) {
                if ($carry) {
                    Document::query()->whereKey($doc->id)->update(['organization_id' => $ctx->to->id]);
                    DocumentVersion::query()->where('document_id', $doc->id)->update(['organization_id' => $ctx->to->id]);
                    DocumentLink::query()->where('document_id', $doc->id)->update(['organization_id' => $ctx->to->id]);

                    continue;
                }
                DocumentLink::query()->where('document_id', $doc->id)->where('linkable_type', 'device')->where('linkable_id', $device->id)->update(['linkable_type' => 'handover', 'linkable_id' => $ctx->handoverId]);
                $ctx->keep('retained_documents', ['id' => $doc->id, 'title' => $doc->title, 'type' => $doc->document_type, 'device_id' => $device->id]);
            }
        }
    }

    public static function count(string $deviceId, ?array $types, array $except): int
    {
        $ids = DocumentLink::query()->where('linkable_type', 'device')->where('linkable_id', $deviceId)->pluck('document_id');
        $query = Document::query()->whereIn('id', $ids);
        $types !== null ? $query->whereIn('document_type', $types) : $query->whereNotIn('document_type', $except);

        return $query->count();
    }
}

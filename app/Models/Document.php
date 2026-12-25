<?php

namespace App\Models;

use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\HasVisibility;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dokument (Konzept 14): Hülle mit Titel, Art und Sichtbarkeit; der Inhalt steckt in unveränderlichen Fassungen.
 * Interne Dokumente blendet der VisibilityScope für Kundenbenutzer aus.
 */
class Document extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasUuids, HasVisibility;

    protected $fillable = ['tenant_id', 'organization_id', 'title', 'document_type', 'visibility', 'content_language', 'current_version_id', 'created_by'];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new \LogicException('Dokumente werden nicht gelöscht; neue Fassungen ersetzen alte.');
        });
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->orderByDesc('version_no');
    }

    public function links(): HasMany
    {
        return $this->hasMany(DocumentLink::class);
    }
}

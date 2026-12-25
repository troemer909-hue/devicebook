<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Eine Fassung eines Dokuments. Inhalt und Prüfsumme ändern sich nie; nur der Scanstatus wird fortgeschrieben. */
class DocumentVersion extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'document_id', 'version_no', 'original_name', 'mime', 'size', 'sha256', 'storage_path', 'scan_status', 'scan_detail', 'scanned_at', 'note', 'uploaded_by', 'uploaded_by_name'];

    protected $hidden = ['storage_path'];

    protected function casts(): array
    {
        return ['scanned_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $v) {
            if ($v->isDirty(['sha256', 'size', 'mime', 'original_name', 'version_no', 'document_id'])) {
                throw new \LogicException('Fassungen sind unveränderlich.');
            }
        });
        static::deleting(function () {
            throw new \LogicException('Fassungen werden nicht gelöscht.');
        });
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    public function isDeliverable(): bool
    {
        return $this->scan_status === 'clean' && $this->storage_path !== null;
    }
}

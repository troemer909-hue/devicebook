<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Herstellerdokument einer Modellrevision (Metadaten; die Dokumentenablage folgt in Alpha 3). */
class ModelDocument extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges;

    protected $table = 'model_documents';

    protected $fillable = ['tenant_id', 'model_revision_id', 'kind', 'title', 'reference', 'document_id', 'language', 'version_label'];

    public function revision(): BelongsTo
    {
        return $this->belongsTo(ModelRevision::class, 'model_revision_id');
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

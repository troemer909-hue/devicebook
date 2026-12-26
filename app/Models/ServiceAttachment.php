<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Anhang eines Vorgangs; die Datei liegt im Dokumentenzentrum (DB-081). */
class ServiceAttachment extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'service_request_id', 'service_message_id', 'document_id', 'uploaded_by', 'reported', 'reported_reason', 'reported_by', 'reported_at'];

    protected function casts(): array
    {
        return ['reported' => 'bool', 'reported_at' => 'datetime'];
    }
}

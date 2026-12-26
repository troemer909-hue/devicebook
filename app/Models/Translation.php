<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Maschinelle Übersetzung eines Textes auf Anforderung (DB-095); das Original bleibt maßgeblich und unverändert. */
class Translation extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'source_type', 'source_id', 'field', 'source_hash', 'source_language', 'target_language', 'text', 'provider', 'model', 'created_by'];
}

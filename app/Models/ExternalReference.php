<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Externe Kennung an einem Datensatz (z. B. Bizzify-Kontakt-ID). */
class ExternalReference extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'system', 'entity_type', 'entity_id', 'external_id', 'created_by'];
}

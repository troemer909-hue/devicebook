<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Garantiefall: dokumentiert Meldung und Entscheidung; erzeugt keinen automatischen Anspruch (Konzept 13). */
class WarrantyClaim extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'warranty_id', 'device_id', 'service_request_id', 'reported_on', 'description', 'status', 'decision_note', 'decided_on', 'content_language', 'created_by'];

    protected function casts(): array
    {
        return ['reported_on' => 'date:Y-m-d', 'decided_on' => 'date:Y-m-d'];
    }
}

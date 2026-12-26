<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Dokumentation ausgeführter Arbeiten zu einer Serviceanfrage. */
class WorkOrder extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'service_request_id', 'device_id', 'technician_id', 'performed_on', 'work_done', 'duration_minutes', 'content_language'];

    protected function casts(): array
    {
        return ['performed_on' => 'date:Y-m-d', 'duration_minutes' => 'integer'];
    }
}

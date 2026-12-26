<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Eintrag im Verlauf einer Serviceanfrage: angehängt, nie geändert. */
class ServiceStatusChange extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'organization_id', 'service_request_id', 'from_status', 'to_status', 'reason', 'user_id', 'user_name', 'occurred_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}

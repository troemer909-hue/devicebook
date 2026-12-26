<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Termin zu einer Serviceanfrage (DB-084): vorgeschlagen, bestätigt oder abgesagt. Zeiten in UTC. */
class Appointment extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id', 'organization_id', 'service_request_id', 'device_id', 'technician_id', 'starts_at', 'ends_at', 'status', 'note', 'cancel_reason',
        'proposed_by', 'confirmed_by', 'confirmed_at', 'content_language',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }
}

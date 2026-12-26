<?php

namespace App\Models;

use App\Enums\OperatingStatus;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Ereignis des Betriebsstatus (Konzept 7.4): angehängt, nie geändert. */
class DeviceStatusEvent extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'status', 'previous_status', 'reason', 'source_type', 'source_id', 'user_id', 'user_name', 'occurred_at'];

    protected function casts(): array
    {
        return ['status' => OperatingStatus::class, 'previous_status' => OperatingStatus::class, 'occurred_at' => 'datetime'];
    }
}

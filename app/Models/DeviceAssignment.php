<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Zuordnung eines Geräts zu Standort, Raum und Abteilung mit Gültigkeit; die Historie bleibt erhalten (Konzept 7.1). */
class DeviceAssignment extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'site_id', 'room_id', 'department_id', 'valid_from', 'valid_until', 'assigned_by'];

    protected function casts(): array
    {
        return ['valid_from' => 'datetime', 'valid_until' => 'datetime'];
    }
}

<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Konfiguration einer Anbindung je Mandant (DB-097); enthält nie Zugangsdaten. */
class IntegrationConfig extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'provider', 'enabled', 'last_status', 'last_checked_at'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'last_checked_at' => 'datetime'];
    }
}

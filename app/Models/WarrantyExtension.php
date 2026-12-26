<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Verlängerung einer Garantie; angehängt, nie geändert. */
class WarrantyExtension extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'warranty_id', 'device_id', 'previous_ends_on', 'new_ends_on', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['previous_ends_on' => 'date:Y-m-d', 'new_ends_on' => 'date:Y-m-d'];
    }
}

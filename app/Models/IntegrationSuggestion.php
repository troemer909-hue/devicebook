<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Importvorschlag aus einem Fremdsystem; wird erst nach Bestätigung zu einem Gerät. */
class IntegrationSuggestion extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'provider', 'external_id', 'serial_number', 'product_name', 'contact_external_id', 'sold_on', 'status', 'device_id'];

    protected function casts(): array
    {
        return ['sold_on' => 'date:Y-m-d'];
    }
}

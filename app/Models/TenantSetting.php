<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Einstellung eines Mandanten (Schlüssel/Wert). */
class TenantSetting extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['tenant_id', 'key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}

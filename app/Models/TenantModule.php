<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Aktivierung eines optionalen Moduls für den Mandanten. */
class TenantModule extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['tenant_id', 'module', 'enabled_at', 'enabled_by'];

    protected function casts(): array
    {
        return ['enabled_at' => 'datetime'];
    }
}

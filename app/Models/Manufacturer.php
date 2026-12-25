<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Hersteller. Global (tenant_id = null) oder mandanteneigen; Kopien verweisen mit derived_from_id auf das Original. */
class Manufacturer extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    protected $table = 'manufacturers';

    protected $fillable = ['tenant_id', 'derived_from_id', 'name', 'country', 'website'];

    public function brands(): HasMany
    {
        return $this->hasMany(Brand::class);
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

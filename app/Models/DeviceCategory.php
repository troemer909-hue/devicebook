<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Gerätekategorie (hierarchisch). Global (tenant_id = null) oder mandanteneigen; Kopien verweisen mit derived_from_id auf das Original. */
class DeviceCategory extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    protected $table = 'device_categories';

    protected $fillable = ['tenant_id', 'parent_id', 'derived_from_id', 'name'];

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

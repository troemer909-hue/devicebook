<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Marke eines Herstellers. Global (tenant_id = null) oder mandanteneigen; Kopien verweisen mit derived_from_id auf das Original. */
class Brand extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    protected $table = 'brands';

    protected $fillable = ['tenant_id', 'manufacturer_id', 'derived_from_id', 'name'];

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

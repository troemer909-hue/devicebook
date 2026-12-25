<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Fristenanforderung zu einem Gerätetyp (optional modellspezifisch). Die Regel selbst steht in den Regelversionen (Konzept 6.3). */
class DeadlineRequirement extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    public const KINDS = ['maintenance', 'inspection', 'calibration', 'warranty', 'other'];

    protected $fillable = ['tenant_id', 'derived_from_id', 'device_type_id', 'device_model_id', 'kind', 'name', 'description'];

    public function versions(): HasMany
    {
        return $this->hasMany(DeadlineRuleVersion::class)->orderBy('version');
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

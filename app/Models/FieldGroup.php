<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Feldgruppe einer Typversion (z. B. „Technische Daten“). */
class FieldGroup extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    protected $fillable = ['tenant_id', 'device_type_version_id', 'name', 'sort_order'];

    public function version(): BelongsTo
    {
        return $this->belongsTo(DeviceTypeVersion::class, 'device_type_version_id');
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

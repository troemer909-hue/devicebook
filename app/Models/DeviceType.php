<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Gerätetyp. Global oder mandanteneigen; Felder und Fristenregeln hängen an den Typversionen. */
class DeviceType extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    protected $fillable = ['tenant_id', 'derived_from_id', 'category_id', 'name', 'description'];

    public function versions(): HasMany
    {
        return $this->hasMany(DeviceTypeVersion::class)->orderBy('version');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DeviceCategory::class, 'category_id');
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

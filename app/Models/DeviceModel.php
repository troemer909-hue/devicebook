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

/** Gerätemodell eines Herstellers (Katalog). Global oder mandanteneigen; die Daten stehen in den Revisionen. */
class DeviceModel extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    protected $table = 'device_models';

    protected $fillable = ['tenant_id', 'derived_from_id', 'manufacturer_id', 'brand_id', 'device_type_id', 'name', 'article_number', 'description'];

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ModelVariant::class)->orderBy('name');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ModelRevision::class)->orderBy('revision');
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

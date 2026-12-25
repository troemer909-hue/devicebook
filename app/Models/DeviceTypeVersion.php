<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Enums\ReleaseStatus;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/** Version eines Gerätetyps. Nach der Freigabe unveränderlich (Konzept 6.2); Änderungen erzeugen eine neue Version. */
class DeviceTypeVersion extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    protected $fillable = ['tenant_id', 'device_type_id', 'version', 'source', 'notes'];

    protected static function booted(): void
    {
        // Schutz auf Modellebene: Eine freigegebene oder zurückgezogene Version ändert nur noch ihren Status.
        static::updating(function (self $v) {
            if ($v->getOriginal('status') === ReleaseStatus::Draft->value || $v->getOriginal('status') === ReleaseStatus::Draft) {
                return;
            }
            $allowed = ['status', 'withdrawn_at', 'updated_at'];
            if (array_diff(array_keys($v->getDirty()), $allowed) !== []) {
                throw new LogicException('Eine freigegebene Typversion ist unveränderlich.');
            }
        });
        static::deleting(function (self $v) {
            if ($v->status !== ReleaseStatus::Draft) {
                throw new LogicException('Nur ein Entwurf kann gelöscht werden.');
            }
        });
    }

    protected function casts(): array
    {
        return ['status' => ReleaseStatus::class, 'approved_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(FieldGroup::class)->orderBy('sort_order');
    }

    public function fields(): HasMany
    {
        return $this->hasMany(FieldDefinition::class)->orderBy('sort_order');
    }

    public function isDraft(): bool
    {
        return $this->status === ReleaseStatus::Draft;
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

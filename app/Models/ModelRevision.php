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

/** Revision eines Modells mit Geltungsbereich. Nach der Freigabe unveränderlich; bestehende Geräte behalten ihre Revision (Konzept 6.1). */
class ModelRevision extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    protected $table = 'model_revisions';

    protected $fillable = ['tenant_id', 'device_model_id', 'revision', 'device_type_version_id', 'valid_from', 'valid_until', 'serial_from', 'serial_to', 'scope_note', 'technical_data', 'template_ids', 'source', 'notes'];

    protected static function booted(): void
    {
        static::updating(function (self $r) {
            if ($r->getOriginal('status') === ReleaseStatus::Draft->value || $r->getOriginal('status') === ReleaseStatus::Draft) {
                return;
            }
            if (array_diff(array_keys($r->getDirty()), ['status', 'withdrawn_at', 'updated_at']) !== []) {
                throw new LogicException('Eine freigegebene Modellrevision ist unveränderlich.');
            }
        });
        static::deleting(function (self $r) {
            if ($r->status !== ReleaseStatus::Draft) {
                throw new LogicException('Nur ein Entwurf kann gelöscht werden.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => ReleaseStatus::class, 'valid_from' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d', 'technical_data' => 'array', 'template_ids' => 'array',
            'approved_at' => 'datetime', 'withdrawn_at' => 'datetime',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }

    public function typeVersion(): BelongsTo
    {
        return $this->belongsTo(DeviceTypeVersion::class, 'device_type_version_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ModelDocument::class)->orderBy('title');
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

<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Enums\OperatingStatus;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Gerät: die digitale Geräteakte (Konzept 7). Die Kennung ist unveränderlich. Dynamische Felder liegen als JSON am Gerät,
 * filter- und durchsuchbare zusätzlich in device_field_index (ADR 0001). Außer Betrieb genommene Geräte bleiben erhalten.
 */
class Device extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = [
        'tenant_id', 'organization_id', 'site_id', 'room_id', 'department_id', 'device_type_id', 'device_type_version_id', 'device_model_id', 'model_revision_id',
        'manufacturer_id', 'name', 'serial_number', 'serial_normalized', 'inventory_number', 'purchased_on', 'commissioned_on', 'operating_status', 'field_values',
        'incomplete', 'decommissioned_on', 'decommission_reason',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $d) {
            if ($d->isDirty('id')) {
                throw new \LogicException('Die Gerätekennung ist unveränderlich.');
            }
        });
        static::deleting(function () {
            throw new \LogicException('Geräte werden nicht gelöscht, sondern außer Betrieb genommen.');
        });
    }

    protected function casts(): array
    {
        return [
            'operating_status' => OperatingStatus::class, 'field_values' => 'array', 'incomplete' => 'bool',
            'purchased_on' => 'date:Y-m-d', 'commissioned_on' => 'date:Y-m-d', 'decommissioned_on' => 'date:Y-m-d',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(DeviceType::class, 'device_type_id');
    }

    public function typeVersion(): BelongsTo
    {
        return $this->belongsTo(DeviceTypeVersion::class, 'device_type_version_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DeviceAssignment::class)->orderBy('valid_from')->orderByRaw('valid_until IS NULL');
    }

    public function components(): HasMany
    {
        return $this->hasMany(DeviceComponentLink::class, 'parent_device_id')->orderBy('attached_at')->orderByRaw('detached_at IS NULL');
    }

    public function statusEvents(): HasMany
    {
        return $this->hasMany(DeviceStatusEvent::class)->orderBy('occurred_at');
    }

    public function isDecommissioned(): bool
    {
        return $this->decommissioned_on !== null;
    }

    /** Nur Geräte der Standorte, die der Benutzer sehen darf (sites.view_all: alle; sonst Verantwortliche; Geräte ohne Standort nur mit view_all). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->hasPermission('sites.view_all')) {
            return $query;
        }

        return $query->whereIn('site_id', Site::query()->visibleTo($user)->select('sites.id'));
    }
}

<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Verknüpfung Gerät → Komponente mit Zeitraum. Ein Tausch beendet die alte und legt eine neue Verknüpfung an; nichts wird gelöscht. */
class DeviceComponentLink extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id', 'organization_id', 'parent_device_id', 'child_device_id', 'label', 'attached_at', 'attached_by', 'detached_at', 'detached_by', 'detach_reason', 'replaced_by_link_id',
    ];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('Komponentenverknüpfungen werden beendet, nicht gelöscht.'));
    }

    protected function casts(): array
    {
        return ['attached_at' => 'datetime', 'detached_at' => 'datetime'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'parent_device_id');
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'child_device_id');
    }

    public function isActive(): bool
    {
        return $this->detached_at === null;
    }
}

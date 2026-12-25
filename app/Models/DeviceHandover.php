<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Geräteübergabe; organization_id ist der Vorbesitzer. Der Datensatz ist seine schreibgeschützte Archivkopie und wird nie geändert. */
class DeviceHandover extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = [
        'id', 'tenant_id', 'organization_id', 'to_organization_id', 'device_id', 'reason', 'handover_date', 'categories', 'open_items', 'device_ids', 'archive', 'note', 'performed_by', 'performed_by_name',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Übergaben werden nicht geändert; eine Korrektur ist eine neue Übergabe.'));
        static::deleting(fn () => throw new \LogicException('Übergaben werden nicht gelöscht.'));
    }

    protected function casts(): array
    {
        return ['handover_date' => 'date:Y-m-d', 'categories' => 'array', 'device_ids' => 'array', 'archive' => 'array'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'to_organization_id');
    }
}

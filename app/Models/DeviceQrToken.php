<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** QR-Token eines Geräts. Gespeichert wird nur der SHA-256-Hash des Tokens; deaktivierte Token bleiben als Nachweis erhalten. */
class DeviceQrToken extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'token_hash', 'status', 'issued_at', 'issued_by', 'deactivated_at', 'deactivated_by', 'deactivation_reason'];

    protected $hidden = ['token_hash'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('QR-Token werden deaktiviert, nicht gelöscht.'));
    }

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'deactivated_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}

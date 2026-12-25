<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lizenz eines Mandanten: Paket, Laufzeit und freigeschaltete Module. */
class License extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'plan', 'starts_at', 'expires_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function features(): HasMany
    {
        return $this->hasMany(LicenseFeature::class);
    }

    public function isValid(): bool
    {
        return $this->starts_at->isPast() && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}

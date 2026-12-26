<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Garantie eines Geräts (Konzept 13): hängt am Gerät und folgt ihm bei der Übergabe; Komponenten haben eigene Garantien. */
class Warranty extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'kind', 'provider', 'starts_on', 'ends_on', 'warn_days', 'terms', 'note', 'content_language', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'warn_days' => 'integer'];
    }

    public function extensions(): HasMany
    {
        return $this->hasMany(WarrantyExtension::class)->orderBy('created_at')->orderBy('id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(WarrantyClaim::class)->orderBy('reported_on')->orderBy('id');
    }

    /** Wirksames Ende: das spätere von Ursprungsende und letzter Verlängerung. */
    public function effectiveEnd(): string
    {
        $max = $this->extensions->max(fn ($e) => $e->new_ends_on->toDateString());

        return max($this->ends_on->toDateString(), (string) $max);
    }
}

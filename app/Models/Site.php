<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Database\Factories\SiteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Standort einer Kundenorganisation (Konzept 4). Land, Zeitzone und Feiertagskalender hängen am Standort. */
class Site extends Model
{
    /** @use HasFactory<SiteFactory> */
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasFactory, HasUuids, LogsChanges, SoftDeletes;

    protected $fillable = ['tenant_id', 'organization_id', 'name', 'code', 'street', 'postal_code', 'city', 'country', 'timezone', 'holiday_calendar'];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(SiteRoom::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function responsibles(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'site_responsibles', 'site_id', 'user_id');
    }

    /** Alle Standorte des Kunden mit sites.view_all, sonst nur die, für die der Benutzer verantwortlich ist (z. B. Standortleiter). */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission('sites.view_all')
            ? $query
            : $query->whereIn('sites.id', $user->responsibleSites()->select('sites.id'));
    }
}

<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Enums\Locale;
use App\Enums\OrganizationType;
use App\Retention\ReadOnlyGuard;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\OrganizationScope;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/** Kundenorganisation innerhalb eines Mandanten (Konzept 4.1). */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use BelongsToTenant, HasFactory, HasUuids, LogsChanges, SoftDeletes;

    protected $fillable = ['tenant_id', 'name', 'type', 'default_locale'];

    protected static function booted(): void
    {
        // Kundenbenutzer und zugewiesene Servicemitarbeiter sehen nur ihre Organisationen.
        static::addGlobalScope(new OrganizationScope('id'));

        static::saved(fn () => ReadOnlyGuard::forget());

        // Ein Selbstbetreiber-Mandant hat genau eine Organisation „Eigener Betrieb“.
        static::saving(function (Organization $organization) {
            if ($organization->type !== OrganizationType::OwnOperation) {
                return;
            }
            $exists = static::query()
                ->where('tenant_id', $organization->tenant_id)
                ->where('type', OrganizationType::OwnOperation->value)
                ->when($organization->exists, fn ($q) => $q->whereKeyNot($organization->getKey()))
                ->exists();
            if ($exists) {
                throw new LogicException('Ein Mandant kann nur eine Organisation vom Typ „Eigener Betrieb“ haben.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => OrganizationType::class,
            'default_locale' => Locale::class,
            'ended_at' => 'datetime',
            'erase_after' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** Wirksame Standardsprache: eigene Einstellung, sonst die des Mandanten. */
    public function effectiveLocale(): Locale
    {
        return $this->default_locale ?? $this->tenant->default_locale;
    }
}

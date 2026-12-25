<?php

namespace App\Models;

use App\Authorization\PermissionRegistry;
use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Enums\UserStatus;
use App\Modules\ModuleManager;
use App\Notifications\PasswordResetNotification;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\SupportAccessContext;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasFactory, HasUuids, Notifiable, SoftDeletes;

    protected $fillable = ['tenant_id', 'name', 'email', 'password', 'locale', 'status', 'organization_scope', 'is_platform_admin'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'locale' => Locale::class,
            'status' => UserStatus::class,
            'organization_scope' => OrganizationScope::class,
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id');
    }

    /** @var string[]|null Berechtigungen dieses Benutzers (pro Instanz zwischengespeichert) */
    private ?array $permissionCache = null;

    /** @return string[] */
    public function permissionKeys(): array
    {
        if ($this->permissionCache !== null) {
            return $this->permissionCache;
        }
        $keys = Role::query()
            ->whereIn('roles.id', UserRole::query()->where('user_id', $this->getKey())->select('role_id'))
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->pluck('role_permissions.permission_key')
            ->unique()
            ->values()
            ->all();

        // Plattformrechte nur für Plattformadministratoren, und diese erhalten keine Mandantenrechte.
        $keys = array_values(array_filter(
            $keys,
            fn (string $key) => PermissionRegistry::isPlatformKey($key) === $this->is_platform_admin,
        ));

        // Rechte deaktivierter oder nicht lizenzierter Module entfallen (Konzept 22.3)
        if ($this->tenant_id !== null) {
            $modules = app(ModuleManager::class);
            $keys = array_values(array_filter($keys, fn (string $key) => $modules->permissionActive($this->tenant_id, $key)));
        }

        // Support-Zugriff: zusätzlich nur lesende Rechte des Mandanten, nie Schreibrechte (Konzept 5.3)
        if (($grant = app(SupportAccessContext::class)->activeFor($this)) !== null) {
            $modules = app(ModuleManager::class);
            $view = array_filter(
                app(PermissionRegistry::class)->keys(),
                fn (string $key) => ! PermissionRegistry::isPlatformKey($key) && str_ends_with($key, '.view') && $modules->permissionActive($grant->tenant_id, $key),
            );
            $keys = array_values(array_unique([...$keys, ...$view]));
        }

        return $this->permissionCache = $keys;
    }

    /** Verlangt mindestens eine Rolle des Benutzers den zweiten Faktor? */
    public function requiresMfa(): bool
    {
        return Role::query()
            ->whereIn('roles.id', UserRole::query()->where('user_id', $this->getKey())->select('role_id'))
            ->where('requires_mfa', true)
            ->exists();
    }

    public function hasPermission(string $key): bool
    {
        return in_array($key, $this->permissionKeys(), true);
    }

    /** Verwirft den Zwischenspeicher nach Rollenänderungen. */
    public function forgetPermissionCache(): void
    {
        $this->permissionCache = null;
    }

    /** IDs der zugewiesenen Organisationen (direkt über die Zuordnungstabelle, ohne Mandantenkontext). */
    public function assignedOrganizationIds(): array
    {
        return UserOrganization::query()->where('user_id', $this->getKey())->pluck('organization_id')->all();
    }

    /** Für den Kontext: null = alle Organisationen des Mandanten. */
    public function contextOrganizationIds(): ?array
    {
        if (app(SupportAccessContext::class)->activeFor($this) !== null) {
            return null; // Support-Zugriff sieht alle Kunden des Mandanten (lesend)
        }

        return $this->organization_scope === OrganizationScope::All ? null : $this->assignedOrganizationIds();
    }

    /** Standorte, für die der Benutzer als verantwortliche Person eingetragen ist. */
    public function responsibleSites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class, 'site_responsibles', 'user_id', 'site_id');
    }

    /** Mandant des Benutzers; für Plattformadministratoren im Support-Zugriff der freigegebene Mandant. */
    public function effectiveTenantId(): ?string
    {
        return $this->tenant_id ?? app(SupportAccessContext::class)->activeFor($this)?->tenant_id;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify((new PasswordResetNotification($token))->locale($this->locale->value));
    }
}

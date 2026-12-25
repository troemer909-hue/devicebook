<?php

namespace App\Models;

use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Enums\UserStatus;
use App\Notifications\PasswordResetNotification;
use App\Tenancy\BelongsToTenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    /** IDs der zugewiesenen Organisationen (direkt über die Zuordnungstabelle, ohne Mandantenkontext). */
    public function assignedOrganizationIds(): array
    {
        return UserOrganization::query()->where('user_id', $this->getKey())->pluck('organization_id')->all();
    }

    /** Für den Kontext: null = alle Organisationen des Mandanten. */
    public function contextOrganizationIds(): ?array
    {
        return $this->organization_scope === OrganizationScope::All ? null : $this->assignedOrganizationIds();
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

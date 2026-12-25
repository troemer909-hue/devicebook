<?php

namespace App\Models;

use App\Enums\SystemRole;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Standardrolle (tenant_id null, is_system) oder mandanteneigene Rolle aus Berechtigungsbausteinen.
 */
class Role extends Model
{
    use BelongsToTenantOrGlobal, HasUuids;

    protected $fillable = ['tenant_id', 'key', 'name', 'is_system', 'requires_mfa'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'requires_mfa' => 'boolean'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_key', 'id', 'key');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_roles', 'role_id', 'user_id');
    }

    /** @return string[] */
    public function permissionKeys(): array
    {
        return $this->permissions()->pluck('permissions.key')->all();
    }

    public function systemRole(): ?SystemRole
    {
        return $this->is_system ? SystemRole::tryFrom((string) $this->key) : null;
    }

    /** Anzeigename in der aktuellen Sprache (Standardrollen übersetzt, eigene Rollen wie eingegeben). */
    public function displayName(): string
    {
        return $this->is_system ? __('roles.'.$this->key) : (string) $this->name;
    }
}

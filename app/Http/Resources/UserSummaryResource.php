<?php

namespace App\Http\Resources;

use App\Auth\Mfa\MfaService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Benutzer in Listen der Benutzerverwaltung (ohne Berechtigungsliste und Kontextdaten). @mixin User */
class UserSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale->value,
            'status' => $this->status->value,
            'locked' => $this->isLocked(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'organization_scope' => $this->organization_scope->value,
            'organization_ids' => $this->organization_scope->value === 'all' ? null : $this->assignedOrganizationIds(),
            'roles' => $this->roles->map(fn ($r) => ['id' => $r->id, 'key' => $r->key, 'name' => $r->is_system ? __('roles.'.$r->key) : $r->name])->values(),
            'mfa_enabled' => app(MfaService::class)->isEnabled($this->resource),
        ];
    }
}

<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Zeitlich begrenzter, widerrufbarer Zugang eines externen Prüfers auf eine Kundenorganisation (DB-099). */
class TemporaryAccess extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'user_id', 'invited_by', 'purpose', 'expires_at', 'revoked_at', 'revoked_by', 'revoke_reason', 'ended_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** active | expired | revoked */
    public function state(): string
    {
        return $this->revoked_at !== null ? 'revoked' : ($this->expires_at->isPast() ? 'expired' : 'active');
    }
}

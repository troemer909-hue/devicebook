<?php

namespace App\Models;

use App\Enums\SupportAccessStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Anfrage und Freigabe eines zeitlich begrenzten, lesenden Support-Zugriffs auf einen Mandanten (Konzept 5.3). */
class SupportAccessGrant extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id', 'requested_by_user_id', 'requested_by_name', 'decided_by_user_id', 'reason', 'ticket', 'status',
        'duration_minutes', 'requested_at', 'decided_at', 'expires_at', 'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => SupportAccessStatus::class,
            'requested_at' => 'datetime',
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    /** Freigegeben und noch nicht abgelaufen. Maßgeblich ist immer die aktuelle Zeit, nicht nur der gespeicherte Status. */
    public function isActive(): bool
    {
        return $this->status === SupportAccessStatus::Approved && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    /** Status für die Anzeige: ein freigegebener, aber abgelaufener Zugriff gilt als abgelaufen. */
    public function effectiveStatus(): SupportAccessStatus
    {
        if ($this->status === SupportAccessStatus::Approved && ! $this->isActive()) {
            return SupportAccessStatus::Expired;
        }

        return $this->status;
    }
}

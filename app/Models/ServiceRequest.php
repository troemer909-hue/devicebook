<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Serviceanfrage (Konzept 12). Statuswechsel nur über den ServiceRequestManager; Verlauf in service_status_changes. */
class ServiceRequest extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id', 'organization_id', 'device_id', 'number', 'title', 'description', 'priority', 'status', 'assignee_id', 'requested_by', 'requested_by_name',
        'review_requested_by', 'reopened_from_id', 'reopen_reason', 'closed_at', 'content_language',
    ];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'number' => 'integer'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ServiceMessage::class)->orderBy('created_at')->orderBy('id');
    }

    public function statusChanges(): HasMany
    {
        return $this->hasMany(ServiceStatusChange::class)->orderBy('occurred_at')->orderBy('id');
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class)->orderBy('performed_on')->orderBy('id');
    }

    public function reference(): string
    {
        return 'SR-'.str_pad((string) $this->number, 5, '0', STR_PAD_LEFT);
    }
}

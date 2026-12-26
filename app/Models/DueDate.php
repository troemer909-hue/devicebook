<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Gespeicherter Fristenstatus eines Plans oder Messmittels. Wird vom Dienst DueDateStore geschrieben, nie von Hand. */
class DueDate extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'subject_type', 'subject_id', 'kind', 'due_on', 'due_counter', 'days_remaining', 'status', 'reason', 'timezone', 'evaluated_at', 'status_since'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'due_counter' => 'float', 'days_remaining' => 'integer', 'evaluated_at' => 'datetime', 'status_since' => 'datetime'];
    }
}

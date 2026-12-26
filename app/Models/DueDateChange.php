<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Statuswechsel einer Frist (angehängt, nie geändert). */
class DueDateChange extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'subject_type', 'subject_id', 'kind', 'from_status', 'to_status', 'due_on', 'occurred_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date:Y-m-d', 'occurred_at' => 'datetime'];
    }
}

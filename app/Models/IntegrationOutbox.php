<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Ausgehende Rückmeldung mit Wiederholung. */
class IntegrationOutbox extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'integration_outbox';

    protected $fillable = ['tenant_id', 'provider', 'kind', 'dedupe_key', 'payload', 'status', 'attempts', 'next_attempt_at', 'error', 'sent_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'next_attempt_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}

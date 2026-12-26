<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Protokoll der Aufrufe an Fremdsysteme, ohne Inhalte. */
class IntegrationLog extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'integration_log';

    protected $fillable = ['tenant_id', 'provider', 'operation', 'status', 'attempts', 'http_status', 'error'];
}

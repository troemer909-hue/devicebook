<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Nachricht im Vorgang mit Sichtbarkeit „customer“ oder „internal“ (Konzept 12.1). */
class ServiceMessage extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'service_request_id', 'visibility', 'body', 'author_id', 'author_name', 'content_language'];
}

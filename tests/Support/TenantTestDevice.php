<?php

namespace Tests\Support;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Testmodell für die Basisschicht (Tabelle wird im Test angelegt). */
class TenantTestDevice extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    public $timestamps = false;

    protected $table = 'tenant_test_devices';

    protected $guarded = [];
}

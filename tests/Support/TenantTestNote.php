<?php

namespace Tests\Support;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\HasVisibility;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Testmodell mit Sichtbarkeitsstufe (Tabelle wird im Test angelegt). */
class TenantTestNote extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids, HasVisibility;

    public $timestamps = false;

    protected $table = 'tenant_test_notes';

    protected $guarded = [];
}

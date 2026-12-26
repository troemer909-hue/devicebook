<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Installationsnachweis eines Geräts (Datum, Ausführende, Notizen); Nachweisdokumente sind verknüpft und versioniert. */
class Installation extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'installed_on', 'performed_by', 'notes', 'content_language', 'created_by'];

    protected function casts(): array
    {
        return ['installed_on' => 'date:Y-m-d'];
    }
}

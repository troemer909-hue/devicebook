<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Abteilung an einem Standort. */
class Department extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    protected $table = 'departments';

    protected $fillable = ['tenant_id', 'organization_id', 'site_id', 'name'];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}

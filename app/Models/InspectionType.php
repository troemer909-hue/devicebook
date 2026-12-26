<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Prüfart des Servicebetriebs. */
class InspectionType extends Model
{
    use BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = ['tenant_id', 'name', 'description'];
}

<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Checkliste zu einem Gerätetyp (optional modellspezifisch); der Inhalt steht in den Versionen (Konzept 10). */
class Checklist extends Model
{
    use BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    public const KINDS = ['maintenance', 'inspection', 'calibration', 'other'];

    protected $fillable = ['tenant_id', 'device_type_id', 'device_model_id', 'kind', 'name', 'description'];

    public function versions(): HasMany
    {
        return $this->hasMany(ChecklistVersion::class)->orderBy('version');
    }
}

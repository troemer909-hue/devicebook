<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Einsatz eines Messmittels bei einer Wartung oder Prüfung, mit der Feststellung, ob seine Kalibrierung am Einsatztag gültig war. */
class InstrumentUsage extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'measuring_instrument_id', 'calibration_id', 'usable_type', 'usable_id', 'used_on', 'calibration_valid', 'reason'];

    protected function casts(): array
    {
        return ['used_on' => 'date:Y-m-d', 'calibration_valid' => 'bool'];
    }
}

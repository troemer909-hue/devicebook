<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Messmittel des Servicebetriebs mit Kalibrierhistorie. Außer Betrieb genommene bleiben für die Nachweise erhalten. */
class MeasuringInstrument extends Model
{
    use BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = ['tenant_id', 'device_id', 'name', 'manufacturer', 'serial_number', 'inventory_number', 'calibration_interval_months', 'warn_days', 'retired_on', 'notes'];

    protected function casts(): array
    {
        return ['retired_on' => 'date:Y-m-d'];
    }

    public function calibrations(): HasMany
    {
        return $this->hasMany(Calibration::class)->orderByDesc('calibrated_on')->orderByDesc('created_at');
    }

    public function isRetired(): bool
    {
        return $this->retired_on !== null;
    }
}

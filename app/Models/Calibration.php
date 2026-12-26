<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Kalibrierung eines Messmittels: unveränderlicher Verlauf, eine Berichtigung ist ein neuer Eintrag. */
class Calibration extends Model
{
    use BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = ['tenant_id', 'measuring_instrument_id', 'calibrated_on', 'valid_until', 'result', 'certificate_number', 'laboratory', 'document_id', 'note', 'created_by'];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Eine Kalibrierung ist unveränderlich; eine Berichtigung ist ein neuer Eintrag.');
        });
        static::deleting(function () {
            throw new LogicException('Kalibrierungen werden nicht gelöscht.');
        });
    }

    protected function casts(): array
    {
        return ['calibrated_on' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d'];
    }
}

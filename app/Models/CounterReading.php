<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Zählerstand (z. B. Betriebsstunden) eines Geräts. Ein Verlauf, der nicht verändert wird: Berichtigungen sind neue, markierte Einträge. */
class CounterReading extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'counter_key', 'value', 'read_on', 'source', 'is_correction', 'note', 'content_language', 'created_by'];

    protected static function booted(): void
    {
        static::updating(function (self $r) {
            if (array_diff(array_keys($r->getDirty()), ['organization_id', 'updated_at']) !== []) {
                throw new LogicException('Ein Zählerstand ist unveränderlich; eine Berichtigung ist ein neuer Eintrag.');
            }
        });
        static::deleting(function () {
            throw new LogicException('Zählerstände werden nicht gelöscht.');
        });
    }

    protected function casts(): array
    {
        return ['value' => 'float', 'read_on' => 'date:Y-m-d', 'is_correction' => 'bool'];
    }
}

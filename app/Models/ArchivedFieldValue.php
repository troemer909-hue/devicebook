<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Archivierter Gerätewert eines entfernten oder nicht übernehmbaren Feldes. Nur anfügbar: Archivwerte werden nie geändert oder gelöscht. */
class ArchivedFieldValue extends Model
{
    use BelongsToTenant, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['device_id', 'run_id', 'from_version_id', 'to_version_id', 'field_key', 'label', 'field_type', 'reason', 'value'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Archivierte Werte sind unveränderlich.'));
        static::deleting(fn () => throw new LogicException('Archivierte Werte werden nicht gelöscht.'));
    }

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}

<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Gespeicherte Spaltenzuordnung, wiederverwendbar bei späteren Importen. */
class ImportTemplate extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'name', 'mapping', 'created_by'];

    protected function casts(): array
    {
        return ['mapping' => 'array'];
    }
}

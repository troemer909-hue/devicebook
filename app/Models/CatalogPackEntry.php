<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Zuordnung eines Paketeintrags zu seinem globalen Katalogdatensatz (Idempotenz des Paketimports, DB-046). */
class CatalogPackEntry extends Model
{
    use HasUuids;

    protected $fillable = ['pack_id', 'entity', 'entry_key', 'record_id', 'content_hash', 'pack_version'];
}

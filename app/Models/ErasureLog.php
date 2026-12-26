<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Nachweis einer Löschung (nur Zähler). Ohne Fremdschlüssel, damit er die gelöschten Daten überdauert; wird ohne Mandantenfilter nur von der Löschlogik geschrieben. */
class ErasureLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'erasure_log';

    protected $fillable = ['tenant_id', 'subject_type', 'subject_id', 'subject_name', 'summary', 'performed_by_name', 'performed_at'];

    protected function casts(): array
    {
        return ['summary' => 'array', 'performed_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Protokoll der Aufbewahrungsläufe (Betriebsdaten, nur Zähler). */
class RetentionLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'retention_log';

    protected $fillable = ['tenant_id', 'kind', 'deleted', 'blocked', 'ran_at'];

    protected function casts(): array
    {
        return ['ran_at' => 'datetime'];
    }
}

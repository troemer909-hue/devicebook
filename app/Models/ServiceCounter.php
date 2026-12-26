<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Zähler der laufenden Nummer von Serviceanfragen je Mandant. */
class ServiceCounter extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'tenant_id';

    protected $keyType = 'string';

    protected $fillable = ['tenant_id', 'last_number'];
}

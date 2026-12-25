<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Index-Zeile eines filter- oder durchsuchbaren Gerätefelds (ADR 0001). */
class DeviceFieldIndex extends Model
{
    use BelongsToTenant;

    protected $table = 'device_field_index';

    public $timestamps = false;

    protected $fillable = ['device_id', 'tenant_id', 'field_id', 'v_str', 'v_num', 'v_date'];
}

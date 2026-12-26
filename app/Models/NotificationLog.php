<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class NotificationLog extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'notification_log';

    protected $fillable = ['tenant_id', 'user_id', 'dedupe_key', 'channel', 'status'];
}

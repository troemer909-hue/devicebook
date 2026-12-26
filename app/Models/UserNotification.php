<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** In-App-Benachrichtigung (DB-088). Eigener Klassenname, weil `Notification` in Laravel bereits vergeben ist. */
class UserNotification extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'notifications';

    protected $fillable = ['tenant_id', 'user_id', 'event', 'category', 'dedupe_key', 'params', 'link', 'read_at'];

    protected function casts(): array
    {
        return ['params' => 'array', 'read_at' => 'datetime'];
    }
}

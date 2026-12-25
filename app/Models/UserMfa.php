<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Zweiter Faktor eines Benutzers (Zugriff nur über MfaService). */
class UserMfa extends Model
{
    protected $table = 'user_mfa';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'confirmed_at' => 'datetime', 'last_used_step' => 'integer'];
    }
}

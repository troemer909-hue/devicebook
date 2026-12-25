<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Zeile der Tabelle sessions (Datenbank-Sitzungen); dient zum Beenden fremder Sitzungen. */
class UserSession extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'sessions';

    protected $keyType = 'string';

    protected $guarded = [];
}

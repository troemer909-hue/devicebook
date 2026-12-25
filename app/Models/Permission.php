<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Eintrag des Berechtigungskatalogs (Spiegel der Modul-Manifeste). */
class Permission extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'module'];
}

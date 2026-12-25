<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Zuordnung Benutzer ↔ Rolle (kein eigener Mandantenbezug, Zugriff nur über User und Role). */
class UserRole extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'user_roles';

    protected $guarded = [];
}

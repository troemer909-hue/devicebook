<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Zuordnung Benutzer ↔ Kundenorganisation (hat keine eigene tenant_id, Zugriff nur über User). */
class UserOrganization extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'user_organizations';

    protected $guarded = [];
}

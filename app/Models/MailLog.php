<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** Versandprotokoll einer E-Mail (ohne Adresse und Inhalt). */
class MailLog extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $fillable = ['template', 'user_id', 'locale', 'status', 'error'];
}

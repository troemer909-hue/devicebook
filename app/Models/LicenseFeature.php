<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Freigeschaltetes Modul einer Lizenz (nur über die Lizenz erreichbar, hat selbst keine Mandantenspalte). */
class LicenseFeature extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['license_id', 'feature'];

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }
}

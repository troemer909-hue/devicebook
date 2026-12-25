<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Etikettenauftrag: Auswahl von Geräten, Layout und das erzeugte PDF (zeitlich begrenzt abrufbar). */
class LabelBatch extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'created_by', 'created_by_name', 'layout', 'mode', 'options', 'device_ids', 'status', 'total', 'printed', 'skipped', 'error', 'file_path', 'file_size', 'expires_at'];

    protected function casts(): array
    {
        return ['options' => 'array', 'device_ids' => 'array', 'skipped' => 'array', 'expires_at' => 'datetime'];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}

<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Ein CSV-Export (Gerätelisten); die Datei ist zeitlich begrenzt abrufbar. */
class ExportRun extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'created_by', 'created_by_name', 'kind', 'columns', 'filters', 'status', 'total', 'file_path', 'file_size', 'expires_at', 'error'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['columns' => 'array', 'filters' => 'array', 'expires_at' => 'datetime'];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}

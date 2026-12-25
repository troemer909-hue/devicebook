<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Ein CSV-Import von Geräten für einen Kunden und einen Gerätetyp (Konzept 7.9). */
class ImportRun extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = [
        'tenant_id', 'organization_id', 'device_type_id', 'created_by', 'original_name', 'file_path', 'source_encoding', 'delimiter', 'columns', 'sample', 'mapping', 'status', 'last_mode',
        'total_rows', 'processed', 'created_count', 'failed_count', 'error_sample', 'report_path', 'error',
    ];

    protected $hidden = ['file_path', 'report_path'];

    protected function casts(): array
    {
        return ['columns' => 'array', 'sample' => 'array', 'mapping' => 'array', 'error_sample' => 'array'];
    }
}

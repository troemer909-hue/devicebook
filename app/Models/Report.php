<?php

namespace App\Models;

use App\Tenancy\BelongsToOrganization;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Auftrag und Ergebnis der Protokollerzeugung. Das PDF selbst liegt als Dokumentversion vor und wird nie überschrieben. */
class Report extends Model
{
    use BelongsToOrganization, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'organization_id', 'device_id', 'report_type', 'subject_id', 'locale', 'visibility', 'status', 'input_hash', 'pdf_sha256', 'document_id', 'document_version_id', 'error', 'created_by'];
}

<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TranslationUsage extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'translation_usage';

    protected $fillable = ['tenant_id', 'month', 'chars', 'requests', 'failures'];
}

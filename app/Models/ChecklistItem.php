<?php

namespace App\Models;

use App\Concerns\HasContentLanguage;
use App\Enums\ChecklistItemType;
use App\Enums\ReleaseStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Punkt einer Checklistenversion; nur in einem Entwurf anleg-, änder- und löschbar. */
class ChecklistItem extends Model
{
    use BelongsToTenant, HasContentLanguage, HasUuids;

    public const FIELDS = ['key', 'type', 'label', 'help_text', 'required', 'unit', 'target_nominal', 'target_min', 'target_max', 'source_kind', 'source_text'];

    protected $fillable = ['tenant_id', 'checklist_version_id', 'sort_order', ...self::FIELDS];

    protected static function booted(): void
    {
        $guard = function (self $i) {
            $status = ChecklistVersion::query()->whereKey($i->checklist_version_id)->value('status'); // liefert dank Cast die Enum
            if ($status !== ReleaseStatus::Draft) {
                throw new LogicException('Die Punkte einer freigegebenen Checklistenversion sind unveränderlich.');
            }
        };
        static::creating($guard);
        static::updating($guard);
        static::deleting($guard);
    }

    protected function casts(): array
    {
        return ['type' => ChecklistItemType::class, 'required' => 'bool', 'target_nominal' => 'float', 'target_min' => 'float', 'target_max' => 'float'];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ChecklistVersion::class, 'checklist_version_id');
    }
}

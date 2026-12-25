<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Enums\IntervalType;
use App\Enums\ReleaseStatus;
use App\Tenancy\BelongsToTenantOrGlobal;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/** Version einer Fristenregel. Nach der Freigabe unveränderlich; Änderungen erzeugen eine neue Version (Konzept 6.3). */
class DeadlineRuleVersion extends Model
{
    use BelongsToTenantOrGlobal, HasContentLanguage, HasUuids, LogsChanges, SoftDeletes;

    public const RULE_FIELDS = [
        'interval_type', 'time_value', 'time_unit', 'counter_field_key', 'counter_interval', 'reference', 'tolerance_value', 'tolerance_unit', 'tolerance_source',
        'warn_days', 'warn_counter', 'source_kind', 'source_text', 'country', 'notes',
    ];

    protected $fillable = ['tenant_id', 'deadline_requirement_id', 'version', ...self::RULE_FIELDS];

    protected static function booted(): void
    {
        static::updating(function (self $v) {
            if ($v->getOriginal('status') === ReleaseStatus::Draft->value || $v->getOriginal('status') === ReleaseStatus::Draft) {
                return;
            }
            if (array_diff(array_keys($v->getDirty()), ['status', 'withdrawn_at', 'updated_at']) !== []) {
                throw new LogicException('Eine freigegebene Regelversion ist unveränderlich.');
            }
        });
        static::deleting(function (self $v) {
            if ($v->status !== ReleaseStatus::Draft) {
                throw new LogicException('Nur ein Entwurf kann gelöscht werden.');
            }
        });
    }

    protected function casts(): array
    {
        return ['status' => ReleaseStatus::class, 'interval_type' => IntervalType::class, 'approved_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function requirement(): BelongsTo
    {
        return $this->belongsTo(DeadlineRequirement::class, 'deadline_requirement_id');
    }

    public function isDraft(): bool
    {
        return $this->status === ReleaseStatus::Draft;
    }

    public function isGlobal(): bool
    {
        return $this->tenant_id === null;
    }
}

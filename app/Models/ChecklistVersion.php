<?php

namespace App\Models;

use App\Audit\LogsChanges;
use App\Concerns\HasContentLanguage;
use App\Enums\ReleaseStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Version einer Checkliste. Nach der Freigabe unveränderlich (auch die Punkte); Änderungen erzeugen eine neue Version.
 * Durchführungen referenzieren genau eine freigegebene Version (isUsable).
 */
class ChecklistVersion extends Model
{
    use BelongsToTenant, HasContentLanguage, HasUuids, LogsChanges;

    protected $fillable = ['tenant_id', 'checklist_id', 'version', 'notes'];

    protected static function booted(): void
    {
        static::updating(function (self $v) {
            if ($v->getOriginal('status') === ReleaseStatus::Draft->value || $v->getOriginal('status') === ReleaseStatus::Draft) {
                return;
            }
            if (array_diff(array_keys($v->getDirty()), ['status', 'withdrawn_at', 'updated_at']) !== []) {
                throw new LogicException('Eine freigegebene Checklistenversion ist unveränderlich.');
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
        return ['status' => ReleaseStatus::class, 'approved_at' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(Checklist::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ChecklistItem::class)->orderBy('sort_order');
    }

    public function isDraft(): bool
    {
        return $this->status === ReleaseStatus::Draft;
    }

    /** Nur freigegebene Versionen dürfen durchgeführt werden. */
    public function isUsable(): bool
    {
        return $this->status === ReleaseStatus::Approved;
    }
}

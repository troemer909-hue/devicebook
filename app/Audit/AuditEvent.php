<?php

namespace App\Audit;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Unveränderlicher Protokolleintrag. Anlegen nur über AuditLogger. */
class AuditEvent extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'audit_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['properties' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new AuditScope);
        static::updating(fn () => throw new LogicException('Audit-Einträge sind unveränderlich.'));
        static::deleting(fn () => throw new LogicException('Audit-Einträge können nicht gelöscht werden.'));
    }

    public function newEloquentBuilder($query): AppendOnlyBuilder
    {
        return new AppendOnlyBuilder($query);
    }

    public function label(): string
    {
        $type = AuditEventType::tryFrom($this->event);

        return $type?->label() ?? $this->event;
    }
}

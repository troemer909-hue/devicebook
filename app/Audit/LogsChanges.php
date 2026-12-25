<?php

namespace App\Audit;

/**
 * Änderungsprotokoll für Modelle: protokolliert Anlegen, Ändern und Löschen mit alten und neuen Werten.
 * Ausgeschlossen: Zeitstempel, versteckte Felder und $auditExclude.
 */
trait LogsChanges
{
    public static function bootLogsChanges(): void
    {
        static::created(fn ($m) => app(AuditLogger::class)->record(AuditEventType::ModelCreated, $m, ['new' => $m->auditValues($m->getAttributes())]));

        static::updated(function ($m) {
            $changes = $m->auditValues($m->getChanges());
            if ($changes === []) {
                return;
            }
            $old = array_intersect_key($m->getOriginal(), $changes);
            app(AuditLogger::class)->record(AuditEventType::ModelUpdated, $m, ['old' => $old, 'new' => $changes]);
        });

        static::deleted(fn ($m) => app(AuditLogger::class)->record(AuditEventType::ModelDeleted, $m));
    }

    /** @param  array<string, mixed>  $attributes */
    public function auditValues(array $attributes): array
    {
        $exclude = array_merge(['created_at', 'updated_at', 'deleted_at'], $this->getHidden(), $this->auditExclude ?? []);

        return array_diff_key($attributes, array_flip($exclude));
    }
}

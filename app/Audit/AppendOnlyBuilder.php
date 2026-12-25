<?php

namespace App\Audit;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/** Eloquent-Builder ohne Änderungs- und Löschpfade. Einzige Ausnahme: purgeExpired() für die Aufbewahrungsfrist. */
class AppendOnlyBuilder extends Builder
{
    public function update(array $values)
    {
        throw new LogicException('Audit-Einträge sind unveränderlich.');
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new LogicException('Audit-Einträge sind unveränderlich.');
    }

    public function increment($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Audit-Einträge sind unveränderlich.');
    }

    public function decrement($column, $amount = 1, array $extra = [])
    {
        throw new LogicException('Audit-Einträge sind unveränderlich.');
    }

    public function delete()
    {
        throw new LogicException('Audit-Einträge können nicht gelöscht werden.');
    }

    public function forceDelete()
    {
        throw new LogicException('Audit-Einträge können nicht gelöscht werden.');
    }

    /** Nur für audit:purge (Aufbewahrungsfrist). Löscht ausschließlich Einträge vor dem Stichtag. */
    public function purgeExpired(\DateTimeInterface $before): int
    {
        return $this->toBase()->where('created_at', '<', $before)->delete();
    }
}

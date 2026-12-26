<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

/**
 * Löscht Zeilen samt aller abhängigen Zeilen entlang der Fremdschlüssel (Löschkonzept, DB-101).
 * Fremdschlüssel mit „cascade“ und „set null“ erledigt die Datenbank; bei „restrict“ und „no action“
 * werden die abhängigen Zeilen zuerst gelöscht (rekursiv, Blätter zuerst). Das Änderungsprotokoll hat keine
 * Fremdschlüssel und bleibt unberührt (nur anfügbar). Rohabfragen liegen bewusst in app/Tenancy (ADR 0002).
 * Der Aufruf gehört in eine Transaktion; ein Fehler bricht alles ab.
 */
class RowEraser
{
    private const MAX_DEPTH = 12;

    /** @var array<string, list<array{0: string, 1: string}>>|null foreign_table => [[table, column], ...] nur für restrict/no action */
    private ?array $blocking = null;

    /** @param  list<callable(string, list<string|int>): void>  $beforeDelete Haken vor dem Löschen einer Tabelle (Dateien entfernen); Aufruf mit Tabelle und Schlüsseln */
    public function __construct(private array $beforeDelete = []) {}

    /**
     * @param  list<string|int>  $values
     * @return array<string, int> gelöschte Zeilen je Tabelle
     */
    public function eraseWhere(string $table, string $column, array $values): array
    {
        $counts = [];
        $this->cascade($table, $column, $values, $counts, 0);

        return $counts;
    }

    /** @param  array<string, int>  $counts */
    private function cascade(string $table, string $column, array $values, array &$counts, int $depth): void
    {
        if ($values === []) {
            return;
        }
        if ($depth > self::MAX_DEPTH) {
            throw new LogicException("Löschkette zu tief bei $table");
        }
        $hasId = Schema::hasColumn($table, 'id');
        foreach (array_chunk($values, 500) as $chunk) {
            $ids = $hasId ? DB::table($table)->whereIn($column, $chunk)->pluck('id')->all() : [];
            if ($hasId && $ids === []) {
                continue;
            }
            if ($hasId) {
                foreach ($this->blocking()[$table] ?? [] as [$childTable, $childColumn]) {
                    $this->cascade($childTable, $childColumn, $ids, $counts, $depth + 1);
                }
                foreach ($this->beforeDelete as $hook) {
                    $hook($table, $ids);
                }
            }
            $n = DB::table($table)->whereIn($column, $chunk)->delete();
            $counts[$table] = ($counts[$table] ?? 0) + $n;
        }
    }

    /** @return array<string, list<array{0: string, 1: string}>> */
    private function blocking(): array
    {
        if ($this->blocking !== null) {
            return $this->blocking;
        }
        $map = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $fk) {
                $action = strtolower((string) ($fk['on_delete'] ?? 'no action'));
                if (in_array($action, ['restrict', 'no action'], true) && count($fk['columns']) === 1) {
                    $map[$fk['foreign_table']][] = [$table, $fk['columns'][0]];
                }
            }
        }

        return $this->blocking = $map;
    }
}

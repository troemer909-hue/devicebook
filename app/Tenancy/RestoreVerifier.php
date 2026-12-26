<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prüft eine wiederhergestellte Datenbank samt Dateiablage (DB-106): vollständiges Schema (alle Migrationen eingespielt),
 * Zeilenzahlen je Tabelle und ob jede Dokumentversion ihre Datei hat. Läuft über eine benannte Verbindung, nie über die Produktion.
 * Liegt in app/Tenancy, weil es bewusst mandantenübergreifend und ohne Scopes zählt.
 */
class RestoreVerifier
{
    /** @return array{ok: bool, tables: array<string,int>, missing_migrations: list<string>, missing_files: list<string>, files_checked: int} */
    public function verify(string $connection, string $filesDir): array
    {
        $db = DB::connection($connection);
        $schema = Schema::connection($connection);
        $expected = collect(glob(database_path('migrations/*.php')) ?: [])->map(fn ($f) => basename($f, '.php'))->sort()->values();
        $applied = $schema->hasTable('migrations') ? $db->table('migrations')->pluck('migration') : collect();
        $missingMigrations = $expected->diff($applied)->values()->all();

        $tables = [];
        foreach ($schema->getTableListing(schemaQualified: false) as $table) {
            $tables[$table] = $db->table($table)->count();
        }

        $missingFiles = [];
        $checked = 0;
        if (isset($tables['document_versions'])) {
            foreach ($db->table('document_versions')->pluck('storage_path') as $path) {
                $checked++;
                if (! is_file(rtrim($filesDir, '/').'/'.$path) && ! is_file(rtrim($filesDir, '/').'/private/'.$path)) {
                    $missingFiles[] = $path;
                }
            }
        }

        return ['ok' => $missingMigrations === [] && $missingFiles === [], 'tables' => $tables, 'missing_migrations' => $missingMigrations, 'missing_files' => $missingFiles, 'files_checked' => $checked];
    }
}

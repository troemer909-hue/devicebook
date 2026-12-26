<?php

namespace App\Console\Commands;

use App\Tenancy\RestoreVerifier;
use Illuminate\Console\Command;

/** Prüft eine wiederhergestellte Testdatenbank und Dateiablage (DB-106). Exitcode 1 bei Abweichung. */
class RestoreVerify extends Command
{
    protected $signature = 'restore:verify {--connection= : Name der Datenbankverbindung der Testdatenbank} {--files= : Verzeichnis der wiederhergestellten Dateiablage}';

    protected $description = 'Wiederhergestellte Datenbank und Dateien auf Vollständigkeit prüfen';

    public function handle(RestoreVerifier $verifier): int
    {
        $connection = (string) $this->option('connection');
        $files = (string) $this->option('files');
        if ($connection === '' || $files === '') {
            $this->error('--connection und --files sind Pflicht.');

            return self::INVALID;
        }
        if ($connection === config('database.default') && ! app()->runningUnitTests()) {
            $this->error('Die Standardverbindung ist die produktive; bitte eine eigene Verbindung für die Testdatenbank angeben.');

            return self::INVALID;
        }
        $r = $verifier->verify($connection, $files);
        $this->line('Tabellen: '.count($r['tables']).', Zeilen gesamt: '.array_sum($r['tables']));
        $this->line('Dateien geprüft: '.$r['files_checked'].', fehlend: '.count($r['missing_files']));
        $this->line('Fehlende Migrationen: '.count($r['missing_migrations']));
        foreach (array_slice($r['missing_files'], 0, 20) as $m) {
            $this->warn("fehlt: $m");
        }

        return $r['ok'] ? self::SUCCESS : self::FAILURE;
    }
}

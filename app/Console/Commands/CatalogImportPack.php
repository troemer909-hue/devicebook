<?php

namespace App\Console\Commands;

use App\Catalog\Pack\PackImporter;
use Illuminate\Console\Command;

class CatalogImportPack extends Command
{
    protected $signature = 'catalog:import-pack {file : Pfad zur Paketdatei (JSON)} {--dry-run : nur prüfen, nichts speichern}';

    protected $description = 'Katalogpaket (z. B. Herstellerpaket) als Entwurf in den globalen Katalog importieren';

    public function handle(PackImporter $importer): int
    {
        $file = (string) $this->argument('file');
        if (! is_file($file)) {
            $this->error("Datei nicht gefunden: $file");

            return self::FAILURE;
        }
        $pack = json_decode((string) file_get_contents($file), true);
        if (! is_array($pack)) {
            $this->error('Die Datei ist kein gültiges JSON.');

            return self::FAILURE;
        }
        $report = $importer->import($pack, (bool) $this->option('dry-run'));
        foreach ($report->warnings as $w) {
            $this->warn($w);
        }
        foreach ($report->errors as $e) {
            $this->error($e);
        }
        $this->line(sprintf('%s: angelegt %d, aktualisiert %d, unverändert %d, gesperrt %d', $this->option('dry-run') ? 'Probelauf' : 'Import', ...array_values($report->counts)));

        return $report->ok() ? self::SUCCESS : self::FAILURE;
    }
}

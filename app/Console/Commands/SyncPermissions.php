<?php

namespace App\Console\Commands;

use App\Authorization\PermissionSync;
use Illuminate\Console\Command;

class SyncPermissions extends Command
{
    protected $signature = 'permissions:sync {--prune : Nicht mehr registrierte Berechtigungen aus dem Katalog löschen}';

    protected $description = 'Berechtigungskatalog und Standardrollen aus den Modul-Manifesten in die Datenbank übernehmen';

    public function handle(PermissionSync $sync): int
    {
        $r = $sync->handle((bool) $this->option('prune'));
        $this->info("Berechtigungen: {$r['permissions']}, Standardrollen: {$r['roles']}, entfernt: {$r['pruned']}");

        return self::SUCCESS;
    }
}

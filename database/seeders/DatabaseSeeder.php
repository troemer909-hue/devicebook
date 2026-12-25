<?php

namespace Database\Seeders;

use App\Authorization\PermissionSync;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Katalog und Standardrollen gehören in jede Umgebung
        app(PermissionSync::class)->handle();

        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}

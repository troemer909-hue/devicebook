<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('type_migration_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('device_type_id')->constrained('device_types')->restrictOnDelete();
            $table->foreignUuid('target_version_id')->constrained('device_type_versions')->restrictOnDelete();
            $table->string('mode', 10); // dry_run, execute
            $table->string('status', 10)->default('queued'); // queued, running, done, failed
            $table->json('device_ids')->nullable(); // Auswahl; leer = alle Geräte des Typs
            $table->uuid('initiated_by_user_id')->nullable();
            $table->string('initiated_by_name', 160)->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('migrated')->default(0);
            $table->unsignedInteger('incomplete')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->json('report')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'created_at']);
        });

        // Archiv entfernter oder nicht übernehmbarer Werte; wird nie geändert oder gelöscht
        Schema::create('archived_field_values', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('device_id')->index();
            $table->uuid('run_id')->index();
            $table->uuid('from_version_id');
            $table->uuid('to_version_id');
            $table->string('field_key', 80);
            $table->string('label', 160);
            $table->string('field_type', 20);
            $table->string('reason', 20); // removed, invalid
            $table->json('value');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archived_field_values');
        Schema::dropIfExists('type_migration_runs');
    }
};

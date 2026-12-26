<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Frei definierbare Prüfarten des Servicebetriebs (z. B. „Elektrische Sicherheit“, „Sichtprüfung“)
        Schema::create('inspection_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        // Mängel einer Prüfung; optional mit Folgeaufgabe
        Schema::create('findings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignUuid('maintenance_task_id')->constrained('maintenance_tasks')->restrictOnDelete();
            $table->foreignUuid('follow_up_task_id')->nullable()->constrained('maintenance_tasks')->nullOnDelete();
            $table->string('severity', 10); // minor | major | critical
            $table->text('description');
            $table->string('status', 10)->default('open'); // open | resolved
            $table->date('resolved_on')->nullable();
            $table->text('resolution')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->index(['device_id', 'status']);
        });

        // Fassungen des Prüfergebnisses: Fassung 1 entsteht beim Abschluss, jede Korrektur ist eine neue Fassung mit Begründung
        Schema::create('result_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('maintenance_task_id')->constrained('maintenance_tasks')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('result', 24);
            $table->json('results')->nullable();
            $table->json('measurements')->nullable();
            $table->json('findings')->nullable();
            $table->text('reason')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['maintenance_task_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_versions');
        Schema::dropIfExists('findings');
        Schema::dropIfExists('inspection_types');
    }
};

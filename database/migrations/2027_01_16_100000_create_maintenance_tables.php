<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignUuid('deadline_requirement_id')->constrained('deadline_requirements')->restrictOnDelete();
            $table->foreignUuid('checklist_id')->nullable()->constrained('checklists')->restrictOnDelete();
            $table->foreignUuid('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            // Individuelles Intervall dieses Geräts (überschreibt die Regel; Begründung ist Pflicht)
            $table->unsignedInteger('interval_time_value')->nullable();
            $table->string('interval_time_unit', 10)->nullable();
            $table->decimal('interval_counter', 14, 2)->nullable();
            $table->text('interval_reason')->nullable();
            $table->string('kind', 12)->default('maintenance'); // maintenance | inspection (getrennte Prüffrist: eigener Plan, eigene Regel)
            $table->uuid('inspection_type_id')->nullable();
            $table->boolean('active')->default(true);
            $table->date('last_done_on')->nullable();
            $table->decimal('last_done_counter', 14, 2)->nullable();
            $table->date('last_due_on')->nullable(); // Fälligkeitstermin der letzten Durchführung (feste Raster)
            $table->text('notes')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->unique(['device_id', 'deadline_requirement_id']);
        });

        Schema::create('maintenance_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignUuid('maintenance_plan_id')->nullable()->constrained('maintenance_plans')->restrictOnDelete(); // leer bei Folgeaufgaben aus Mängeln
            $table->string('kind', 12)->default('maintenance');
            $table->uuid('inspection_type_id')->nullable();
            $table->string('result', 24)->nullable(); // Prüfung: passed | passed_with_findings | failed
            $table->json('measurements')->nullable(); // Soll-/Istwerte mit Quelle
            $table->foreignUuid('rule_version_id')->nullable()->constrained('deadline_rule_versions')->restrictOnDelete();
            $table->foreignUuid('checklist_version_id')->nullable()->constrained('checklist_versions')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('status', 12)->default('open'); // open | done | cancelled
            $table->uuid('open_key')->nullable()->unique(); // = Plan, solange die Aufgabe offen ist: höchstens eine offene Aufgabe je Plan (idempotente Erzeugung)
            $table->date('due_on')->nullable();
            $table->decimal('due_counter', 14, 2)->nullable();
            $table->date('planned_for')->nullable(); // Termin: ändert die Frist nicht
            $table->text('planned_note')->nullable();
            $table->foreignUuid('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('completed_on')->nullable();
            $table->foreignUuid('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('counter_at_completion', 14, 2)->nullable();
            $table->json('results')->nullable();
            $table->boolean('has_deviations')->default(false);
            $table->text('note')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->index(['tenant_id', 'status', 'due_on']);
            $table->index(['device_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_tasks');
        Schema::dropIfExists('maintenance_plans');
    }
};

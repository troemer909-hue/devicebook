<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gespeicherter Fristenstatus je Wartungs-/Prüfplan und je Messmittel (getrennt vom Betriebsstatus, Konzept 7.4)
        Schema::create('due_dates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->uuid('device_id')->nullable()->index();
            $table->string('subject_type', 30); // maintenance_plan | instrument
            $table->uuid('subject_id');
            $table->string('kind', 20); // maintenance | inspection | calibration
            $table->date('due_on')->nullable();
            $table->decimal('due_counter', 14, 3)->nullable();
            $table->integer('days_remaining')->nullable();
            $table->string('status', 20); // ok | soon | overdue | not_assessable
            $table->string('reason', 30)->nullable();
            $table->string('timezone', 64);
            $table->timestamp('evaluated_at');
            $table->timestamp('status_since');
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id']);
            $table->index(['tenant_id', 'status']);
        });

        // Statuswechsel: Grundlage für Benachrichtigungen (DB-0xx); wird nur angehängt
        Schema::create('due_date_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->uuid('device_id')->nullable()->index();
            $table->string('subject_type', 30);
            $table->uuid('subject_id');
            $table->string('kind', 20);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->date('due_on')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('due_date_changes');
        Schema::dropIfExists('due_dates');
    }
};

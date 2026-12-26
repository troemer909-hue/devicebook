<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Installationsnachweise (Konzept 7.2): Nachweisdokumente hängen über document_links daran und sind im Dokumentenzentrum versioniert.
        Schema::create('installations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->date('installed_on');
            $table->string('performed_by', 160)->nullable(); // ausführende Firma bzw. Funktion, keine Privatperson erfassen
            $table->text('notes')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['device_id', 'installed_on']);
        });

        // Einweisungen: Teilnehmer und Einweiser sind personenbezogen (Löschkonzept: anonymisieren nach Frist oder auf Anforderung).
        Schema::create('trainings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->date('trained_on');
            $table->string('topic', 200);
            $table->string('trainer_name', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamp('anonymized_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['device_id', 'trained_on']);
        });

        Schema::create('training_participants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('training_id')->constrained('trainings')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('role', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_participants');
        Schema::dropIfExists('trainings');
        Schema::dropIfExists('installations');
    }
};

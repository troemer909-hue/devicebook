<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Verknüpfung von Wartungs-/Prüfaufgaben mit einem Service-Vorgang (DB-083/085)
        Schema::table('maintenance_tasks', function (Blueprint $table) {
            $table->uuid('service_request_id')->nullable()->index();
        });

        Schema::create('service_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->unsignedInteger('number'); // laufende Nummer je Mandant
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('priority', 10)->default('normal'); // low | normal | high | urgent (Gerät nicht nutzbar)
            $table->string('status', 20)->default('new');
            $table->foreignUuid('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requested_by_name', 200)->nullable();
            $table->foreignUuid('review_requested_by')->nullable()->constrained('users')->nullOnDelete(); // Vier-Augen-Prinzip: wer die Abschlussprüfung angestoßen hat
            $table->uuid('reopened_from_id')->nullable()->index();
            $table->text('reopen_reason')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
            $table->index(['device_id']);
        });

        // Laufende Nummer je Mandant: eigener Zähler, damit die Vergabe nicht vom Kundenbereich des Benutzers abhängt
        Schema::create('service_counters', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->primary()->constrained('tenants')->restrictOnDelete();
            $table->unsignedInteger('last_number')->default(0);
        });

        // Verlauf der Statuswechsel: angehängt, nie geändert
        Schema::create('service_status_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('service_request_id')->constrained('service_requests')->restrictOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('reason')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 200)->nullable();
            $table->timestamp('occurred_at');
            $table->index(['service_request_id', 'occurred_at']);
        });

        Schema::create('service_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('service_request_id')->constrained('service_requests')->restrictOnDelete();
            $table->string('visibility', 10)->default('customer'); // customer | internal
            $table->text('body');
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name', 200)->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->index(['service_request_id', 'created_at']);
        });

        Schema::create('service_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('service_request_id')->constrained('service_requests')->restrictOnDelete();
            $table->uuid('service_message_id')->nullable()->index();
            $table->uuid('document_id')->index(); // Datei liegt im Dokumentenzentrum (DB-081)
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('reported')->default(false); // Meldung unzulässiger Anhänge (DB-081): sperrt die Auslieferung
            $table->text('reported_reason')->nullable();
            $table->foreignUuid('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('work_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('service_request_id')->constrained('service_requests')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignUuid('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('performed_on');
            $table->text('work_done');
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_tasks', function (Blueprint $table) {
            $table->dropColumn('service_request_id');
        });
        foreach (['service_counters', 'work_orders', 'service_attachments', 'service_messages', 'service_status_changes', 'service_requests'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

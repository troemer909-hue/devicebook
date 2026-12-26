<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Konfiguration je Mandant und Anbieter (DB-097). Zugangsdaten stehen nie hier, nur in der Umgebung.
        Schema::create('integration_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('provider', 20);
            $table->boolean('enabled')->default(false);
            $table->string('last_status', 10)->nullable(); // ok | failed
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'provider']);
        });

        // Externe Kennungen an Datensätzen (z. B. Bizzify-Kontakt-ID an einer Kundenorganisation)
        Schema::create('external_references', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('system', 20);
            $table->string('entity_type', 20);
            $table->uuid('entity_id');
            $table->string('external_id', 100);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['system', 'entity_type', 'entity_id']);
            $table->unique(['tenant_id', 'system', 'entity_type', 'external_id'], 'external_refs_external_unique');
        });

        // Protokoll der Aufrufe: nie Inhalte, nur Vorgang, Ergebnis und gekürzte Fehlerart
        Schema::create('integration_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('provider', 20);
            $table->string('operation', 40);
            $table->string('status', 10); // ok | failed
            $table->unsignedSmallInteger('attempts')->default(1);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('error', 120)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'provider', 'created_at']);
        });

        // Importvorschläge (Bizzify → DeviceBook): nie automatisch angelegt, immer erst nach Bestätigung (DB-098)
        Schema::create('integration_suggestions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('provider', 20);
            $table->string('external_id', 100);
            $table->string('serial_number', 100)->nullable();
            $table->string('product_name', 200)->nullable();
            $table->string('contact_external_id', 100)->nullable();
            $table->date('sold_on')->nullable();
            $table->string('status', 10)->default('pending'); // pending | accepted | dismissed
            $table->uuid('device_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'provider', 'external_id']);
        });

        // Rückmeldungen (DeviceBook → Bizzify) mit Wiederholung
        Schema::create('integration_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('provider', 20);
            $table->string('kind', 30);
            $table->string('dedupe_key', 120);
            $table->json('payload');
            $table->string('status', 10)->default('pending'); // pending | sent | failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->string('error', 120)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'provider', 'dedupe_key']);
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        foreach (['integration_outbox', 'integration_suggestions', 'integration_log', 'external_references', 'integration_configs'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

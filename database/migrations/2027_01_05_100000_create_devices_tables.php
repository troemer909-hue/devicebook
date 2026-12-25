<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->uuid('id')->primary(); // unveränderlich (Konzept 7.1)
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('site_id')->nullable()->constrained('sites')->restrictOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained('site_rooms')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            // Katalogbezug: Typ, aufgenommene Typversion, Modell und aufgenommene Revision (Konzept 6.1/6.2)
            $table->foreignUuid('device_type_id')->constrained('device_types')->restrictOnDelete();
            $table->foreignUuid('device_type_version_id')->constrained('device_type_versions')->restrictOnDelete();
            $table->foreignUuid('device_model_id')->nullable()->constrained('device_models')->restrictOnDelete();
            $table->foreignUuid('model_revision_id')->nullable()->constrained('model_revisions')->restrictOnDelete();
            $table->foreignUuid('manufacturer_id')->nullable()->constrained('manufacturers')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('serial_number', 120)->nullable();
            $table->string('serial_normalized', 120)->nullable();
            $table->string('inventory_number', 80)->nullable();
            $table->date('purchased_on')->nullable();
            $table->date('commissioned_on')->nullable();
            $table->string('operating_status', 20)->default('active'); // Betriebsstatus; Fristenstatus ist getrennt (Konzept 7.4)
            $table->json('field_values')->nullable();
            $table->boolean('incomplete')->default(false);
            $table->date('decommissioned_on')->nullable();
            $table->text('decommission_reason')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->index(['tenant_id', 'organization_id']);
            $table->index(['tenant_id', 'site_id']);
            $table->index(['tenant_id', 'device_type_id']);
            $table->index(['tenant_id', 'operating_status']);
            $table->unique(['tenant_id', 'manufacturer_id', 'serial_normalized'], 'devices_serial_unique');
            $table->unique(['tenant_id', 'organization_id', 'inventory_number'], 'devices_inventory_unique');
        });

        Schema::create('device_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignUuid('site_id')->nullable()->constrained('sites')->restrictOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained('site_rooms')->restrictOnDelete();
            $table->foreignUuid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->timestamp('valid_from');
            $table->timestamp('valid_until')->nullable();
            $table->foreignUuid('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['device_id', 'valid_until']);
        });

        // Ereignisse des Betriebsstatus (DB-051 ergänzt Sperre und Freigabe)
        Schema::create('device_status_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->string('status', 20);
            $table->string('previous_status', 20)->nullable();
            $table->text('reason')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('user_name', 160)->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['device_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_status_events');
        Schema::dropIfExists('device_assignments');
        Schema::dropIfExists('devices');
    }
};

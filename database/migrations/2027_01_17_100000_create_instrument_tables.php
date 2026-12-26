<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Messmittel gehören dem Servicebetrieb (Mandant), nicht einem Kunden: sie werden bei vielen Kunden eingesetzt.
        Schema::create('measuring_instruments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('device_id')->nullable()->constrained('devices')->nullOnDelete(); // optional: das Messmittel steht auch als Gerät in einer Geräteakte
            $table->string('name', 160);
            $table->string('manufacturer', 160)->nullable();
            $table->string('serial_number', 120)->nullable();
            $table->string('inventory_number', 120)->nullable();
            $table->unsignedInteger('calibration_interval_months')->default(12);
            $table->unsignedSmallInteger('warn_days')->default(30);
            $table->date('retired_on')->nullable();
            $table->text('notes')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->index(['tenant_id', 'retired_on']);
        });

        Schema::create('calibrations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('measuring_instrument_id')->constrained('measuring_instruments')->restrictOnDelete();
            $table->date('calibrated_on');
            $table->date('valid_until');
            $table->string('result', 12); // passed | adjusted | failed
            $table->string('certificate_number', 120)->nullable();
            $table->string('laboratory', 160)->nullable();
            $table->foreignUuid('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->text('note')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['measuring_instrument_id', 'calibrated_on']);
        });

        // Einsatz eines Messmittels bei einer Durchführung (Wartung; Prüfung folgt mit DB-069). Hält fest, ob die Kalibrierung am Einsatztag gültig war.
        Schema::create('instrument_usages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('measuring_instrument_id')->constrained('measuring_instruments')->restrictOnDelete();
            $table->foreignUuid('calibration_id')->nullable()->constrained('calibrations')->nullOnDelete();
            $table->string('usable_type', 30);
            $table->uuid('usable_id');
            $table->date('used_on');
            $table->boolean('calibration_valid');
            $table->string('reason', 20)->nullable(); // expired | failed | none
            $table->timestamps();
            $table->index(['usable_type', 'usable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instrument_usages');
        Schema::dropIfExists('calibrations');
        Schema::dropIfExists('measuring_instruments');
    }
};

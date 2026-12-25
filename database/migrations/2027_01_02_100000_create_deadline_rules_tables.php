<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fristenanforderung (z. B. „Jährliche Wartung“) zu einem Gerätetyp, optional eingeschränkt auf ein Modell
        Schema::create('deadline_requirements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->uuid('derived_from_id')->nullable()->index();
            $table->foreignUuid('device_type_id')->constrained('device_types')->restrictOnDelete();
            $table->uuid('device_model_id')->nullable()->index();
            $table->string('kind', 20); // maintenance, inspection, calibration, warranty, other
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'device_type_id']);
        });

        Schema::create('deadline_rule_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('deadline_requirement_id')->constrained('deadline_requirements')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft');
            $table->string('interval_type', 20); // time, counter, whichever_first
            $table->unsignedInteger('time_value')->nullable();
            $table->string('time_unit', 10)->nullable(); // days, months, years
            $table->string('counter_field_key', 80)->nullable();
            $table->unsignedBigInteger('counter_interval')->nullable();
            $table->string('reference', 20)->default('last_done'); // last_done, fixed_grid, commissioning
            $table->unsignedInteger('tolerance_value')->nullable();
            $table->string('tolerance_unit', 10)->nullable(); // days, months
            $table->string('tolerance_source', 255)->nullable();
            $table->unsignedInteger('warn_days')->default(30);
            $table->unsignedBigInteger('warn_counter')->nullable();
            $table->string('source_kind', 20); // manufacturer, contract, standard, internal
            $table->string('source_text', 255);
            $table->string('country', 2)->default('DE');
            $table->text('notes')->nullable();
            $table->uuid('approved_by_user_id')->nullable();
            $table->string('approved_by_name', 160)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['deadline_requirement_id', 'version'], 'drv_requirement_version');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deadline_rule_versions');
        Schema::dropIfExists('deadline_requirements');
    }
};

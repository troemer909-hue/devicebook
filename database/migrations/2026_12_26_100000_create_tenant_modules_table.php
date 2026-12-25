<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Betriebsart: Serviceorganisation (verwaltet Kunden) oder Eigenbetrieb (betreibt die Geräte selbst)
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('operating_mode', 20)->default('service')->after('status');
        });

        Schema::create('tenant_modules', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('module', 60);
            $table->timestamp('enabled_at');
            $table->uuid('enabled_by')->nullable();
            $table->primary(['tenant_id', 'module']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_modules');
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('operating_mode'));
    }
};

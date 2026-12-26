<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vertragsende eines Kunden: ab ended_at nur noch Lesen und Export, nach erase_after ist die Löschung möglich (nie automatisch)
        Schema::table('organizations', function (Blueprint $table) {
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('erase_after')->nullable();
        });

        // Nachweis über Löschungen: bewusst ohne Fremdschlüssel, damit er die gelöschten Daten überdauert; enthält nur Zähler, keine Inhalte
        Schema::create('erasure_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->index();
            $table->string('subject_type', 30);
            $table->uuid('subject_id');
            $table->string('subject_name', 200)->nullable();
            $table->json('summary');
            $table->string('performed_by_name', 160)->nullable();
            $table->timestamp('performed_at');
        });

        // Läufe der Aufbewahrungsjobs (Betriebsdaten)
        Schema::create('retention_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->index();
            $table->string('kind', 40);
            $table->unsignedInteger('deleted');
            $table->unsignedInteger('blocked')->default(0);
            $table->timestamp('ran_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_log');
        Schema::dropIfExists('erasure_log');
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['ended_at', 'erase_after']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Auftrag zur Erzeugung eines PDF-Protokolls (DB-073); das Ergebnis liegt als Dokumentversion im Dokumentenzentrum
        Schema::create('reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->string('report_type', 40);
            $table->uuid('subject_id');
            $table->string('locale', 2);
            $table->string('visibility', 20)->default('internal');
            $table->string('status', 12)->default('queued'); // queued | done | failed
            $table->string('input_hash', 64)->nullable(); // SHA-256 des kanonischen Eingabedokuments: gleiche Eingabe, gleiches Protokoll
            $table->string('pdf_sha256', 64)->nullable();
            $table->uuid('document_id')->nullable();
            $table->uuid('document_version_id')->nullable();
            $table->string('error', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['report_type', 'subject_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('title', 200);
            $table->string('document_type', 30);
            $table->string('visibility', 20)->default('internal');
            $table->string('content_language', 5)->nullable();
            $table->uuid('current_version_id')->nullable(); // jüngste freigegebene (saubere) Fassung
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'organization_id']);
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('document_id')->constrained('documents')->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->string('original_name', 255);
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64);
            $table->string('storage_path', 255)->nullable(); // null, wenn die Datei wegen Befund entfernt wurde
            $table->string('scan_status', 12)->default('pending'); // pending | clean | infected | error
            $table->string('scan_detail', 200)->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('uploaded_by_name', 160)->nullable();
            $table->timestamps();
            $table->unique(['document_id', 'version_no']);
            $table->index(['tenant_id', 'scan_status']);
        });

        Schema::create('document_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('document_id')->constrained('documents')->restrictOnDelete();
            $table->string('linkable_type', 30); // device (weitere folgen: Fall, Prüfung, Vertrag)
            $table->uuid('linkable_id');
            $table->timestamps();
            $table->unique(['document_id', 'linkable_type', 'linkable_id']);
            $table->index(['linkable_type', 'linkable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_links');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('documents');
    }
};

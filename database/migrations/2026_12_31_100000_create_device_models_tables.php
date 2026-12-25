<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_models', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->uuid('derived_from_id')->nullable()->index();
            $table->foreignUuid('manufacturer_id')->constrained('manufacturers')->restrictOnDelete();
            $table->uuid('brand_id')->nullable()->index();
            $table->foreignUuid('device_type_id')->constrained('device_types')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('article_number', 80)->nullable();
            $table->text('description')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'manufacturer_id', 'name']);
        });

        Schema::create('model_variants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('device_model_id')->constrained('device_models')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('article_number', 80)->nullable();
            $table->text('notes')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('model_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('device_model_id')->constrained('device_models')->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('status', 20)->default('draft');
            $table->uuid('device_type_version_id')->nullable()->index();
            // Geltungsbereich: Zeitraum der Herstellung und/oder Seriennummernbereich
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('serial_from', 80)->nullable();
            $table->string('serial_to', 80)->nullable();
            $table->text('scope_note')->nullable();
            $table->json('technical_data')->nullable();
            $table->json('template_ids')->nullable();
            $table->string('source', 255)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('approved_by_user_id')->nullable();
            $table->string('approved_by_name', 160)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['device_model_id', 'revision']);
        });

        Schema::create('model_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('model_revision_id')->constrained('model_revisions')->restrictOnDelete();
            $table->string('kind', 30)->default('other');
            $table->string('title', 200);
            $table->string('reference', 255)->nullable(); // Fundstelle/Quelle (Dokumentenablage folgt in Alpha 3)
            $table->uuid('document_id')->nullable();
            $table->string('language', 2)->nullable();
            $table->string('version_label', 60)->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_documents');
        Schema::dropIfExists('model_revisions');
        Schema::dropIfExists('model_variants');
        Schema::dropIfExists('device_models');
    }
};

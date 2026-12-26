<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checklists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('device_type_id')->constrained('device_types')->restrictOnDelete();
            $table->foreignUuid('device_model_id')->nullable()->constrained('device_models')->restrictOnDelete();
            $table->string('kind', 20); // maintenance | inspection | calibration | other
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->index(['tenant_id', 'device_type_id']);
        });

        Schema::create('checklist_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('checklist_id')->constrained('checklists')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 12)->default('draft');
            $table->text('notes')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->foreignUuid('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approved_by_name', 160)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->unique(['checklist_id', 'version']);
        });

        Schema::create('checklist_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('checklist_version_id')->constrained('checklist_versions')->restrictOnDelete();
            $table->unsignedInteger('sort_order');
            $table->string('key', 60);
            $table->string('type', 12);
            $table->string('label', 240);
            $table->text('help_text')->nullable();
            $table->boolean('required')->default(false);
            $table->string('unit', 30)->nullable();
            $table->decimal('target_nominal', 14, 4)->nullable();
            $table->decimal('target_min', 14, 4)->nullable();
            $table->decimal('target_max', 14, 4)->nullable();
            $table->string('source_kind', 20)->nullable(); // Sollwertquelle: manufacturer | standard | internal
            $table->text('source_text')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->unique(['checklist_version_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checklist_items');
        Schema::dropIfExists('checklist_versions');
        Schema::dropIfExists('checklists');
    }
};

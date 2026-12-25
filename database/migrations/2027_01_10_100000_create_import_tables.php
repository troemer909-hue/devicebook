<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 120);
            $table->json('mapping'); // Ziel => Spaltenname
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('import_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_type_id')->constrained('device_types')->restrictOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name', 255);
            $table->string('file_path', 255)->nullable();
            $table->string('source_encoding', 20);
            $table->string('delimiter', 4);
            $table->json('columns');
            $table->json('sample');
            $table->json('mapping')->nullable();
            $table->string('status', 16)->default('uploaded'); // uploaded | running | dry_run_done | done | failed | cancelled
            $table->string('last_mode', 8)->nullable(); // dry | real
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->json('error_sample')->nullable();
            $table->string('report_path', 255)->nullable();
            $table->string('error', 300)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'organization_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_runs');
        Schema::dropIfExists('import_templates');
    }
};

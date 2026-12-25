<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->uuid('derived_from_id')->nullable()->index();
            $table->uuid('category_id')->nullable()->index();
            $table->string('name', 160);
            $table->text('description')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'name']);
        });

        Schema::create('device_type_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('device_type_id')->constrained('device_types')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft');
            $table->string('source', 255)->nullable();
            $table->text('notes')->nullable();
            $table->uuid('approved_by_user_id')->nullable();
            $table->string('approved_by_name', 160)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['device_type_id', 'version']);
        });

        Schema::create('field_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('device_type_version_id')->constrained('device_type_versions')->restrictOnDelete();
            $table->string('name', 160);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('field_groups');
        Schema::dropIfExists('device_type_versions');
        Schema::dropIfExists('device_types');
    }
};

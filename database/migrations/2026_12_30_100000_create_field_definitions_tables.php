<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_definitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('device_type_version_id')->constrained('device_type_versions')->restrictOnDelete();
            $table->uuid('field_group_id')->nullable()->index();
            $table->string('key', 60);
            $table->string('type', 20);
            $table->string('label', 160);
            $table->text('description')->nullable();
            $table->string('unit', 30)->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('searchable')->default(false);
            $table->boolean('filterable')->default(false);
            $table->string('visibility', 20)->default('customer_visible');
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('options')->nullable();
            $table->json('rules')->nullable();
            $table->uuid('link_device_type_id')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->unique(['device_type_version_id', 'key']);
        });

        // ADR 0001 (Hybridmodell): Werte stehen als JSON am Gerät (DB-047); filter- und durchsuchbare Felder zusätzlich hier.
        Schema::create('device_field_index', function (Blueprint $table) {
            $table->id();
            $table->uuid('device_id');
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('field_id');
            $table->string('v_str', 191)->nullable();
            $table->decimal('v_num', 20, 6)->nullable();
            $table->date('v_date')->nullable();
            $table->index(['device_id']);
            $table->index(['tenant_id', 'field_id', 'v_str'], 'dfi_str');
            $table->index(['tenant_id', 'field_id', 'v_num'], 'dfi_num');
            $table->index(['tenant_id', 'field_id', 'v_date'], 'dfi_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_field_index');
        Schema::dropIfExists('field_definitions');
    }
};

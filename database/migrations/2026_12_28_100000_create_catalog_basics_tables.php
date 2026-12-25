<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Hersteller, Marken, Gerätekategorien: tenant_id = null bedeutet globaler Katalogeintrag (nur im Systemkontext veränderbar). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->uuid('derived_from_id')->nullable()->index();
            $table->string('name', 160);
            $table->string('country', 2)->nullable();
            $table->string('website', 255)->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'name']);
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('manufacturer_id')->constrained('manufacturers')->restrictOnDelete();
            $table->uuid('derived_from_id')->nullable()->index();
            $table->string('name', 160);
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'name']);
        });

        Schema::create('device_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->uuid('parent_id')->nullable()->index();
            $table->uuid('derived_from_id')->nullable()->index();
            $table->string('name', 160);
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_categories');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('manufacturers');
    }
};

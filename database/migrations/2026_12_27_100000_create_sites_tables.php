<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('code', 30)->nullable();
            $table->string('street', 160)->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->string('city', 120)->nullable();
            $table->string('country', 2)->default('DE');
            $table->string('timezone', 64)->default('Europe/Berlin');
            $table->string('holiday_calendar', 10)->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['tenant_id', 'organization_id']);
        });

        Schema::create('site_responsibles', function (Blueprint $table) {
            $table->foreignUuid('site_id')->constrained('sites')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['site_id', 'user_id']);
        });

        foreach (['site_rooms', 'departments'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
                $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
                $table->foreignUuid('site_id')->constrained('sites')->restrictOnDelete();
                $table->string('name', 160);
                $table->string('content_language', 2)->default('de');
                $table->timestamps();
                $table->softDeletes();
                $table->index(['tenant_id', 'site_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
        Schema::dropIfExists('site_rooms');
        Schema::dropIfExists('site_responsibles');
        Schema::dropIfExists('sites');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Katalog (Spiegel des Codes, wird mit permissions:sync gepflegt)
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('key', 80)->primary();   // z. B. users.manage
            $table->string('module', 40)->index();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // null = Standardrolle (für alle Mandanten sichtbar, schreibgeschützt)
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->string('key', 40)->nullable();      // nur Standardrollen
            $table->string('name')->nullable();         // nur mandanteneigene Rollen
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique('key');
            $table->index('tenant_id');
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignUuid('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('permission_key', 80);
            $table->foreign('permission_key')->references('key')->on('permissions')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_key']);
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('role_id')->constrained('roles')->restrictOnDelete();
            $table->primary(['user_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};

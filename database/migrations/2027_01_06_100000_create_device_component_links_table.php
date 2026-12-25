<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Komponenten und Zubehör: Ein Gerät kann Teil eines anderen Geräts sein. Verknüpfungen werden nie gelöscht, nur beendet (Historie, Konzept 7.3).
        Schema::create('device_component_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('parent_device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignUuid('child_device_id')->constrained('devices')->restrictOnDelete();
            $table->string('label', 120)->nullable();
            $table->timestamp('attached_at');
            $table->foreignUuid('attached_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('detached_at')->nullable();
            $table->foreignUuid('detached_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('detach_reason')->nullable();
            $table->foreignUuid('replaced_by_link_id')->nullable();
            $table->timestamps();
            $table->index(['parent_device_id', 'detached_at']);
            $table->index(['child_device_id', 'detached_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_component_links');
    }
};

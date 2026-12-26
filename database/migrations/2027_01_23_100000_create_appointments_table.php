<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('service_request_id')->constrained('service_requests')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->foreignUuid('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('starts_at'); // UTC
            $table->dateTime('ends_at');   // UTC
            $table->string('status', 12)->default('proposed'); // proposed | confirmed | cancelled
            $table->text('note')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->foreignUuid('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->timestamps();
            $table->index(['technician_id', 'starts_at']);
            $table->index(['service_request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};

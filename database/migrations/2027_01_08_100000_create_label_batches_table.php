<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('created_by_name', 160)->nullable();
            $table->string('layout', 30);
            $table->string('mode', 12); // new_only | reissue
            $table->json('options');
            $table->json('device_ids');
            $table->string('status', 12)->default('pending'); // pending | running | done | failed
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('printed')->default(0);
            $table->json('skipped')->nullable(); // [{device_id, reason}]
            $table->text('error')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'created_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_batches');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // In-App-Benachrichtigungen (DB-088): gehören einem Benutzer; nur der Empfänger sieht sie
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('event', 40);        // z. B. deadline.soon, service.status
            $table->string('category', 20);     // deadline | service | appointment
            $table->string('dedupe_key', 190);
            $table->json('params')->nullable();
            $table->string('link', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'dedupe_key']);
            $table->index(['user_id', 'read_at', 'created_at']);
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('category', 20);
            $table->string('channel', 10); // in_app | email
            $table->boolean('enabled')->default(true);
            $table->string('frequency', 10)->default('immediate'); // nur E-Mail: immediate | daily (DB-089)
            $table->timestamps();
            $table->unique(['user_id', 'category', 'channel']);
        });

        // Einmaligkeit je Empfänger, Ereignis und Kanal: ein wiederholter Job erzeugt keine Dubletten
        Schema::create('notification_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('dedupe_key', 190);
            $table->string('channel', 10);
            $table->string('status', 10)->default('sent'); // sent | failed | skipped
            $table->timestamps();
            $table->unique(['user_id', 'dedupe_key', 'channel']);
        });
    }

    public function down(): void
    {
        foreach (['notification_log', 'notification_preferences', 'notifications'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

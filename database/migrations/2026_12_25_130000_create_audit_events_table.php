<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nur anfügbar. Bewusst ohne Fremdschlüssel: Einträge bleiben auch erhalten, wenn Benutzer oder Mandanten entfallen.
        Schema::create('audit_events', function (Blueprint $table) {
            $table->ulid('id')->primary();                 // zeitlich sortierbar
            $table->uuid('tenant_id')->nullable()->index(); // null = Plattform
            $table->uuid('organization_id')->nullable()->index();
            $table->uuid('user_id')->nullable()->index();
            $table->string('actor', 190)->nullable();       // Momentaufnahme der Benutzeradresse
            $table->string('event', 60)->index();
            $table->string('subject_type', 120)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->json('properties')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};

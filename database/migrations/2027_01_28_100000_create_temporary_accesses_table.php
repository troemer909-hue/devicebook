<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Zeitlich begrenzter Zugang externer Prüfer (DB-099) auf genau eine Kundenorganisation, lesend
        Schema::create('temporary_accesses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('purpose', 200)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignUuid('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 300)->nullable();
            $table->timestamp('ended_at')->nullable(); // Zugang wurde tatsächlich beendet (Ablauf oder Widerruf), Benutzer gesperrt
            $table->timestamps();
            $table->unique('user_id');
            $table->index(['expires_at', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('temporary_accesses');
    }
};

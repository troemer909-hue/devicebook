<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_access_grants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requested_by_name', 120);     // Name der Plattformverwaltung für die Anzeige beim Mandanten
            $table->foreignUuid('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->string('ticket', 120)->nullable();
            $table->string('status', 12)->default('requested')->index();
            $table->unsignedSmallInteger('duration_minutes');
            $table->timestamp('requested_at');
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        // Der Plattformadministrator "betritt" eine freigegebene Anfrage; der Zustand liegt serverseitig am Benutzer
        Schema::table('users', function (Blueprint $table) {
            $table->uuid('active_support_grant_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('active_support_grant_id'));
        Schema::dropIfExists('support_access_grants');
    }
};

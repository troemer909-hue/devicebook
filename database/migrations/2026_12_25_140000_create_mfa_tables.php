<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_mfa', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->text('secret');                          // verschlüsselt (Laravel-Cast)
            $table->timestamp('confirmed_at')->nullable();   // null = Einrichtung begonnen, nicht bestätigt
            $table->unsignedBigInteger('last_used_step')->nullable(); // Schutz gegen Wiederverwendung eines Codes
            $table->timestamps();
        });

        Schema::create('mfa_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code_hash', 64);                 // HMAC-SHA256, nie der Klartext
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'code_hash']);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->boolean('requires_mfa')->default(false)->after('is_system');
        });
    }

    public function down(): void
    {
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn('requires_mfa'));
        Schema::dropIfExists('mfa_recovery_codes');
        Schema::dropIfExists('user_mfa');
    }
};

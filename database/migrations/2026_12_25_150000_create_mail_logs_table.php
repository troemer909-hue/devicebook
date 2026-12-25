<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versandprotokoll der E-Mails: nur Vorlage, Empfängerbezug, Sprache und Ergebnis.
 * Keine Adressen, keine Inhalte, keine Token. Plattformweit (kein Mandantenbezug); Zugriff nur über die Konsole.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_logs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('template', 80);
            $table->uuid('user_id')->nullable()->index();
            $table->string('locale', 2)->nullable();
            $table->string('status', 10);          // sent | failed
            $table->string('error', 255)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_logs');
    }
};

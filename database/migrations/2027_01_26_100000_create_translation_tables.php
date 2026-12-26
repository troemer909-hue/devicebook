<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Zwischenspeicher je Text, Fassung (Hash des Originals) und Zielsprache; ändert sich der Originaltext, entsteht ein neuer Hash und der alte Eintrag wird ersetzt
        Schema::create('translations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->string('source_type', 30);
            $table->uuid('source_id');
            $table->string('field', 30);
            $table->string('source_hash', 64);
            $table->string('source_language', 2);
            $table->string('target_language', 2);
            $table->longText('text');
            $table->string('provider', 20);
            $table->string('model', 60);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['source_type', 'source_id', 'field', 'target_language', 'source_hash'], 'translations_cache_unique');
        });

        // Verbrauch je Mandant und Monat; enthält nie Textinhalte
        Schema::create('translation_usage', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('month', 7);
            $table->unsignedBigInteger('chars')->default(0);
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedInteger('failures')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('translation_usage');
        Schema::dropIfExists('translations');
    }
};

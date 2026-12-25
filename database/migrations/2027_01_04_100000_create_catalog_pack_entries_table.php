<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Zuordnung Paketeintrag → Katalogdatensatz; macht den Import wiederholbar (kein Mandantenbezug: Pakete sind global)
        Schema::create('catalog_pack_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('pack_id', 80);
            $table->string('entity', 30);
            $table->string('entry_key', 80);
            $table->uuid('record_id');
            $table->string('content_hash', 64);
            $table->string('pack_version', 40)->nullable();
            $table->timestamps();
            $table->unique(['pack_id', 'entity', 'entry_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_pack_entries');
    }
};

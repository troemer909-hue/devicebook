<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Herkunft eines Statusereignisses (z. B. die Prüfung, die zur Sperre führte, oder die Prüfung, auf die sich die Freigabe stützt)
        Schema::table('device_status_events', function (Blueprint $table) {
            $table->string('source_type', 30)->nullable()->after('reason');
            $table->uuid('source_id')->nullable()->after('source_type');
        });
    }

    public function down(): void
    {
        Schema::table('device_status_events', function (Blueprint $table) {
            $table->dropColumn(['source_type', 'source_id']);
        });
    }
};

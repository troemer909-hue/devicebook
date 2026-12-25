<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Eine Lizenz je Mandant; Verlängerung ändert nur das Ablaufdatum (Verlauf im Audit-Log)
        Schema::create('licenses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('plan', 40);
            $table->timestamp('starts_at');
            $table->timestamp('expires_at')->nullable();   // null = unbefristet
            $table->timestamps();
        });

        Schema::create('license_features', function (Blueprint $table) {
            $table->foreignUuid('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->string('feature', 60);                   // Kurzname eines optionalen Moduls
            $table->primary(['license_id', 'feature']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_features');
        Schema::dropIfExists('licenses');
    }
};

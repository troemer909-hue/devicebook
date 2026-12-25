<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Übergabe eines Geräts an einen anderen Kunden (Konzept 5.2). organization_id = Vorbesitzer; der Datensatz ist seine schreibgeschützte Archivkopie.
        Schema::create('device_handovers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('to_organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->string('reason', 10); // sale | move | other
            $table->date('handover_date');
            $table->json('categories'); // Kategorie => übernommen (bool)
            $table->string('open_items', 10)->default('block'); // block | transfer
            $table->json('device_ids'); // Gerät und mitübergebene Komponenten
            $table->json('archive'); // Archivkopie des Vorbesitzers (Stammdaten, Werte, Historie, zurückbehaltene Dokumente)
            $table->text('note')->nullable();
            $table->foreignUuid('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('performed_by_name', 160)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'organization_id']);
            $table->index(['device_id', 'handover_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_handovers');
    }
};

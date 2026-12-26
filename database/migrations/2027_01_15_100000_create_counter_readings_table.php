<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counter_readings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->string('counter_key', 60); // Schlüssel eines numerischen Felds der Typversion
            $table->decimal('value', 14, 2);
            $table->date('read_on');
            $table->string('source', 12)->default('manual'); // manual | import | device
            $table->boolean('is_correction')->default(false); // bewusst niedrigerer Wert (Zählertausch, Tippfehler)
            $table->text('note')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['device_id', 'counter_key', 'read_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counter_readings');
    }
};

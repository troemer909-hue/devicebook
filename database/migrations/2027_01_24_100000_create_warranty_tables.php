<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete(); // Komponenten sind eigene Geräte: ihre Garantie hängt an ihnen
            $table->string('kind', 12)->default('manufacturer'); // manufacturer | dealer | other
            $table->string('provider', 200)->nullable();
            $table->date('starts_on');
            $table->date('ends_on'); // ursprüngliches Ende; Verlängerungen stehen in warranty_extensions
            $table->unsignedSmallInteger('warn_days')->default(90);
            $table->text('terms')->nullable();
            $table->text('note')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['device_id']);
        });

        Schema::create('warranty_extensions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('warranty_id')->constrained('warranties')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->date('previous_ends_on');
            $table->date('new_ends_on');
            $table->text('reason')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('warranty_id')->constrained('warranties')->restrictOnDelete();
            $table->foreignUuid('device_id')->constrained('devices')->restrictOnDelete();
            $table->uuid('service_request_id')->nullable()->index();
            $table->date('reported_on');
            $table->text('description');
            $table->string('status', 12)->default('open'); // open | accepted | rejected | closed
            $table->text('decision_note')->nullable();
            $table->date('decided_on')->nullable();
            $table->string('content_language', 2)->default('de');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['warranty_claims', 'warranty_extensions', 'warranties'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

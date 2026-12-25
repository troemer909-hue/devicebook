<?php

namespace Tests\Feature\Tenancy;

use App\Enums\Locale;
use App\Enums\OrganizationType;
use App\Enums\TenantStatus;
use App\Models\Organization;
use App\Models\Tenant;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class TenantOrganizationModelTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAsSystem();
    }

    public function test_fabriken_erzeugen_konsistente_daten(): void
    {
        $org = Organization::factory()->create();

        $this->assertTrue(Str::isUuid($org->id));
        $this->assertTrue(Str::isUuid($org->tenant_id));
        $this->assertSame($org->tenant_id, $org->tenant->id);
        $this->assertSame(OrganizationType::Customer, $org->type);
        $this->assertSame(TenantStatus::Active, $org->tenant->status);
        $this->assertSame('DE', $org->tenant->country);
    }

    public function test_mandant_hat_viele_organisationen(): void
    {
        $tenant = Tenant::factory()->create();
        Organization::factory()->count(3)->create(['tenant_id' => $tenant->id]);
        Organization::factory()->create(); // anderer Mandant

        $this->assertCount(3, $tenant->organizations);
    }

    public function test_pflichtfelder_werden_von_der_datenbank_erzwungen(): void
    {
        $this->expectException(QueryException::class);
        Tenant::query()->create(['slug' => 'ohne-name']);
    }

    public function test_organisation_braucht_einen_mandanten(): void
    {
        $this->expectException(QueryException::class);
        Organization::query()->create(['name' => 'Waise']);
    }

    public function test_slug_ist_eindeutig(): void
    {
        Tenant::factory()->create(['slug' => 'doppelt']);
        $this->expectException(QueryException::class);
        Tenant::factory()->create(['slug' => 'doppelt']);
    }

    public function test_sprache_wird_als_enum_gelesen_und_vererbt(): void
    {
        $tenant = Tenant::factory()->locale(Locale::Tr)->create();
        $erbt = Organization::factory()->create(['tenant_id' => $tenant->id]);
        $eigene = Organization::factory()->create(['tenant_id' => $tenant->id, 'default_locale' => Locale::Ru]);

        $this->assertSame(Locale::Tr, $erbt->effectiveLocale());
        $this->assertSame(Locale::Ru, $eigene->effectiveLocale());
    }

    public function test_ungueltige_sprache_wird_abgelehnt(): void
    {
        $tenant = Tenant::factory()->create();
        $this->expectException(\ValueError::class);
        $tenant->default_locale = 'fr';
    }

    public function test_soft_delete_behaelt_den_datensatz(): void
    {
        $org = Organization::factory()->create();
        $org->delete();

        $this->assertNull(Organization::find($org->id));
        $this->assertNotNull(Organization::withTrashed()->find($org->id));
    }

    public function test_mandant_mit_organisationen_kann_nicht_hart_geloescht_werden(): void
    {
        $org = Organization::factory()->create();
        $this->expectException(QueryException::class);
        $org->tenant->forceDelete();
    }

    public function test_nur_ein_eigener_betrieb_je_mandant(): void
    {
        $tenant = Tenant::factory()->create();
        Organization::factory()->ownOperation()->create(['tenant_id' => $tenant->id]);

        // anderer Mandant darf einen eigenen haben
        Organization::factory()->ownOperation()->create();

        $this->expectException(LogicException::class);
        Organization::factory()->ownOperation()->create(['tenant_id' => $tenant->id]);
    }

    public function test_eigener_betrieb_kann_sich_selbst_aktualisieren(): void
    {
        $org = Organization::factory()->ownOperation()->create();
        $org->update(['name' => 'Eigener Betrieb Süd']);

        $this->assertSame('Eigener Betrieb Süd', $org->fresh()->name);
    }

    public function test_demo_seeder_legt_zwei_mandanten_mit_je_zwei_kunden_an_und_ist_wiederholbar(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(2, Tenant::count());
        Tenant::all()->each(fn (Tenant $t) => $this->assertCount(2, $t->organizations));
    }
}

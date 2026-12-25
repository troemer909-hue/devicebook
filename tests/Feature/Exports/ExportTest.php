<?php

namespace Tests\Feature\Exports;

use App\Actions\Devices\DeviceSearch;
use App\Audit\AuditEvent;
use App\Audit\AuditLogger;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Exports\ExportManager;
use App\Models\Device;
use App\Models\ExportRun;
use App\Models\FieldDefinition;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-060: CSV-Export von Gerätelisten. */
class ExportTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->org = ['a1' => Organization::factory()->create(['tenant_id' => $this->a->id]), 'a2' => Organization::factory()->create(['tenant_id' => $this->a->id]), 'b1' => Organization::factory()->create(['tenant_id' => $this->b->id])];
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function user(Tenant $t, SystemRole $role, array $orgs = []): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => $orgs ? OrganizationScope::Assigned : OrganizationScope::All]);
        foreach ($orgs as $o) {
            UserOrganization::create(['user_id' => $u->id, 'organization_id' => $this->org[$o]->id]);
        }
        $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $u->fresh();
    }

    private function api(User $user, string $method, string $uri, array $data = [])
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $user->unsetRelation('tenant');
        $user->forgetPermissionCache();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $data);
    }

    private function device(string $org = 'a1'): string
    {
        $this->actingAsSystem();
        $id = IsolationFixtures::device($this->org[$org]->tenant_id === $this->a->id ? $this->a : $this->b, $this->org[$org])->id;
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $id;
    }

    /** Gerät mit Feldern; $extra überschreibt Stammdaten. */
    private function dev(string $org = 'a1', array $extra = [], array $values = []): Device
    {
        $this->actingAsSystem();
        $tenant = $this->org[$org]->tenant_id === $this->a->id ? $this->a : $this->b;
        $d = IsolationFixtures::device($tenant, $this->org[$org]);
        if ($values !== []) {
            foreach ([
                ['key' => 'leistung', 'type' => 'decimal', 'label' => 'Leistung (W)', 'visibility' => 'customer_visible'],
                ['key' => 'klasse', 'type' => 'select', 'label' => 'Klasse', 'visibility' => 'customer_visible', 'options' => [['value' => 'a', 'label' => 'Klasse A']]],
                ['key' => 'geprueft', 'type' => 'boolean', 'label' => 'Geprüft', 'visibility' => 'customer_visible'],
                ['key' => 'ek_preis', 'type' => 'decimal', 'label' => 'Einkaufspreis', 'visibility' => 'internal'],
            ] as $i => $f) {
                FieldDefinition::query()->create(['tenant_id' => $tenant->id, 'device_type_version_id' => $d->device_type_version_id, 'sort_order' => $i, 'required' => false, ...$f]);
            }
            $d->forceFill(['field_values' => $values])->save();
        }
        $d->forceFill($extra)->save();
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $d->fresh();
    }

    private function export(User $u, array $columns, array $filters = [])
    {
        return $this->api($u, 'POST', '/api/v1/exports/devices', ['columns' => $columns, 'filters' => $filters]);
    }

    /** @return array<int, array<int, string>> Zeilen der CSV (ohne BOM) */
    private function rows(User $u, string $id): array
    {
        $text = $this->api($u, 'GET', "/api/v1/exports/$id/download")->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $text);
        $h = fopen('php://temp', 'w+b');
        fwrite($h, substr($text, 3));
        rewind($h);
        $rows = [];
        while (($r = fgetcsv($h, 0, ';', '"', '')) !== false) {
            $rows[] = $r;
        }

        return $rows;
    }

    public function test_export_liefert_spalten_filter_und_protokolliert_erstellung_und_abruf(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d1 = $this->dev('a1', ['name' => 'Laser A', 'serial_number' => 'SN-1', 'purchased_on' => '2024-05-01'], ['leistung' => 12.5, 'klasse' => 'a', 'geprueft' => true, 'ek_preis' => 999]);
        $this->dev('a1', ['name' => 'Laser B', 'serial_number' => 'SN-2'], ['leistung' => 3]);
        $this->dev('a1', ['name' => 'Alt', 'decommissioned_on' => '2020-01-01']);
        $this->dev('b1', ['name' => 'Fremd']);
        $r = $this->export($admin, ['name', 'serial_number', 'organization', 'site', 'operating_status', 'purchased_on', 'incomplete', 'field:leistung', 'field:klasse', 'field:geprueft', 'field:ek_preis'])->assertStatus(202)->assertJsonPath('data.status', 'done')->assertJsonPath('data.total', 2)->json('data');
        $rows = $this->rows($admin, $r['id']);
        $this->assertSame(['Bezeichnung', 'Seriennummer', 'Kunde', 'Standort', 'Betriebsstatus', 'Kaufdatum', 'Unvollständig', 'Leistung (W)', 'Klasse', 'Geprüft', 'Einkaufspreis'], $rows[0]);
        $byName = array_column(array_slice($rows, 1), null, 0);
        $this->assertSame(['Laser A', 'SN-1', $this->org['a1']->name, $byName['Laser A'][3], 'Aktiv', '2024-05-01', 'Nein', '12.5', 'Klasse A', 'Ja', '999'], $byName['Laser A']);
        $this->assertSame(['Laser B', 'SN-2'], array_slice($byName['Laser B'], 0, 2));
        $this->assertArrayNotHasKey('Alt', $byName, 'außer Betrieb genommene Geräte sind standardmäßig nicht enthalten');
        $this->assertArrayNotHasKey('Fremd', $byName);
        // Filter: Suchtext, außer Betrieb
        $qr = $this->export($admin, ['name'], ['q' => 'Laser A']);
        $this->assertSame(202, $qr->status(), $qr->getContent());
        $q = $qr->json('data.id');
        $this->assertSame([['Bezeichnung'], ['Laser A']], $this->rows($admin, $q));
        $old = $this->export($admin, ['name'], ['decommissioned' => 'only'])->json('data.id');
        $this->assertSame([['Bezeichnung'], ['Alt']], $this->rows($admin, $old));
        $type = $d1->device_type_id;
        $f = $this->export($admin, ['name'], ['device_type_id' => $type, 'fields' => ['leistung' => ['min' => 10]]]);
        $this->assertSame(0, $f->json('data.total'), 'Feld ist nicht filterbar markiert');
        $this->actingAsSystem();
        $this->assertSame(3, AuditEvent::query()->where('event', 'export.downloaded')->count());
        $this->assertSame(4, AuditEvent::query()->where('event', 'export.created')->count());
        $created = AuditEvent::query()->where('event', 'export.created')->orderBy('id')->first();
        $this->assertSame(2, $created->properties['rows']);
    }

    public function test_formeln_werden_entschaerft(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->dev('a1', ['name' => '=HYPERLINK("http://x")', 'serial_number' => '+1']);
        $rows = $this->rows($admin, $this->export($admin, ['name', 'serial_number'])->json('data.id'));
        $this->assertSame(["'=HYPERLINK(\"http://x\")", "'+1"], $rows[1]);
    }

    public function test_nur_berechtigte_daten_werden_exportiert(): void
    {
        $this->dev('a1', ['name' => 'Gerät Kunde 1']);
        $this->dev('a2', ['name' => 'Gerät Kunde 2']);
        $cust = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $rows = $this->rows($cust, $this->export($cust, ['name', 'organization'])->assertStatus(202)->json('data.id'));
        $this->assertSame([['Bezeichnung', 'Kunde'], ['Gerät Kunde 1', $this->org['a1']->name]], $rows, 'Kunden exportieren nur ihre eigenen Geräte');
        // Standortverantwortliche ohne Standorte: keine Geräte
        $mgr = $this->user($this->a, SystemRole::SiteManager, ['a1']);
        $this->assertSame([['Bezeichnung']], $this->rows($mgr, $this->export($mgr, ['name'])->json('data.id')));
        // Rolle ohne Exportrecht und fremder Mandant
        $this->export($this->user($this->a, SystemRole::Technician), ['name'])->assertForbidden();
        $this->export($this->user($this->a, SystemRole::ReadOnly), ['name'])->assertForbidden();
        $other = $this->user($this->b, SystemRole::TenantAdmin);
        $this->assertSame([['Bezeichnung']], $this->rows($other, $this->export($other, ['name'])->json('data.id')));
    }

    public function test_spalten_enthalten_nur_sichtbare_felder_und_werte_bleiben_verborgen(): void
    {
        $this->dev('a1', ['name' => 'G1'], ['leistung' => 5, 'ek_preis' => 777]);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $cust = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $adminCols = array_column($this->api($admin, 'GET', '/api/v1/exports/columns')->assertOk()->json('data'), 'key');
        $custCols = array_column($this->api($cust, 'GET', '/api/v1/exports/columns')->assertOk()->json('data'), 'key');
        $this->assertContains('field:ek_preis', $adminCols);
        $this->assertContains('field:leistung', $custCols);
        $this->assertNotContains('field:ek_preis', $custCols, 'interne Felder werden Kunden nicht angeboten');
        $this->export($cust, ['name', 'field:ek_preis'])->assertUnprocessable()->assertJsonValidationErrors(['columns']);
        $this->export($admin, ['name', 'field:gibt_es_nicht'])->assertUnprocessable();
        $this->export($admin, [])->assertUnprocessable();
        // Auch die Geräte-API liefert Kunden keine internen Werte
        $d = $this->api($admin, 'GET', '/api/v1/devices')->assertOk()->json('data.0');
        $this->assertSame(['leistung' => 5, 'ek_preis' => 777], $d['values']);
        $c = $this->api($cust, 'GET', '/api/v1/devices')->assertOk()->json('data.0');
        $this->assertSame(['leistung' => 5], $c['values']);
        $this->assertSame(['leistung' => 5], $this->api($cust, 'GET', '/api/v1/devices/'.$c['id'])->json('data.values'));
    }

    public function test_grenzen_und_fehler(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->dev('a1', ['name' => 'A']);
        $this->dev('a1', ['name' => 'B']);
        config(['exports.max_rows' => 1]);
        $this->export($admin, ['name'])->assertUnprocessable()->assertJsonValidationErrors(['filters']);
        config(['exports.max_rows' => 100]);
        $this->export($admin, ['name'], ['decommissioned' => 'beliebig'])->assertUnprocessable();
        // Fehler beim Erzeugen: sichere Meldung, keine Datei
        $this->app->bind(ExportManager::class, fn () => new class(app(DeviceSearch::class), app(AuditLogger::class)) extends ExportManager
        {
            public function process(ExportRun $run): void
            {
                $run->update(['status' => 'failed', 'error' => 'kaputt']);
            }
        });
        $failed = $this->export($admin, ['name'])->assertStatus(202)->json('data');
        $this->assertSame('failed', $failed['status']);
        $this->assertFalse($failed['downloadable']);
        $this->api($admin, 'GET', "/api/v1/exports/{$failed['id']}/download")->assertNotFound();
    }

    public function test_abruf_nur_fuer_ersteller_und_leitung_zeitlich_begrenzt(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $other = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->dev('a1', ['name' => 'X']);
        $id = $this->export($other, ['name'])->assertStatus(202)->json('data.id');
        $this->api($other, 'GET', "/api/v1/exports/$id/download")->assertOk();
        $this->api($admin, 'GET', "/api/v1/exports/$id/download")->assertOk(); // Leitung (devices.release)
        $this->api($this->user($this->a, SystemRole::SiteManager, ['a1']), 'GET', "/api/v1/exports/$id")->assertForbidden(); // anderer Benutzer ohne Leitungsrecht
        $this->api($this->user($this->b, SystemRole::TenantAdmin), 'GET', "/api/v1/exports/$id/download")->assertNotFound();
        $this->actingAsSystem();
        $run = ExportRun::query()->findOrFail($id);
        $run->update(['expires_at' => now()->subMinute()]);
        $this->api($other, 'GET', "/api/v1/exports/$id/download")->assertStatus(410);
        $this->assertFalse($this->api($other, 'GET', "/api/v1/exports/$id")->json('data.downloadable'));
        $path = $run->file_path;
        $this->artisan('exports:purge')->assertExitCode(0);
        $this->assertFalse(Storage::disk('local')->exists($path));
        $this->assertNotNull($lead);
    }
}

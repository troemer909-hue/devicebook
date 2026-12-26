<?php

namespace Tests\Feature\Imports;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\FieldDefinition;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Site;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-058: CSV-Import von Gerätebeständen. */
class ImportTest extends TestCase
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

    private function upload(User $u, array $data)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();
        $u->unsetRelation('tenant');
        $u->forgetPermissionCache();

        return $this->actingAs($u->fresh(), 'web')->call('POST', '/api/v1/imports', $data, [], array_filter(['file' => $data['file'] ?? null], fn ($f) => $f instanceof UploadedFile), ['HTTP_ACCEPT' => 'application/json']);
    }

    private function csv(string $name, string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /** Gerätetyp mit Feldern; liefert [Typ-Id, Standort-Id] für Kunde a1 (Standort „Hauptwerk“). */
    private function type(): array
    {
        $this->actingAsSystem();
        $device = IsolationFixtures::device($this->a, $this->org['a1']);
        $version = $device->typeVersion;
        $site = Site::query()->findOrFail($device->site_id);
        $site->update(['name' => 'Hauptwerk']);
        foreach ([
            ['key' => 'leistung', 'type' => 'decimal', 'label' => 'Leistung (W)', 'required' => true],
            ['key' => 'baujahr', 'type' => 'integer', 'label' => 'Baujahr', 'required' => false],
            ['key' => 'geprueft', 'type' => 'boolean', 'label' => 'Geprüft', 'required' => false],
            ['key' => 'klasse', 'type' => 'select', 'label' => 'Klasse', 'required' => false, 'options' => [['value' => 'a', 'label' => 'Klasse A'], ['value' => 'b', 'label' => 'Klasse B']]],
        ] as $i => $f) {
            FieldDefinition::query()->create(['tenant_id' => $this->a->id, 'device_type_version_id' => $version->id, 'sort_order' => $i, 'visibility' => 'customer_visible', ...$f]);
        }
        $ids = [$device->device_type_id, $site->id];
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $ids;
    }

    private function start(User $u, string $csv, array $extra = [], string $name = 'bestand.csv', ?string $type = null)
    {
        $type ??= $this->type()[0];

        return $this->upload($u, ['file' => $this->csv($name, $csv), 'organization_id' => $this->org['a1']->id, 'device_type_id' => $type, ...$extra]);
    }

    private function devices(): int
    {
        $this->actingAsSystem();
        $n = Device::query()->where('name', 'like', 'Laser %')->count();
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $n;
    }

    public function test_upload_erkennt_kodierung_trennzeichen_und_schlaegt_zuordnung_vor(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $type = $this->type()[0];
        // Windows-1252 mit Semikolon, Umlauten und Leerzeile
        $content = mb_convert_encoding("Bezeichnung;Seriennummer;Standort;Leistung (W);Prüfdatum\nLaser Größe 1;SN-1;Hauptwerk;12,5;01.02.2025\n\nLaser 2;SN-2;Hauptwerk;7;\n", 'Windows-1252', 'UTF-8');
        $r = $this->start($admin, $content, [], 'excel.csv', $type)->assertCreated();
        $this->assertSame('Windows-1252', $r->json('data.source_encoding'));
        $this->assertSame(';', $r->json('data.delimiter'));
        $this->assertSame(['Bezeichnung', 'Seriennummer', 'Standort', 'Leistung (W)', 'Prüfdatum'], $r->json('data.columns'));
        $this->assertSame('Laser Größe 1', $r->json('data.sample.0.0'));
        $this->assertSame(2, $r->json('data.total_rows'));
        $this->assertSame(['name' => 'Bezeichnung', 'serial_number' => 'Seriennummer', 'site' => 'Standort', 'field:leistung' => 'Leistung (W)'], $r->json('data.mapping'));
        $this->assertSame('uploaded', $r->json('data.status'));
        // UTF-8 mit BOM, Komma; Tabulator; Anführungszeichen mit Trennzeichen im Wert
        $this->assertSame(',', $this->start($admin, "\xEF\xBB\xBFName,Seriennummer\n\"Laser, groß\",1\n", [], 'a.csv', $type)->assertCreated()->json('data.delimiter'));
        $tab = $this->start($admin, "Name\tSeriennummer\nA\t1\n", [], 'b.csv', $type)->assertCreated();
        $this->assertSame('tab', $tab->json('data.delimiter'));
        $this->assertSame('UTF-8', $tab->json('data.source_encoding'));
        // Ablehnungen
        $this->start($admin, '', [], 'leer.csv', $type)->assertUnprocessable();
        $this->start($admin, "Name;Name\nA;B\n", [], 'doppelt.csv', $type)->assertUnprocessable()->assertJsonValidationErrors(['file']);
        $this->start($admin, "Name;Seriennummer\n", [], 'ohne.csv', $type)->assertUnprocessable();
        $this->start($admin, "PK\x03\x04\0\0binary", [], 'tabelle.csv', $type)->assertUnprocessable()->assertJsonValidationErrors(['file']);
        config(['imports.max_rows' => 2]);
        $this->start($admin, "Name\nA\nB\nC\n", [], 'viele.csv', $type)->assertUnprocessable();
        $this->start($admin, "Name\nA\n", ['device_type_id' => '00000000-0000-4000-8000-000000000000'], 'x.csv', $type)->assertUnprocessable();
        // Rechte und Mandanten
        $this->start($this->user($this->a, SystemRole::Technician), "Name\nA\n", [], 'x.csv', $type)->assertForbidden();
        $this->start($this->user($this->b, SystemRole::TenantAdmin), "Name\nA\n", [], 'x.csv', $type)->assertUnprocessable();
        $this->assertSame(0, $this->devices());
    }

    public function test_probelauf_legt_nichts_an_und_meldet_fehler_je_zeile(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $csv = "Bezeichnung;Seriennummer;Standort;Leistung (W);Baujahr;Geprüft;Klasse\n"
            ."Laser 1;SN-1;Hauptwerk;1.234,5;2020;ja;Klasse A\n"
            .";SN-2;Hauptwerk;5;;;\n"                       // Bezeichnung fehlt
            ."Laser 3;SN-3;Nirgendwo;5;;;\n"                // Standort unbekannt
            ."Laser 4;SN-4;Hauptwerk;viel;;;\n"             // Leistung keine Zahl
            ."Laser 5;SN-1;Hauptwerk;5;;;\n"                // Seriennummer doppelt in der Datei
            ."Laser 6;SN-6;Hauptwerk;5;19x0;;\n"            // Baujahr ungültig
            ."Laser 7;SN-7;Hauptwerk;5;;vielleicht;\n"      // Ja/Nein ungültig
            ."Laser 8;SN-8;Hauptwerk;5;;;Klasse Z\n"        // Auswahl unbekannt
            ."Laser 9;SN-9;Hauptwerk;;;;\n"                 // Pflichtfeld Leistung fehlt: wird als unvollständig übernommen
            ."=Laser 10;SN-10;Hauptwerk;3;;;\n";            // Formel-Zeichen im Namen
        $run = $this->start($admin, $csv)->assertCreated()->json('data');
        $r = $this->api($admin, 'POST', "/api/v1/imports/{$run['id']}/run", ['dry_run' => true])->assertStatus(202)->json('data');
        $this->assertSame('dry_run_done', $r['status']);
        $this->assertSame(['dry', 10, 3, 7], [$r['last_mode'], $r['processed'], $r['created_count'], $r['failed_count']]);
        $this->assertSame(0, $this->devices(), 'Probelauf legt nichts an');
        $lines = array_column($r['error_sample'], 'messages', 'line');
        $this->assertStringContainsString('Bezeichnung fehlt', $lines[3][0]);
        $this->assertStringContainsString('Nirgendwo', $lines[4][0]);
        $this->assertStringContainsString('viel', $lines[5][0]);
        $this->assertStringContainsString('mehrfach', $lines[6][0]);
        $this->assertCount(7, $lines);
        $report = $this->api($admin, 'GET', "/api/v1/imports/{$run['id']}/report")->assertOk();
        $text = $report->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFZeile;Fehler;Bezeichnung;Seriennummer", $text);
        $this->assertStringContainsString('3;"Die Bezeichnung fehlt.";;SN-2', str_replace('Die Bezeichnung fehlt.', 'Die Bezeichnung fehlt.', $text) ?: '');
        $this->assertStringNotContainsString("\n10;", $text); // nur Fehlerzeilen
    }

    public function test_echter_lauf_legt_geraete_an_und_ist_nur_einmal_moeglich(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $csv = "Bezeichnung;Seriennummer;Standort;Leistung (W);Baujahr;Geprüft;Klasse;Kaufdatum\n"
            ."Laser 1;SN-1;Hauptwerk;1.234,5;2020;ja;Klasse A;31.01.2024\n"
            ."Laser 2;SN-1;Hauptwerk;5;;;;\n"
            ."Laser 3;SN-3;hauptwerk;7,25;;nein;b;2024-02-29\n"
            ."Laser 4;SN-4;Hauptwerk;5;;;;30.02.2024\n";
        $run = $this->start($admin, $csv)->assertCreated()->json('data');
        $r = $this->api($admin, 'POST', "/api/v1/imports/{$run['id']}/run", ['dry_run' => false])->assertStatus(202)->json('data');
        $this->assertSame(['done', 2, 2], [$r['status'], $r['created_count'], $r['failed_count']]);
        $this->assertSame(2, $this->devices());
        $this->actingAsSystem();
        $one = Device::query()->where('name', 'Laser 1')->firstOrFail();
        $this->assertSame(['leistung' => 1234.5, 'baujahr' => 2020, 'geprueft' => true, 'klasse' => 'a'], $one->field_values);
        $this->assertSame('2024-01-31', $one->purchased_on->format('Y-m-d'));
        $this->assertSame($this->org['a1']->id, $one->organization_id);
        $three = Device::query()->where('name', 'Laser 3')->firstOrFail();
        $this->assertSame(7.25, $three->field_values['leistung']);
        $this->assertFalse($three->field_values['geprueft']);
        $this->assertSame(1, AuditEvent::query()->where('event', 'export.created')->count());
        $this->context()->leaveSystem();
        $this->api($admin, 'POST', "/api/v1/imports/{$run['id']}/run", ['dry_run' => false])->assertStatus(409);
        $this->api($admin, 'PUT', "/api/v1/imports/{$run['id']}/mapping", ['mapping' => ['name' => 'Bezeichnung']])->assertStatus(409);
        $this->api($admin, 'POST', "/api/v1/imports/{$run['id']}/cancel")->assertStatus(409);
        $this->assertSame(2, $this->devices());
    }

    public function test_zuordnung_wird_geprueft_und_als_vorlage_wiederverwendet(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $run = $this->start($admin, "Maschine;Nummer;Platz\nLaser 1;1;Hauptwerk\n")->assertCreated()->json('data');
        $this->assertSame([], (array) $run['mapping'], 'Spaltennamen ohne bekannte Entsprechung werden nicht geraten');
        $url = "/api/v1/imports/{$run['id']}/mapping";
        $this->api($admin, 'PUT', $url, ['mapping' => ['serial_number' => 'Nummer']])->assertUnprocessable()->assertJsonValidationErrors(['mapping']);
        $this->api($admin, 'PUT', $url, ['mapping' => ['name' => 'Maschine', 'serial_number' => 'Maschine']])->assertUnprocessable();
        $this->api($admin, 'PUT', $url, ['mapping' => ['name' => 'Gibt es nicht']])->assertUnprocessable();
        $this->api($admin, 'PUT', $url, ['mapping' => ['name' => 'Maschine', 'unbekannt' => 'Nummer']])->assertUnprocessable();
        $this->api($admin, 'POST', "/api/v1/imports/{$run['id']}/run", ['dry_run' => true])->assertUnprocessable();
        $this->api($admin, 'PUT', $url, ['mapping' => ['name' => 'Maschine', 'serial_number' => 'Nummer', 'site' => 'Platz'], 'save_as' => 'Excel-Export Werk'])->assertOk()->assertJsonPath('data.mapping.site', 'Platz');
        $targets = $this->api($admin, 'GET', "/api/v1/imports/$run[id]/targets")->assertOk()->json('data');
        $this->assertContains('field:leistung', array_column($targets, 'key'));
        // zweiter Import mit gleichen Spalten übernimmt die Vorlage
        $tpl = $this->api($admin, 'GET', '/api/v1/import-templates')->assertOk()->json('data');
        $this->assertSame(['Excel-Export Werk'], array_column($tpl, 'name'));
        $second = $this->start($admin, "Maschine;Nummer;Platz;Bemerkung\nLaser 2;2;Hauptwerk;x\n")->assertCreated()->json('data');
        $applied = $this->api($admin, 'PUT', "/api/v1/imports/{$second['id']}/mapping", ['template_id' => $tpl[0]['id']])->assertOk();
        $this->assertSame(['name' => 'Maschine', 'serial_number' => 'Nummer', 'site' => 'Platz'], $applied->json('data.mapping'));
        // Vorlage mit fehlender Spalte: nur passende Zuordnungen
        $third = $this->start($admin, "Maschine;Nummer\nLaser 3;3\n")->assertCreated()->json('data');
        $this->assertSame(['name' => 'Maschine', 'serial_number' => 'Nummer'], $this->api($admin, 'PUT', "/api/v1/imports/{$third['id']}/mapping", ['template_id' => $tpl[0]['id']])->json('data.mapping'));
        $this->api($admin, 'POST', "/api/v1/imports/{$second['id']}/run", ['dry_run' => false])->assertStatus(202)->assertJsonPath('data.created_count', 1);
    }

    public function test_grosser_import_laeuft_stabil_und_abbruch_ist_moeglich(): void
    {
        // Standard 1000 Zeilen (schnell); die Belastungsprobe mit 5000 Zeilen: IMPORT_STRESS_ROWS=5000 php artisan test --filter=grosser_import
        $n = (int) (getenv('IMPORT_STRESS_ROWS') ?: 1000);
        $bad = intdiv($n, 50);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $rows = ['Bezeichnung;Seriennummer;Leistung (W)'];
        for ($i = 1; $i <= $n; $i++) {
            $rows[] = "Laser $i;SN-$i;".($i % 50 === 0 ? 'kaputt' : '10');
        }
        $run = $this->start($admin, implode("\n", $rows))->assertCreated()->json('data');
        $this->assertSame($n, $run['total_rows']);
        $t = microtime(true);
        $dry = $this->api($admin, 'POST', "/api/v1/imports/{$run['id']}/run", ['dry_run' => true])->assertStatus(202)->json('data');
        $this->assertSame([$n, $n - $bad, $bad], [$dry['processed'], $dry['created_count'], $dry['failed_count']]);
        $this->assertLessThan(120, microtime(true) - $t);
        $this->assertSame(0, $this->devices());
        $real = $this->api($admin, 'POST', "/api/v1/imports/{$run['id']}/run", ['dry_run' => false])->assertStatus(202)->json('data');
        $this->assertSame(['done', $n - $bad, $bad], [$real['status'], $real['created_count'], $real['failed_count']]);
        $this->assertSame($n - $bad, $this->devices());
        $this->assertCount(min(50, $bad), $real['error_sample'], 'Stichprobe der Fehler ist begrenzt, der Bericht enthält alle');
        $lines = substr_count($this->api($admin, 'GET', "/api/v1/imports/{$run['id']}/report")->streamedContent(), "\n");
        $this->assertSame($bad + 1, $lines);
        // Abbruch eines noch nicht fertigen Laufs
        $second = $this->start($admin, "Bezeichnung\nx\n")->assertCreated()->json('data');
        $this->api($admin, 'POST', "/api/v1/imports/{$second['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->api($admin, 'POST', "/api/v1/imports/{$second['id']}/cancel")->assertStatus(409);
    }

    public function test_lauf_bricht_zwischen_zeilen_ab_wenn_abgebrochen_wurde(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $rows = ['Bezeichnung;Leistung (W)'];
        for ($i = 1; $i <= 80; $i++) {
            $rows[] = "Laser $i;1";
        }
        $run = $this->start($admin, implode("\n", $rows))->assertCreated()->json('data');
        // Abbruch wird nach den ersten 25 Zeilen bemerkt: Ereignis beim Anlegen des 25. Geräts setzt den Status
        $n = 0;
        Device::created(function () use (&$n, $run) {
            if (++$n === 25) {
                \DB::table('import_runs')->where('id', $run['id'])->update(['status' => 'cancelled']);
            }
        });
        $r = $this->api($admin, 'POST', "/api/v1/imports/{$run['id']}/run", ['dry_run' => false])->assertStatus(202)->json('data');
        $this->assertSame('cancelled', $r['status']);
        $this->assertSame(25, $r['processed']);
        $this->assertSame(25, $this->devices());
        $this->assertTrue($r['has_report']);
    }

    public function test_liste_und_vorlagen_sind_mandanten_und_kundengetrennt(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $run = $this->start($admin, "Bezeichnung\nA\n")->assertCreated()->json('data');
        $this->api($admin, 'PUT', "/api/v1/imports/{$run['id']}/mapping", ['mapping' => ['name' => 'Bezeichnung'], 'save_as' => 'Meine Vorlage'])->assertOk();
        $this->assertSame([$run['id']], array_column($this->api($admin, 'GET', '/api/v1/imports')->assertOk()->json('data'), 'id'));
        $this->assertSame(['Meine Vorlage'], array_column($this->api($admin, 'GET', '/api/v1/import-templates')->json('data'), 'name'));
        $other = $this->user($this->b, SystemRole::TenantAdmin);
        $this->assertSame([], $this->api($other, 'GET', '/api/v1/imports')->assertOk()->json('data'));
        $this->assertSame([], $this->api($other, 'GET', '/api/v1/import-templates')->json('data'));
        $this->api($other, 'GET', "/api/v1/imports/{$run['id']}")->assertNotFound();
        $this->api($other, 'GET', "/api/v1/imports/{$run['id']}/report")->assertNotFound();
        // Vorlage eines anderen Mandanten ist nicht verwendbar
        $tpl = $this->api($admin, 'GET', '/api/v1/import-templates')->json('data.0.id');
        $mine = $this->start($admin, "Bezeichnung\nA\n")->json('data.id');
        $this->api($other, 'PUT', "/api/v1/imports/$mine/mapping", ['template_id' => $tpl])->assertNotFound();
        // Leserolle und Techniker haben keinen Zugriff
        $this->api($this->user($this->a, SystemRole::Technician), 'GET', '/api/v1/imports')->assertForbidden();
    }
}

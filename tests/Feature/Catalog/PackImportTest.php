<?php

namespace Tests\Feature\Catalog;

use App\Catalog\Pack\PackImporter;
use App\Enums\ReleaseStatus;
use App\Models\CatalogPackEntry;
use App\Models\DeadlineRuleVersion;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\Manufacturer;
use App\Models\ModelRevision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class PackImportTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    /** @return array<string, mixed> */
    private function pack(): array
    {
        return json_decode((string) file_get_contents(base_path('packs/example/pack.json')), true);
    }

    private function import(array $pack, bool $dry = false)
    {
        $this->context()->clear();

        return app(PackImporter::class)->import($pack, $dry);
    }

    public function test_import_legt_alles_global_als_entwurf_mit_quelle_an(): void
    {
        $r = $this->import($this->pack());
        $this->assertSame([], $r->errors);
        $this->assertSame(['created' => 5, 'updated' => 0, 'unchanged' => 0, 'locked' => 0], $r->counts);

        $this->actingAsSystem();
        $this->assertNull(Manufacturer::query()->firstOrFail()->tenant_id);
        $type = DeviceType::query()->firstOrFail();
        $version = DeviceTypeVersion::query()->where('device_type_id', $type->id)->firstOrFail();
        $this->assertSame([null, ReleaseStatus::Draft], [$version->tenant_id, $version->status]);
        $this->assertStringContainsString('internal, 2026-12-25', $version->source);
        $this->assertSame(3, $version->fields()->count());
        $rev = ModelRevision::query()->firstOrFail();
        $this->assertSame([ReleaseStatus::Draft, ['leistung' => 100, 'klasse' => 'a']], [$rev->status, $rev->technical_data]);
        $this->assertStringContainsString('2026-12-25', $rev->source);
        $this->assertSame(1, $rev->documents()->count());
        $rule = DeadlineRuleVersion::query()->firstOrFail();
        $this->assertSame([ReleaseStatus::Draft, 'internal'], [$rule->status, $rule->source_kind]);
        $this->assertNotSame('', $rule->source_text);
        // Alles global und Entwurf: nichts ist freigegeben
        $this->assertSame(0, DeviceTypeVersion::query()->where('status', 'approved')->count() + ModelRevision::query()->where('status', 'approved')->count() + DeadlineRuleVersion::query()->where('status', 'approved')->count());
    }

    public function test_import_ist_wiederholbar(): void
    {
        $this->import($this->pack());
        $again = $this->import($this->pack());
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 5, 'locked' => 0], $again->counts);
        $this->actingAsSystem();
        $this->assertSame([1, 1, 1, 1, 1, 5], [Manufacturer::query()->count(), DeviceType::query()->count(), DeviceModel::query()->count(), ModelRevision::query()->count(), DeadlineRuleVersion::query()->count(), CatalogPackEntry::query()->count()]);
    }

    public function test_geaenderter_entwurf_wird_aktualisiert_ohne_duplikate(): void
    {
        $this->import($this->pack());
        $pack = $this->pack();
        $pack['models'][0]['revision']['technical_data']['leistung'] = 250;
        $pack['models'][0]['variants'][] = ['name' => 'Plus'];
        $pack['device_types'][0]['fields'][] = ['key' => 'gewicht', 'type' => 'decimal', 'label' => 'Gewicht', 'unit' => 'kg'];
        $r = $this->import($pack);
        $this->assertSame(['created' => 0, 'updated' => 2, 'unchanged' => 3, 'locked' => 0], $r->counts);
        $this->actingAsSystem();
        $this->assertSame(250, ModelRevision::query()->firstOrFail()->technical_data['leistung'] + 0);
        $this->assertSame(2, DeviceModel::query()->firstOrFail()->variants()->count());
        $this->assertSame(1, ModelRevision::query()->count());
        $this->assertSame(4, DeviceTypeVersion::query()->firstOrFail()->fields()->count());
    }

    public function test_freigegebene_staende_werden_nie_ueberschrieben(): void
    {
        $this->import($this->pack());
        $this->actingAsSystem();
        DeviceTypeVersion::query()->firstOrFail()->forceFill(['status' => ReleaseStatus::Approved])->save();
        ModelRevision::query()->firstOrFail()->forceFill(['status' => ReleaseStatus::Approved])->save();
        $pack = $this->pack();
        $pack['device_types'][0]['fields'][] = ['key' => 'neu', 'type' => 'text', 'label' => 'Neu'];
        $pack['models'][0]['name'] = 'Beispielmodell 2';
        $r = $this->import($pack);
        $this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 3, 'locked' => 2], $r->counts);
        $this->assertCount(2, $r->warnings);
        $this->actingAsSystem();
        $this->assertSame(3, DeviceTypeVersion::query()->firstOrFail()->fields()->count());
        $this->assertSame('Beispielmodell 1', DeviceModel::query()->firstOrFail()->name);
    }

    public function test_probelauf_speichert_nichts(): void
    {
        $r = $this->import($this->pack(), true);
        $this->assertSame(5, $r->counts['created']);
        $this->actingAsSystem();
        $this->assertSame([0, 0, 0], [Manufacturer::query()->count(), DeviceType::query()->count(), CatalogPackEntry::query()->count()]);
    }

    public function test_eintraege_ohne_quelle_werden_abgelehnt_und_nichts_importiert(): void
    {
        foreach ([['device_types', 0, 'source'], ['models', 0, 'revision.source'], ['deadline_requirements', 0, 'source']] as [$section, $i, $path]) {
            $pack = $this->pack();
            $target = &$pack[$section][$i];
            foreach (explode('.', $path) as $k => $part) {
                if (str_contains($path, '.') && $k === 0) {
                    $target = &$target[$part];

                    continue;
                }
                unset($target[$part]);
            }
            unset($target);
            $r = $this->import($pack);
            $this->assertNotSame([], $r->errors, "$section ohne Quelle muss scheitern");
            $this->actingAsSystem();
            $this->assertSame(0, Manufacturer::query()->count(), 'Es darf nichts importiert werden');
        }
        $pack = $this->pack();
        $pack['deadline_requirements'][0]['source']['text'] = '';
        $this->assertNotSame([], $this->import($pack)->errors);
        $pack = $this->pack();
        $pack['deadline_requirements'][0]['source']['kind'] = 'gerücht';
        $this->assertNotSame([], $this->import($pack)->errors);
        $pack = $this->pack();
        $pack['deadline_requirements'][0]['source']['date'] = 'gestern';
        $this->assertNotSame([], $this->import($pack)->errors);
    }

    public function test_ungueltige_pakete(): void
    {
        $pack = $this->pack();
        $pack['models'][0]['device_type'] = 'gibt-es-nicht';
        $this->assertStringContainsString('gibt-es-nicht', implode(' ', $this->import($pack)->errors));
        $pack = $this->pack();
        $pack['manufacturers'][] = ['key' => 'hersteller', 'name' => 'Doppelt'];
        $this->assertNotSame([], $this->import($pack)->errors);
        $pack = $this->pack();
        $pack['device_types'][0]['fields'][0]['type'] = 'unbekannt';
        $this->assertNotSame([], $this->import($pack)->errors);
        $pack = $this->pack();
        $pack['deadline_requirements'][0]['rule']['time_value'] = null;
        $this->assertNotSame([], $this->import($pack)->errors);
        $this->assertNotSame([], $this->import(['pack' => ['id' => 'X']])->errors);
        $this->actingAsSystem();
        $this->assertSame(0, Manufacturer::query()->count());
    }

    public function test_namenskonflikt_mit_bestehendem_globalen_eintrag(): void
    {
        $this->actingAsSystem();
        Manufacturer::query()->create(['tenant_id' => null, 'name' => 'beispielhersteller']);
        $r = $this->import($this->pack());
        $this->assertNotSame([], $r->errors);
        $this->actingAsSystem();
        $this->assertSame(0, DeviceType::query()->count());
    }

    public function test_befehl(): void
    {
        $this->artisan('catalog:import-pack', ['file' => base_path('packs/example/pack.json'), '--dry-run' => true])->expectsOutputToContain('Probelauf: angelegt 5')->assertExitCode(0);
        $this->artisan('catalog:import-pack', ['file' => base_path('packs/example/pack.json')])->expectsOutputToContain('Import: angelegt 5')->assertExitCode(0);
        $this->artisan('catalog:import-pack', ['file' => base_path('packs/example/pack.json')])->expectsOutputToContain('unverändert 5')->assertExitCode(0);
        $this->artisan('catalog:import-pack', ['file' => '/nicht/da.json'])->assertExitCode(1);
    }
}

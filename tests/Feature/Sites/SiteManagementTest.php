<?php

namespace Tests\Feature\Sites;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Department;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Site;
use App\Models\SiteRoom;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class SiteManagementTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, Site> */
    private array $site = [];

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        foreach ([['a1', $this->a], ['a2', $this->a], ['b1', $this->b]] as [$n, $t]) {
            $this->org[$n] = Organization::factory()->create(['tenant_id' => $t->id, 'name' => "Kunde $n"]);
        }
        foreach ([['s1', 'a1', $this->a], ['s2', 'a1', $this->a], ['s3', 'a2', $this->a], ['sb', 'b1', $this->b]] as [$n, $o, $t]) {
            $this->site[$n] = Site::factory()->create(['tenant_id' => $t->id, 'organization_id' => $this->org[$o]->id, 'name' => "Standort $n"]);
        }
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    /** @param  string[]  $orgs */
    private function user(Tenant $t, SystemRole $role, array $orgs = [], string $locale = 'de'): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $t->id, 'locale' => $locale, 'organization_scope' => $orgs === [] ? OrganizationScope::All : OrganizationScope::Assigned]);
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

    private function responsible(Site $site, User $user): void
    {
        $this->actingAsSystem();
        $site->responsibles()->attach($user->id);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    public function test_standort_anlegen_aendern_loeschen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $r = $this->api($admin, 'POST', '/api/v1/sites', ['organization_id' => $this->org['a1']->id, 'name' => 'Praxis Mitte', 'code' => 'PM', 'city' => 'Leipzig'])->assertCreated();
        $id = $r->json('data.id');
        // Standardwerte Deutschland und Europe/Berlin, Zeitzone ist abrufbar
        $this->assertSame(['DE', 'Europe/Berlin'], [$r->json('data.country'), $r->json('data.timezone')]);
        $this->api($admin, 'GET', "/api/v1/sites/$id")->assertOk()->assertJsonPath('data.timezone', 'Europe/Berlin');

        $this->api($admin, 'PATCH', "/api/v1/sites/$id", ['timezone' => 'Europe/Vienna', 'holiday_calendar' => 'DE-BY', 'name' => 'Praxis Zentrum'])->assertOk()
            ->assertJsonPath('data.timezone', 'Europe/Vienna')->assertJsonPath('data.holiday_calendar', 'DE-BY');

        // Eingaben prüfen: Zeitzone, Land, Kalender, doppeltes Kürzel, Kundenwechsel verboten, Pflichtfelder
        $this->api($admin, 'PATCH', "/api/v1/sites/$id", ['timezone' => 'Mars/Olympus'])->assertStatus(422)->assertJsonValidationErrors(['timezone']);
        $this->api($admin, 'PATCH', "/api/v1/sites/$id", ['country' => 'FR'])->assertStatus(422)->assertJsonValidationErrors(['country']);
        $this->api($admin, 'PATCH', "/api/v1/sites/$id", ['holiday_calendar' => 'XX'])->assertStatus(422);
        $this->api($admin, 'PATCH', "/api/v1/sites/$id", ['organization_id' => $this->org['a2']->id])->assertStatus(422);
        $this->api($admin, 'POST', '/api/v1/sites', [])->assertStatus(422)->assertJsonValidationErrors(['organization_id', 'name']);
        $this->api($admin, 'POST', '/api/v1/sites', ['organization_id' => $this->org['a1']->id, 'name' => 'Doppelt', 'code' => 'PM'])->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->api($admin, 'POST', '/api/v1/sites', ['organization_id' => $this->org['a2']->id, 'name' => 'Anderer Kunde', 'code' => 'PM'])->assertCreated(); // Kürzel gilt je Kunde

        // Kunde eines anderen Mandanten ist unbekannt
        $this->api($admin, 'POST', '/api/v1/sites', ['organization_id' => $this->org['b1']->id, 'name' => 'Fremd'])->assertStatus(422)->assertJsonValidationErrors(['organization_id']);

        // Löschen entfernt Räume und Abteilungen mit
        $this->api($admin, 'POST', "/api/v1/sites/$id/rooms", ['name' => 'Raum 1'])->assertCreated();
        $this->api($admin, 'POST', "/api/v1/sites/$id/departments", ['name' => 'Abteilung 1'])->assertCreated();
        $this->api($admin, 'DELETE', "/api/v1/sites/$id")->assertNoContent();
        $this->api($admin, 'GET', "/api/v1/sites/$id")->assertNotFound();
        $this->actingAsSystem();
        $this->assertSame(0, SiteRoom::query()->where('site_id', $id)->count() + Department::query()->where('site_id', $id)->count());
        $this->context()->leaveSystem();

        // Änderungen sind im Protokoll
        $events = array_column($this->api($admin, 'GET', "/api/v1/audit-events?subject_id=$id")->json('data'), 'event');
        $this->assertEqualsCanonicalizing(['model.created', 'model.updated', 'model.deleted'], array_unique($events));
    }

    public function test_eingabesprache_standard_und_ueberschreibung(): void
    {
        $tr = $this->user($this->a, SystemRole::TenantAdmin, [], 'tr');
        $default = $this->api($tr, 'POST', '/api/v1/sites', ['organization_id' => $this->org['a1']->id, 'name' => 'Merkez'])->assertCreated();
        $this->assertSame('tr', $default->json('data.content_language'), 'Standard = Sprache des Benutzers');
        $override = $this->api($tr, 'POST', '/api/v1/sites', ['organization_id' => $this->org['a1']->id, 'name' => 'Zentrale', 'content_language' => 'de'])->assertCreated();
        $this->assertSame('de', $override->json('data.content_language'));
        $room = $this->api($tr, 'POST', "/api/v1/sites/{$default->json('data.id')}/rooms", ['name' => 'Oda 1'])->assertCreated();
        $this->assertSame('tr', $room->json('data.content_language'));
        $this->api($tr, 'POST', '/api/v1/sites', ['organization_id' => $this->org['a1']->id, 'name' => 'X', 'content_language' => 'fr'])->assertStatus(422);

        $this->actingAsSystem();
        $this->assertSame('tr', Site::query()->findOrFail($default->json('data.id'))->contentLanguage()->value);
    }

    public function test_raeume_und_abteilungen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $s = $this->site['s1']->id;
        $room = $this->api($admin, 'POST', "/api/v1/sites/$s/rooms", ['name' => 'Röntgenraum'])->assertCreated()->json('data.id');
        $dep = $this->api($admin, 'POST', "/api/v1/sites/$s/departments", ['name' => 'Radiologie'])->assertCreated()->json('data.id');
        $this->assertSame(['Röntgenraum'], array_column($this->api($admin, 'GET', "/api/v1/sites/$s/rooms")->json('data'), 'name'));
        $this->api($admin, 'PATCH', "/api/v1/rooms/$room", ['name' => 'Röntgen 2'])->assertOk()->assertJsonPath('data.name', 'Röntgen 2');
        $this->api($admin, 'PATCH', "/api/v1/departments/$dep", ['name' => ''])->assertStatus(422);
        $this->api($admin, 'POST', "/api/v1/sites/$s/rooms", [])->assertStatus(422);
        $this->api($admin, 'DELETE', "/api/v1/rooms/$room")->assertNoContent();
        $this->api($admin, 'DELETE', "/api/v1/departments/$dep")->assertNoContent();
        $this->assertSame([], $this->api($admin, 'GET', "/api/v1/sites/$s/rooms")->json('data'));
        // Raum erbt Mandant und Kunde vom Standort
        $this->actingAsSystem();
        $created = SiteRoom::query()->withTrashed()->findOrFail($room);
        $this->assertSame([$this->a->id, $this->org['a1']->id], [$created->tenant_id, $created->organization_id]);
    }

    public function test_liste_nur_eigener_kunde_und_verantwortliche(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $names = fn (User $u, string $q = '') => array_column($this->api($u, 'GET', '/api/v1/sites'.$q)->assertOk()->json('data'), 'name');
        $this->assertEqualsCanonicalizing(['Standort s1', 'Standort s2', 'Standort s3'], $names($admin));
        $this->assertEqualsCanonicalizing(['Standort s1', 'Standort s2'], $names($admin, '?organization_id='.$this->org['a1']->id));

        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->assertEqualsCanonicalizing(['Standort s1', 'Standort s2'], $names($ca));
        $emp = $this->user($this->a, SystemRole::Employee, ['a2']);
        $this->assertSame(['Standort s3'], $names($emp));
        $none = $this->user($this->a, SystemRole::Employee, [], 'de');
        $this->actingAsSystem();
        UserOrganization::query()->where('user_id', $none->id)->delete();
        User::query()->whereKey($none->id)->update(['organization_scope' => 'assigned']);
        $this->context()->leaveSystem();
        $this->assertSame([], $names($none->fresh()), 'ohne Kundenzuordnung keine Standorte');

        // Standortleiter: nur Standorte, für die er verantwortlich ist
        $mgr = $this->user($this->a, SystemRole::SiteManager, ['a1']);
        $this->assertSame([], $names($mgr));
        $this->responsible($this->site['s1'], $mgr);
        $this->assertSame(['Standort s1'], $names($mgr));
    }

    public function test_standortbezogene_berechtigung_des_standortleiters(): void
    {
        $mgr = $this->user($this->a, SystemRole::SiteManager, ['a1']);
        $this->responsible($this->site['s1'], $mgr);
        $s1 = $this->site['s1']->id;
        $s2 = $this->site['s2']->id;

        $this->api($mgr, 'GET', "/api/v1/sites/$s1")->assertOk();
        $this->api($mgr, 'GET', "/api/v1/sites/$s2")->assertForbidden();
        $this->api($mgr, 'PATCH', "/api/v1/sites/$s1", ['city' => 'Dresden'])->assertOk();
        $this->api($mgr, 'PATCH', "/api/v1/sites/$s2", ['city' => 'Dresden'])->assertForbidden();
        $this->api($mgr, 'POST', "/api/v1/sites/$s1/rooms", ['name' => 'Raum'])->assertCreated();
        $this->api($mgr, 'POST', "/api/v1/sites/$s2/rooms", ['name' => 'Raum'])->assertForbidden();
        $this->api($mgr, 'GET', "/api/v1/sites/$s2/rooms")->assertForbidden();
        // Anlegen, Löschen und Verantwortliche ändern bleiben der Verwaltung vorbehalten
        $this->api($mgr, 'POST', '/api/v1/sites', ['organization_id' => $this->org['a1']->id, 'name' => 'Neu'])->assertForbidden();
        $this->api($mgr, 'DELETE', "/api/v1/sites/$s1")->assertForbidden();
        $this->api($mgr, 'PUT', "/api/v1/sites/$s1/responsibles", ['user_ids' => [$mgr->id]])->assertForbidden();
        // Kunde a2 ist nicht zugänglich
        $this->api($mgr, 'GET', "/api/v1/sites/{$this->site['s3']->id}")->assertNotFound();
    }

    public function test_nur_verwaltende_rollen_aendern(): void
    {
        foreach ([SystemRole::Employee, SystemRole::Technician, SystemRole::ReadOnly, SystemRole::ServiceLead] as $role) {
            $u = $this->user($this->a, $role, ['a1']);
            $this->api($u, 'GET', '/api/v1/sites')->assertOk();
            $this->api($u, 'POST', '/api/v1/sites', ['organization_id' => $this->org['a1']->id, 'name' => 'X'])->assertForbidden();
            $this->api($u, 'PATCH', "/api/v1/sites/{$this->site['s1']->id}", ['name' => 'X'])->assertForbidden();
            $this->api($u, 'DELETE', "/api/v1/sites/{$this->site['s1']->id}")->assertForbidden();
        }
    }

    public function test_verantwortliche_personen(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $mgr = $this->user($this->a, SystemRole::SiteManager, ['a1']);
        $other = $this->user($this->a, SystemRole::SiteManager, ['a2']);
        $all = $this->user($this->a, SystemRole::ServiceLead);
        $foreign = $this->user($this->b, SystemRole::SiteManager);
        $url = "/api/v1/sites/{$this->site['s1']->id}/responsibles";

        $r = $this->api($admin, 'PUT', $url, ['user_ids' => [$mgr->id, $all->id]])->assertOk();
        $this->assertEqualsCanonicalizing([$mgr->id, $all->id], array_column($r->json('data.responsibles'), 'id'));
        // Benutzer ohne Zugriff auf den Kunden, fremder Mandant, unbekannt, ungültig
        $this->api($admin, 'PUT', $url, ['user_ids' => [$other->id]])->assertStatus(422)->assertJsonValidationErrors(['user_ids']);
        $this->api($admin, 'PUT', $url, ['user_ids' => [$foreign->id]])->assertStatus(422);
        $this->api($admin, 'PUT', $url, ['user_ids' => ['kein-uuid']])->assertStatus(422);
        $this->api($admin, 'PUT', $url, [])->assertStatus(422);
        $this->assertCount(2, $this->api($admin, 'GET', "/api/v1/sites/{$this->site['s1']->id}")->json('data.responsibles'), 'abgelehnte Änderungen ändern nichts');

        $this->api($admin, 'PUT', $url, ['user_ids' => []])->assertOk()->assertJsonCount(0, 'data.responsibles');
        $events = array_column($this->api($admin, 'GET', '/api/v1/audit-events?event=site.responsibles_changed')->json('data'), 'event');
        $this->assertCount(2, $events);
    }

    public function test_fremder_mandant_und_kunde_unerreichbar(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $this->api($admin, 'GET', "/api/v1/sites/{$this->site['sb']->id}")->assertNotFound();
        $this->api($admin, 'DELETE', "/api/v1/sites/{$this->site['sb']->id}")->assertNotFound();
        $ca = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->api($ca, 'GET', "/api/v1/sites/{$this->site['s3']->id}")->assertNotFound();
        $this->api($ca, 'POST', '/api/v1/sites', ['organization_id' => $this->org['a2']->id, 'name' => 'Fremder Kunde'])->assertStatus(422);
    }
}

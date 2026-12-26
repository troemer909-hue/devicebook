<?php

namespace Tests\Isolation;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use App\Policies\OrganizationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/**
 * Isolationstestsuite (DB-017): erkennt neue Routen automatisch und prüft Mandanten- und Kundentrennung.
 * Eine neue API-Route ohne Eintrag im IsolationCatalog lässt die CI fehlschlagen.
 */
class IsolationSuiteTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    public function test_jede_api_route_hat_einen_isolationsnachweis(): void
    {
        $katalog = array_keys(IsolationCatalog::entries());
        $fehlend = array_values(array_diff(IsolationProbe::apiRoutes(), $katalog));
        $this->assertSame([], $fehlend, "Routen ohne Eintrag im IsolationCatalog (tests/Isolation):\n".implode("\n", $fehlend));
    }

    public function test_katalog_enthaelt_keine_veralteten_eintraege(): void
    {
        $veraltet = array_values(array_diff(array_keys(IsolationCatalog::entries()), IsolationProbe::apiRoutes()));
        $this->assertSame([], $veraltet, "Katalogeinträge ohne Route:\n".implode("\n", $veraltet));
    }

    public function test_eintraege_sind_vollstaendig_und_nachweise_existieren(): void
    {
        foreach (IsolationCatalog::entries() as $key => $e) {
            $this->assertContains($e['type'], ['public', 'self', 'probe', 'list', 'platform', 'tenant'], $key);
            if ($e['type'] === 'public') {
                $this->assertNotEmpty($e['reason'] ?? '', "$key braucht eine Begründung");
            }
            if (in_array($e['type'], ['self', 'list', 'platform'], true)) {
                [$class, $method] = explode('::', $e['test'] ?? '::');
                $this->assertTrue(class_exists($class) && method_exists($class, $method), "$key: Nachweis {$e['test']} existiert nicht");
                $this->assertTrue((new ReflectionMethod($class, $method))->isPublic());
            }
        }
    }

    public function test_routen_mit_pfadparametern_sind_als_probe_gefuehrt_und_haben_fixtures(): void
    {
        $this->assertNotEmpty(IsolationFixtures::creators());
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/') || $route->parameterNames() === []) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $m) {
                $this->assertContains(IsolationCatalog::entries()["$m {$route->uri()}"]['type'] ?? null, ['probe', 'platform', 'tenant'], "$m {$route->uri()} hat Pfadparameter und muss Typ probe oder platform haben");
            }
            foreach ($route->parameterNames() as $p) {
                $this->assertArrayHasKey($p, IsolationFixtures::creators(), "Fixture für Parameter {{$p}} fehlt");
            }
        }
    }

    /** Die Probe-Mechanik selbst: eine geschützte Route besteht, eine undichte wird erkannt. */
    public function test_probe_erkennt_undichte_und_geschuetzte_routen(): void
    {
        app(PermissionSync::class)->handle();
        [$tenantA, $orgA1, $orgA2, $tenantB, $userB, $customerA2] = $this->seed2();

        Route::middleware(['api', 'auth:sanctum', 'tenant.context', 'access:authenticated'])->group(function () {
            Route::get('/api/_probe/sicher/{organization}', fn (string $organization) => Organization::query()->findOrFail($organization));
            // undicht: umgeht die Basisschicht
            Route::get('/api/_probe/undicht/{organization}', fn (string $organization) => Organization::withoutGlobalScopes()->findOrFail($organization));
        });
        $routes = collect(Route::getRoutes()->getRoutes())->keyBy(fn ($r) => $r->uri());

        $call = fn (User $u) => function (string $method, string $uri) use ($u) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $this->context()->clear();
            $this->context()->leaveSystem();

            return $this->actingAs($u, 'web')->json($method, $uri);
        };

        foreach ([[$userB, 'Mandant B'], [$customerA2, 'Kunde A2']] as [$angreifer, $label]) {
            $ok = IsolationProbe::violations($routes['api/_probe/sicher/{organization}'], 'GET', ['organization' => $orgA1->id], [$orgA1->name], $call($angreifer), $label);
            $this->assertSame([], $ok, implode("\n", $ok));
        }
        $leak = IsolationProbe::violations($routes['api/_probe/undicht/{organization}'], 'GET', ['organization' => $orgA1->id], [$orgA1->name], $call($userB), 'Mandant B');
        $this->assertNotEmpty($leak, 'Undichte Route wurde nicht erkannt');
    }

    /** Probe aller Routen mit Pfadparametern: fremder Mandant und fremder Kunde dürfen nichts erreichen. */
    public function test_probe_routen_verweigern_fremden_mandanten_und_kunden(): void
    {
        // Die Probe ruft jede Route mehrfach auf; die Ratenbegrenzung wird an anderer Stelle geprüft (SecurityBaselineTest).
        config(['security.rate_limits.api' => 100000]);
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $a1 = Organization::factory()->create(['tenant_id' => $a->id, 'name' => 'Alpha-Kunde']);
        $a2 = Organization::factory()->create(['tenant_id' => $a->id, 'name' => 'Beta-Kunde']);

        $mk = function (Tenant $t, SystemRole $role, ?Organization $org) {
            $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => $org ? OrganizationScope::Assigned : OrganizationScope::All]);
            if ($org) {
                UserOrganization::create(['user_id' => $u->id, 'organization_id' => $org->id]);
            }
            $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);

            return $u->fresh();
        };
        $attackers = ['Mandant B' => $mk($b, SystemRole::TenantAdmin, null), 'Kunde A2' => $mk($a, SystemRole::CustomerAdmin, $a2)];
        $owner = $mk($a, SystemRole::TenantAdmin, null);

        $probeKeys = array_keys(array_filter(IsolationCatalog::entries(), fn ($e) => in_array($e['type'], ['probe', 'tenant'], true)));
        $this->assertNotEmpty($probeKeys);
        $violations = [];
        $call = fn (User $u, array $body = []) => function (string $method, string $uri) use ($u, $body) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $this->context()->clear();
            $this->context()->leaveSystem();

            // Upload-Routen: Dateien stehen unter „__files“ und werden als Multipart gesendet
            if (isset($body['__files'])) {
                return $this->actingAs($u, 'web')->call($method, $uri, [], [], $body['__files'], ['HTTP_ACCEPT' => 'application/json']);
            }

            return $this->actingAs($u, 'web')->json($method, $uri, $body);
        };

        foreach ($probeKeys as $key) {
            [$method, $uri] = explode(' ', $key, 2);
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array($method, $r->methods(), true));
            $this->assertNotNull($route, $key);
            $this->actingAsSystem();
            $ids = [];
            $markers = [];
            foreach ($route->parameterNames() as $param) {
                $made = IsolationFixtures::creators()[$param]($a, $a1);
                $ids[$param] = $made['id'];
                $markers[] = $made['marker'];
            }
            $body = IsolationFixtures::payload($key, $ids, $a1);
            // Typ „tenant“: mandantsweite Daten ohne Kundenbezug (z. B. Katalog) – Kunden desselben Mandanten dürfen lesen, nur fremde Mandanten nicht
            $who = IsolationCatalog::entries()[$key]['type'] === 'tenant' ? ['Mandant B' => $attackers['Mandant B']] : $attackers;
            foreach ($who as $label => $attacker) {
                $violations = array_merge($violations, IsolationProbe::violations($route, $method, $ids, $markers, $call($attacker, $body), $label));
            }
            // Gegenprobe: der berechtigte Eigentümer erreicht die Route (die Probe scheitert also nicht an einem falschen Aufruf)
            $ok = $call($owner, $body)($method, '/'.str_replace(array_map(fn ($n) => '{'.$n.'}', array_keys($ids)), array_values($ids), $uri));
            $this->assertContains($ok->getStatusCode(), [200, 201, 202, 204], "$key: Eigentümer erreicht die Route nicht ({$ok->getStatusCode()}) ".substr((string) $ok->getContent(), 0, 600));
        }
        $this->assertSame([], $violations, implode("\n", $violations));
    }

    /** Routen der Plattformverwaltung: Benutzer jedes Mandanten (auch des betroffenen) werden abgewiesen. */
    public function test_plattformrouten_weisen_mandantenbenutzer_ab(): void
    {
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $a1 = Organization::factory()->create(['tenant_id' => $a->id]);
        $mk = function (Tenant $t, SystemRole $role) {
            $u = User::factory()->create(['tenant_id' => $t->id, 'organization_scope' => OrganizationScope::All]);
            $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);

            return $u->fresh();
        };
        $attackers = ['Admin Mandant A' => $mk($a, SystemRole::TenantAdmin), 'Admin Mandant B' => $mk($b, SystemRole::TenantAdmin), 'Kundenadmin A' => $mk($a, SystemRole::CustomerAdmin)];
        $keys = array_keys(array_filter(IsolationCatalog::entries(), fn ($e) => $e['type'] === 'platform'));
        $this->assertNotEmpty($keys);

        $violations = [];
        foreach ($keys as $key) {
            [$method, $uri] = explode(' ', $key, 2);
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array($method, $r->methods(), true));
            $this->assertNotNull($route, $key);
            $this->actingAsSystem();
            $ids = [];
            $markers = [];
            foreach ($route->parameterNames() as $param) {
                $made = IsolationFixtures::creators()[$param]($a, $a1);
                $ids[$param] = $made['id'];
                $markers[] = $made['marker'];
            }
            foreach ($attackers as $label => $attacker) {
                $violations = array_merge($violations, IsolationProbe::violations($route, $method, $ids, $markers, function (string $m, string $u) use ($attacker) {
                    $this->flushSession();
                    $this->app['auth']->forgetGuards();
                    $this->context()->clear();
                    $this->context()->leaveSystem();

                    return $this->actingAs($attacker, 'web')->json($m, $u, ['plan' => 'voll', 'name' => 'x', 'expires_at' => null]);
                }, $label));
            }
        }
        $this->assertSame([], $violations, implode("\n", $violations));
    }

    /** @return array{Tenant, Organization, Organization, Tenant, User, User} */
    private function seed2(): array
    {
        $this->actingAsSystem();
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $a1 = Organization::factory()->create(['tenant_id' => $a->id, 'name' => 'Praxis Alpha Geheim']);
        $a2 = Organization::factory()->create(['tenant_id' => $a->id, 'name' => 'Praxis Beta']);
        $userB = User::factory()->create(['tenant_id' => $b->id, 'organization_scope' => OrganizationScope::All]);
        $kunde = User::factory()->create(['tenant_id' => $a->id, 'organization_scope' => OrganizationScope::Assigned]);
        UserOrganization::create(['user_id' => $kunde->id, 'organization_id' => $a2->id]);
        foreach ([$userB, $kunde] as $u) {
            $u->roles()->attach(Role::query()->where('key', SystemRole::CustomerAdmin->value)->firstOrFail()->id);
        }
        Gate::policy(Organization::class, OrganizationPolicy::class);

        return [$a, $a1, $a2, $b, $userB->fresh(), $kunde->fresh()];
    }
}

<?php

namespace Tests\Feature\Devices;

use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\DeviceQrToken;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-052: QR-Token und Auflösung. */
class DeviceQrTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    protected function setUp(): void
    {
        parent::setUp();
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

    private function attach(User $u, string $parent, string $child, array $extra = [])
    {
        return $this->api($u, 'POST', "/api/v1/devices/$parent/components", ['child_device_id' => $child, ...$extra]);
    }

    private function issue(User $u, string $device)
    {
        return $this->api($u, 'POST', "/api/v1/devices/$device/qr-tokens");
    }

    private function resolve(User $u, string $token)
    {
        return $this->api($u, 'POST', '/api/v1/qr/resolve', ['token' => $token]);
    }

    public function test_token_hat_mindestens_128_bit_wird_nur_als_hash_gespeichert_und_url_enthaelt_keine_kennung(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->device();
        $r = $this->issue($admin, $d)->assertCreated();
        $token = $r->json('data.token');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $token); // 256 Bit
        $this->assertGreaterThanOrEqual(128, strlen(base64_decode(strtr($token, '-_', '+/').'=')) * 8);
        $url = $r->json('data.url');
        $this->assertStringEndsWith('/q/'.$token, $url);
        foreach ([$d, $this->a->id, $this->org['a1']->id, $this->a->slug] as $secret) {
            $this->assertStringNotContainsString((string) $secret, $url);
        }
        // Nur der Hash liegt in der Datenbank
        $this->actingAsSystem();
        $row = DB::table('device_qr_tokens')->first();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertStringNotContainsString($token, json_encode((array) $row));
        $this->context()->leaveSystem();
        // Spätere Abrufe zeigen den Klartext nie wieder
        $list = $this->api($admin, 'GET', "/api/v1/devices/$d/qr-tokens")->assertOk();
        $this->assertStringNotContainsString($token, $list->getContent());
        $this->assertArrayNotHasKey('token', $list->json('data.0'));
        $this->assertArrayNotHasKey('token_hash', $list->json('data.0'));
        // Token sind nicht erratbar: viele Ausstellungen, keine Dublette
        $seen = [$token => true];
        for ($i = 0; $i < 20; $i++) {
            $x = $this->issue($admin, $this->device())->assertCreated()->json('data.token');
            $this->assertArrayNotHasKey($x, $seen);
            $seen[$x] = true;
        }
    }

    public function test_aufloesung_nach_anmeldung_liefert_nur_die_geraetekennung(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->device();
        $token = $this->issue($admin, $d)->json('data.token');
        $this->assertSame(['data' => ['device_id' => $d]], $this->resolve($admin, $token)->assertOk()->json());
        // Nicht angemeldet: keine Auskunft
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/qr/resolve', ['token' => $token])->assertUnauthorized();
        // Kunde mit Zugriff darf, Kunde ohne Zugriff erhält die neutrale Antwort
        $this->resolve($this->user($this->a, SystemRole::Employee, ['a1']), $token)->assertOk();
        $this->resolve($this->user($this->a, SystemRole::Employee, ['a2']), $token)->assertNotFound();
        // Standortleiter ohne Verantwortung für den Standort
        $this->resolve($this->user($this->a, SystemRole::SiteManager, ['a1']), $token)->assertNotFound();
    }

    public function test_fremde_deaktivierte_und_unbekannte_token_liefern_dieselbe_neutrale_antwort(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $other = $this->user($this->b, SystemRole::TenantAdmin);
        $d = $this->device();
        $token = $this->issue($admin, $d)->json('data.token');
        $tokenId = $this->api($admin, 'GET', "/api/v1/devices/$d/qr-tokens")->json('data.0.id');
        $neutral = __('devices.qr_neutral');

        $foreign = $this->resolve($other, $token)->assertNotFound();
        $unknown = $this->resolve($admin, rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='))->assertNotFound();
        $garbage = $this->resolve($admin, 'kein-token')->assertNotFound();
        $empty = $this->api($admin, 'POST', '/api/v1/qr/resolve', [])->assertNotFound();
        $this->api($admin, 'POST', "/api/v1/qr-tokens/$tokenId/deactivate", ['reason' => 'Etikett verloren'])->assertOk()->assertJsonPath('data.status', 'deactivated');
        $deactivated = $this->resolve($admin, $token)->assertNotFound();
        foreach ([$foreign, $unknown, $garbage, $empty, $deactivated] as $r) {
            $this->assertSame(['message' => $neutral], $r->json(), 'Antworten dürfen sich nicht unterscheiden');
        }
        $this->assertStringNotContainsString($d, $deactivated->getContent());
        $this->api($admin, 'POST', "/api/v1/qr-tokens/$tokenId/deactivate", ['reason' => 'nochmal'])->assertUnprocessable();
        $this->api($other, 'POST', "/api/v1/qr-tokens/$tokenId/deactivate", ['reason' => 'x'])->assertNotFound();
    }

    public function test_ausstellen_neu_ausstellen_und_rechte(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $d = $this->device();
        $first = $this->issue($admin, $d)->assertCreated()->json('data.token');
        $this->issue($admin, $d)->assertUnprocessable(); // schon aktiv
        $this->api($admin, 'POST', "/api/v1/devices/$d/qr-tokens/reissue", [])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $second = $this->api($admin, 'POST', "/api/v1/devices/$d/qr-tokens/reissue", ['reason' => 'Etikett beschädigt'])->assertCreated()->json('data.token');
        $this->assertNotSame($first, $second);
        $this->resolve($admin, $first)->assertNotFound(); // altes Etikett ungültig
        $this->resolve($admin, $second)->assertOk();
        $list = $this->api($admin, 'GET', "/api/v1/devices/$d/qr-tokens")->json('data');
        $this->assertEqualsCanonicalizing(['deactivated', 'active'], array_column($list, 'status'));
        $employee = $this->user($this->a, SystemRole::Employee, ['a1']);
        $this->issue($employee, $d)->assertForbidden();
        $this->api($employee, 'GET', "/api/v1/devices/$d/qr-tokens")->assertOk();
        // Außer Betrieb: keine neuen Token
        $this->api($admin, 'POST', "/api/v1/devices/$d/decommission", ['date' => '2026-01-01', 'reason' => 'x'])->assertOk();
        $this->api($admin, 'POST', "/api/v1/devices/$d/qr-tokens/reissue", ['reason' => 'x'])->assertUnprocessable();
        $this->actingAsSystem();
        $this->assertSame(2, AuditEvent::query()->where('event', 'device.qr_issued')->where('subject_id', $d)->count());
        $this->assertSame(1, AuditEvent::query()->where('event', 'device.qr_deactivated')->where('subject_id', $d)->count());
        $this->context()->leaveSystem();
        $this->actingAsSystem();
        $this->expectException(\LogicException::class);
        DeviceQrToken::query()->firstOrFail()->delete();
    }

    public function test_aufloesung_ist_begrenzt(): void
    {
        config(['security.rate_limits.qr' => 3]);
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        for ($i = 0; $i < 3; $i++) {
            $this->resolve($admin, 'x'.$i)->assertNotFound();
        }
        $this->resolve($admin, 'x4')->assertStatus(429);
    }
}

<?php

namespace Tests\Feature\Ai;

use App\Ai\AnthropicProvider;
use App\Ai\TranslationProvider;
use App\Audit\AuditEvent;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\License;
use App\Models\LicenseFeature;
use App\Models\Organization;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\Tenant;
use App\Models\Translation;
use App\Models\User;
use App\Models\UserOrganization;
use App\Modules\LicenseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\Support\FakeTranslationProvider;
use Tests\TestCase;

/** DB-095: KI-Übersetzung – nur auf Anforderung, Freigaben, Zwischenspeicher, Kontingent, Fehler, Datensparsamkeit. */
class TranslationTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, Device> */
    private array $dev = [];

    private FakeTranslationProvider $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = new FakeTranslationProvider;
        $this->app->instance(TranslationProvider::class, $this->fake);
        config(['security.rate_limits.api' => 100000]);
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
        $this->org['a1'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->org['a2'] = Organization::factory()->create(['tenant_id' => $this->a->id]);
        $this->org['b1'] = Organization::factory()->create(['tenant_id' => $this->b->id]);
        $this->dev['a1'] = IsolationFixtures::device($this->a, $this->org['a1']);
        $this->dev['a2'] = IsolationFixtures::device($this->a, $this->org['a2']);
        $this->dev['b1'] = IsolationFixtures::device($this->b, $this->org['b1']);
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

    private function req(User $user, string $method, string $uri, array $body = [])
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();

        return $this->actingAs($user->fresh(), 'web')->json($method, $uri, $body);
    }

    /** Wie req(), aber als Multipart für Uploads. */
    private function asUser(User $u)
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->context()->clear();

        return $this->actingAs($u->fresh(), 'web');
    }

    private function create(User $user, string $device = 'a1', array $extra = []): string
    {
        return (string) $this->req($user, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev[$device]->id, 'title' => 'Handstück defekt', 'description' => 'Zeigt Fehler 12'] + $extra)->assertCreated()->json('data.id');
    }

    private function setStatus(string $id, string $status, array $extra = []): void
    {
        $this->actingAsSystem();
        ServiceRequest::query()->whereKey($id)->update(['status' => $status] + $extra);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function open(bool $licensed = true, bool $approved = true): void
    {
        config(['ai.translation.enabled' => $approved, 'ai.translation.privacy_approved' => $approved]);
        app(LicenseService::class)->forget($this->a->id);
        if ($licensed) {
            $this->actingAsSystem();
            $l = License::query()->create(['tenant_id' => $this->a->id, 'plan' => 'voll', 'starts_at' => now()->subDay(), 'expires_at' => null]);
            LicenseFeature::query()->create(['license_id' => $l->id, 'feature' => 'ai_translation']);
            $this->context()->leaveSystem();
            $this->context()->clear();
        }
    }

    private function enable(): void
    {
        $this->req($this->user($this->a, SystemRole::TenantAdmin), 'PUT', '/api/v1/settings/ai-translation', ['enabled' => true, 'consent' => true])->assertOk();
    }

    private function request(User $by, string $title = 'Defekt', ?string $lang = 'de'): string
    {
        $id = $this->req($by, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => $title, 'description' => 'Das Handstück zeigt Fehler 12.'])->assertCreated()->json('data.id');
        $this->actingAsSystem();
        ServiceRequest::query()->whereKey($id)->update(['content_language' => $lang]);
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $id;
    }

    public function test_aktivierung_braucht_lizenz_freigabe_und_zustimmung(): void
    {
        $admin = $this->user($this->a, SystemRole::TenantAdmin);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $s = $this->req($admin, 'GET', '/api/v1/settings/ai-translation')->assertOk()->json('data');
        $this->assertFalse($s['enabled'], 'standardmäßig aus');
        $this->assertFalse($s['usable']);
        $this->assertStringContainsString('ausschließlich der angeforderte Text', $s['consent_notice']);
        $this->req($admin, 'PUT', '/api/v1/settings/ai-translation', ['enabled' => true, 'consent' => true])->assertUnprocessable()->assertJsonValidationErrors('enabled');
        $this->open(licensed: true, approved: false);
        $this->req($admin, 'PUT', '/api/v1/settings/ai-translation', ['enabled' => true, 'consent' => true])->assertUnprocessable();
        config(['ai.translation.enabled' => true, 'ai.translation.privacy_approved' => true]);
        $this->req($admin, 'PUT', '/api/v1/settings/ai-translation', ['enabled' => true])->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->req($lead, 'PUT', '/api/v1/settings/ai-translation', ['enabled' => true, 'consent' => true])->assertForbidden();
        $on = $this->req($admin, 'PUT', '/api/v1/settings/ai-translation', ['enabled' => true, 'consent' => true])->assertOk()->json('data');
        $this->assertTrue($on['usable']);
        $this->assertNotNull($on['consent_at']);
        $this->assertSame(1, AuditEvent::query()->where('event', 'ai.translation_configured')->count());
        $this->req($admin, 'PUT', '/api/v1/settings/ai-translation', ['enabled' => false])->assertOk()->assertJsonPath('data.usable', false);
    }

    public function test_nur_auf_anforderung_mit_zwischenspeicher_und_ohne_fremde_texte(): void
    {
        $this->open();
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $other = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $id = $this->request($customer);
        $body = ['source_type' => 'service_request', 'source_id' => $id, 'field' => 'description', 'target_language' => 'en'];
        // ohne Aktivierung: nichts übersetzt, nichts gesendet
        $this->req($customer, 'POST', '/api/v1/translations', $body)->assertForbidden();
        $this->assertSame([], $this->fake->calls);
        $this->enable();
        $this->assertSame([], $this->fake->calls, 'Aktivieren übersetzt nichts von selbst');
        $this->assertSame([], $this->req($customer, 'GET', "/api/v1/service-requests/$id")->json('data.translations') ?? []);

        $first = $this->req($customer, 'POST', '/api/v1/translations', $body)->assertOk()->assertJsonPath('data.cached', false)->assertJsonPath('data.machine_translated', true)->json('data');
        $this->assertSame('[en] Das Handstück zeigt Fehler 12.', $first['text']);
        $this->assertStringContainsString('Maßgeblich ist der Originaltext', $first['notice']);
        // nur der angeforderte Text erreicht den Anbieter
        $this->assertSame([['text' => 'Das Handstück zeigt Fehler 12.', 'from' => 'de', 'to' => 'en']], $this->fake->calls);
        // Zwischenspeicher
        $this->req($lead, 'POST', '/api/v1/translations', $body)->assertOk()->assertJsonPath('data.cached', true);
        $this->assertCount(1, $this->fake->calls);
        // geänderter Text → neue Übersetzung, alte entfällt
        $this->actingAsSystem();
        ServiceRequest::query()->whereKey($id)->update(['description' => 'Geändert.']);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->req($customer, 'POST', '/api/v1/translations', $body)->assertOk()->assertJsonPath('data.cached', false)->assertJsonPath('data.text', '[en] Geändert.');
        $this->actingAsSystem();
        $this->assertSame(1, Translation::query()->where('source_id', $id)->count());
        $this->assertSame('Geändert.', ServiceRequest::query()->find($id)->description, 'Original unverändert');
        $this->context()->leaveSystem();
        $this->context()->clear();
        // Zielsprache = Originalsprache, unbekannte Quelle, fremde Organisation
        $this->req($customer, 'POST', '/api/v1/translations', ['target_language' => 'de'] + $body)->assertUnprocessable();
        $this->req($customer, 'POST', '/api/v1/translations', ['source_type' => 'user', 'field' => 'name'] + $body)->assertUnprocessable();
        $this->req($other, 'POST', '/api/v1/translations', $body)->assertNotFound();
        $this->assertCount(2, $this->fake->calls);
    }

    public function test_interne_texte_werden_fuer_kunden_nie_uebersetzt(): void
    {
        $this->open();
        $this->enable();
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $id = $this->request($customer);
        $internal = $this->req($lead, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'Nur intern', 'visibility' => 'internal'])->assertCreated()->json('data.id');
        $this->req($customer, 'POST', '/api/v1/translations', ['source_type' => 'service_message', 'source_id' => $internal, 'field' => 'body', 'target_language' => 'en'])->assertNotFound();
        $this->req($lead, 'POST', '/api/v1/translations', ['source_type' => 'service_message', 'source_id' => $internal, 'field' => 'body', 'target_language' => 'ru'])->assertOk();
        $this->assertSame([['text' => 'Nur intern', 'from' => 'de', 'to' => 'ru']], $this->fake->calls);
    }

    public function test_fehler_des_anbieters_und_kontingent_ohne_datenverlust(): void
    {
        $this->open();
        $this->enable();
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $id = $this->request($customer);
        $body = ['source_type' => 'service_request', 'source_id' => $id, 'field' => 'title', 'target_language' => 'tr'];
        $this->fake->fail = true;
        $this->req($customer, 'POST', '/api/v1/translations', $body)->assertStatus(503);
        $this->actingAsSystem();
        $this->assertSame(0, Translation::query()->count(), 'kein Eintrag bei Fehler');
        $this->assertSame('Defekt', ServiceRequest::query()->find($id)->title);
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->fake->fail = false;
        $this->req($customer, 'POST', '/api/v1/translations', $body)->assertOk();
        // Kontingent
        config(['ai.translation.monthly_quota_chars' => 10]);
        $this->req($customer, 'POST', '/api/v1/translations', ['field' => 'description'] + $body)->assertStatus(429);
        $usage = $this->req($this->user($this->a, SystemRole::TenantAdmin), 'GET', '/api/v1/settings/ai-translation')->json('data');
        $this->assertSame(10, $usage['quota']);
        $this->assertSame(6, $usage['used'], 'nur erfolgreiche Übersetzungen zählen (Zeichen des Originals)');
        // Protokoll ohne Textinhalt
        $this->actingAsSystem();
        $log = json_encode(AuditEvent::query()->where('event', 'like', 'ai.%')->get()->toArray());
        $this->assertStringNotContainsString('Defekt', $log);
        $this->assertStringContainsString('chars', $log);
    }

    public function test_anthropic_adapter_sendet_nur_den_text_und_nutzt_schluessel_aus_der_umgebung(): void
    {
        $this->app->forgetInstance(TranslationProvider::class);
        $this->app->bind(TranslationProvider::class, fn () => new AnthropicProvider);
        $this->open();
        $this->enable();
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $id = $this->request($customer, 'Titel mit Gerät');
        $body = ['source_type' => 'service_request', 'source_id' => $id, 'field' => 'title', 'target_language' => 'en'];
        // ohne Schlüssel: Fehler, kein Netzwerkaufruf
        config(['ai.anthropic.key' => '']);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'Title with device']]], 200)]);
        $this->req($customer, 'POST', '/api/v1/translations', $body)->assertStatus(503);
        Http::assertNothingSent();
        config(['ai.anthropic.key' => 'test-key-not-real']);
        $this->req($customer, 'POST', '/api/v1/translations', $body)->assertOk()->assertJsonPath('data.text', 'Title with device');
        Http::assertSent(function ($r) use ($customer) {
            $payload = $r->data();
            $json = json_encode($payload);

            return $r->hasHeader('x-api-key', 'test-key-not-real') && $payload['messages'] === [['role' => 'user', 'content' => 'Titel mit Gerät']]
                && ! str_contains($json, $customer->email) && ! str_contains($json, $customer->name) && ! str_contains($json, $this->a->name ?? '§§');
        });
    }
}

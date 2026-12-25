<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\AttemptLogin;
use App\Audit\AuditEvent;
use App\Auth\Mfa\MfaService;
use App\Auth\Mfa\Totp;
use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\MfaRecoveryCode;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserMfa;
use App\Models\UserOrganization;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Concerns\SimulatesSpaBrowser;
use Tests\TestCase;

class MfaTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase, SimulatesSpaBrowser;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'database']);
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->tenant = Tenant::factory()->create();
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    private function user(?SystemRole $role = null, string $email = 'anna@example.test'): User
    {
        $this->actingAsSystem();
        $u = User::factory()->create(['tenant_id' => $this->tenant->id, 'email' => $email, 'organization_scope' => OrganizationScope::All]);
        if ($role) {
            $u->roles()->attach(Role::query()->where('key', $role->value)->firstOrFail()->id);
        }
        $this->context()->leaveSystem();
        $this->context()->clear();

        return $u->fresh();
    }

    private function login(string $email = 'anna@example.test')
    {
        return $this->call_api('POST', '/api/v1/auth/login', ['email' => $email, 'password' => UserFactory::PASSWORD]);
    }

    /** Richtet MFA über die API ein; liefert Secret und Wiederherstellungscodes. */
    private function enroll(): array
    {
        $secret = $this->call_api('POST', '/api/v1/auth/mfa/setup')->assertOk()->json('secret');
        $codes = $this->call_api('POST', '/api/v1/auth/mfa/confirm', ['code' => Totp::code($secret, Totp::step())])->assertOk()->json('recovery_codes');

        return [$secret, $codes];
    }

    public function test_totp_rfc_6238_testvektoren(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
            $this->assertSame($code, Totp::code($secret, Totp::step($time)), "t=$time");
        }
        $this->assertSame('12345678901234567890', Totp::base32Decode($secret));
    }

    public function test_totp_toleranzfenster_und_wiederverwendung(): void
    {
        $secret = Totp::generateSecret();
        $t = 1_700_000_000;
        $step = Totp::step($t);
        $this->assertSame($step, Totp::verify($secret, Totp::code($secret, $step), null, $t));
        $this->assertSame($step - 1, Totp::verify($secret, Totp::code($secret, $step - 1), null, $t));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step - 2), null, $t));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step), $step, $t), 'bereits verwendeter Schritt');
        $this->assertNull(Totp::verify($secret, '12345', null, $t));
        $this->assertNull(Totp::verify($secret, 'abcdef', null, $t));
    }

    public function test_einrichtung_mit_bestaetigung_und_wiederherstellungscodes(): void
    {
        $user = $this->user();
        $this->login()->assertOk();

        $setup = $this->call_api('POST', '/api/v1/auth/mfa/setup')->assertOk();
        $this->assertStringContainsString('<svg', $setup->json('qr_svg'));
        $this->assertStringStartsWith('otpauth://totp/', $setup->json('otpauth_uri'));
        $secret = $setup->json('secret');

        $this->call_api('POST', '/api/v1/auth/mfa/confirm', ['code' => '000000'])->assertStatus(422);
        $this->assertFalse(UserMfa::query()->find($user->id)->confirmed_at !== null, 'ohne gültigen Code nicht aktiv');

        $codes = $this->call_api('POST', '/api/v1/auth/mfa/confirm', ['code' => Totp::code($secret, Totp::step())])->assertOk()->json('recovery_codes');
        $this->assertCount(10, $codes);
        $this->assertMatchesRegularExpression('/^[a-z0-9]{5}-[a-z0-9]{5}$/', $codes[0]);

        // Nur gehasht gespeichert; Geheimnis verschlüsselt
        $hashes = MfaRecoveryCode::query()->where('user_id', $user->id)->pluck('code_hash')->all();
        $this->assertCount(10, $hashes);
        foreach ($codes as $c) {
            $this->assertNotContains($c, $hashes);
            $this->assertNotContains(str_replace('-', '', $c), $hashes);
        }
        $this->assertSame(64, strlen($hashes[0]));
        $raw = DB::table('user_mfa')->where('user_id', $user->id)->value('secret');
        $this->assertStringNotContainsString($secret, $raw);

        $this->call_api('POST', '/api/v1/auth/mfa/setup')->assertStatus(409);
        $this->assertTrue($this->call_api('GET', '/api/v1/me')->json('data.mfa_enabled'));
    }

    public function test_login_verlangt_den_code_und_nutzt_ihn_nur_einmal(): void
    {
        $this->user();
        $this->login()->assertOk();
        [$secret] = $this->enroll();
        $this->newBrowser();

        $this->login()->assertOk()->assertJson(['mfa_required' => true]);
        $this->call_api('GET', '/api/v1/me')->assertUnauthorized();
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => '000000'])->assertStatus(422);
        $this->call_api('GET', '/api/v1/me')->assertUnauthorized();

        // Der bei der Einrichtung verwendete Code ist verbraucht, der nächste Schritt gilt
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => Totp::code($secret, Totp::step())])->assertStatus(422);
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => Totp::code($secret, Totp::step() + 1)])->assertOk();
        $this->call_api('GET', '/api/v1/me')->assertOk();

        // Derselbe Code ein zweites Mal
        $this->newBrowser();
        $this->login()->assertJson(['mfa_required' => true]);
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => Totp::code($secret, Totp::step() + 1)])->assertStatus(422);
    }

    public function test_verify_ohne_angefangene_anmeldung_scheitert(): void
    {
        $this->user();
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => '123456'])->assertStatus(422);
        $this->call_api('POST', '/api/v1/auth/mfa/setup')->assertUnauthorized();
        $this->call_api('POST', '/api/v1/auth/mfa/confirm', ['code' => '123456'])->assertUnauthorized();
    }

    public function test_wiederherstellungscode_funktioniert_genau_einmal(): void
    {
        $this->user();
        $this->login();
        [, $codes] = $this->enroll();
        $this->newBrowser();

        $this->login();
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => strtoupper(str_replace('-', ' ', $codes[0]))])->assertOk();
        $this->newBrowser();
        $this->login();
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => $codes[0]])->assertStatus(422);
        $r = $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => $codes[1]]);
        $r->assertOk();

        $this->actingAsSystem();
        $this->assertSame(2, AuditEvent::query()->where('event', 'mfa.recovery_used')->count());
    }

    public function test_zu_viele_fehlversuche_verwerfen_die_anmeldung_und_sperren_das_konto(): void
    {
        $user = $this->user();
        $this->login();
        [$secret] = $this->enroll();
        $this->newBrowser();
        $this->login();
        for ($i = 0; $i < 5; $i++) {
            $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => '000000'])->assertStatus(422);
        }
        // auch der richtige Code hilft jetzt nicht mehr
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => Totp::code($secret, Totp::step() + 1)])->assertStatus(422);
        $this->call_api('GET', '/api/v1/me')->assertUnauthorized();
        $this->assertTrue($user->fresh()->isLocked(), 'Fehlversuche zählen für die Kontosperre');

        $this->actingAsSystem();
        $this->assertSame(5, AuditEvent::query()->where('event', 'mfa.failed')->count());
    }

    public function test_pflichtrolle_kann_sich_ohne_mfa_nicht_anmelden_und_richtet_sie_beim_ersten_login_ein(): void
    {
        $this->user(SystemRole::TenantAdmin);

        $this->assertNull(app(AttemptLogin::class)->handle('anna@example.test', UserFactory::PASSWORD), 'kein Zugang ohne zweiten Faktor');
        $this->newBrowser();
        $this->login()->assertOk()->assertJson(['mfa_setup_required' => true]);
        $this->call_api('GET', '/api/v1/me')->assertUnauthorized();
        $this->call_api('GET', '/api/v1/organizations')->assertUnauthorized();

        $secret = $this->call_api('POST', '/api/v1/auth/mfa/setup')->assertOk()->json('secret');
        $this->call_api('POST', '/api/v1/auth/mfa/confirm', ['code' => '000000'])->assertStatus(422);
        $this->call_api('GET', '/api/v1/me')->assertUnauthorized();
        $done = $this->call_api('POST', '/api/v1/auth/mfa/confirm', ['code' => Totp::code($secret, Totp::step())])->assertOk();
        $this->assertCount(10, $done->json('recovery_codes'));
        $this->assertSame('anna@example.test', $done->json('user.email'));
        $this->call_api('GET', '/api/v1/me')->assertOk()->assertJsonPath('data.mfa_required', true);

        $this->newBrowser();
        $this->login()->assertJson(['mfa_required' => true]);
    }

    public function test_pflicht_ist_je_rolle_konfigurierbar(): void
    {
        $this->user(SystemRole::ReadOnly);
        $this->login()->assertOk()->assertJsonPath('data.email', 'anna@example.test'); // Leseberechtigter: optional

        $this->actingAsSystem();
        Role::query()->where('key', 'read_only')->update(['requires_mfa' => true]);
        $this->context()->leaveSystem();
        $this->newBrowser();
        $this->login()->assertJson(['mfa_setup_required' => true]);
    }

    public function test_standardrollen_mit_pflicht(): void
    {
        $this->actingAsSystem();
        $req = Role::query()->where('requires_mfa', true)->pluck('key')->sort()->values()->all();
        $this->assertSame(['customer_admin', 'external_inspector', 'service_lead', 'system_admin', 'technician', 'tenant_admin'], $req);
        $this->assertSame(['employee', 'read_only', 'site_manager'], Role::query()->where('requires_mfa', false)->pluck('key')->sort()->values()->all());
    }

    public function test_wiederherstellungscodes_neu_erzeugen(): void
    {
        $this->user();
        $this->login();
        [, $old] = $this->enroll();
        $this->call_api('POST', '/api/v1/auth/mfa/recovery-codes', ['password' => 'falsch'])->assertStatus(422);
        $new = $this->call_api('POST', '/api/v1/auth/mfa/recovery-codes', ['password' => UserFactory::PASSWORD])->assertOk()->json('recovery_codes');
        $this->assertCount(10, $new);
        $this->assertEmpty(array_intersect($old, $new));
        $this->newBrowser();
        $this->login();
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => $old[0]])->assertStatus(422);
        $this->call_api('POST', '/api/v1/auth/mfa/verify', ['code' => $new[0]])->assertOk();
    }

    public function test_ausschalten_nur_ohne_rollenpflicht(): void
    {
        $this->user(SystemRole::ReadOnly);
        $this->login();
        $this->enroll();
        $this->call_api('DELETE', '/api/v1/auth/mfa', ['password' => 'falsch'])->assertStatus(422);
        $this->call_api('DELETE', '/api/v1/auth/mfa', ['password' => UserFactory::PASSWORD])->assertNoContent();
        $this->assertFalse($this->call_api('GET', '/api/v1/me')->json('data.mfa_enabled'));

        $this->newBrowser();
        $this->user(SystemRole::TenantAdmin, 'chef@example.test');
        $this->login('chef@example.test');
        $this->call_api('POST', '/api/v1/auth/mfa/setup');
        $secret = UserMfa::query()->firstWhere('user_id', User::withoutGlobalScopes()->where('email', 'chef@example.test')->value('id'))->secret;
        $this->call_api('POST', '/api/v1/auth/mfa/confirm', ['code' => Totp::code($secret, Totp::step())])->assertOk();
        $this->call_api('DELETE', '/api/v1/auth/mfa', ['password' => UserFactory::PASSWORD])->assertForbidden();
    }

    public function test_zuruecksetzen_durch_administrator_ist_protokolliert_und_begrenzt(): void
    {
        $target = $this->user(null, 'ziel@example.test');
        $this->actingAsSystem();
        $mfa = app(MfaService::class);
        $mfa->begin($target);
        $mfa->confirm($target, Totp::code(UserMfa::query()->find($target->id)->secret, Totp::step()));
        $admin = $this->user(SystemRole::TenantAdmin, 'admin@example.test');

        // Kundenadministrator eines anderen Kunden darf nicht (Benutzer ohne Kundenzuordnung ist nur mit Zugriff auf alle Kunden verwaltbar)
        $this->actingAsSystem();
        $org = Organization::factory()->create(['tenant_id' => $this->tenant->id]);
        $cust = User::factory()->create(['tenant_id' => $this->tenant->id, 'organization_scope' => OrganizationScope::Assigned]);
        UserOrganization::create(['user_id' => $cust->id, 'organization_id' => $org->id]);
        $cust->roles()->attach(Role::query()->where('key', 'customer_admin')->firstOrFail()->id);
        $this->context()->leaveSystem();
        $this->app['auth']->forgetGuards();
        $this->actingAs($cust->fresh(), 'web')->deleteJson("/api/v1/users/{$target->id}/mfa")->assertForbidden();
        $this->actingAsSystem();
        $this->assertTrue(app(MfaService::class)->isEnabled($target));
        $this->context()->leaveSystem();

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'web')->deleteJson("/api/v1/users/{$target->id}/mfa")->assertNoContent();

        $this->actingAsSystem();
        $this->assertFalse(app(MfaService::class)->isEnabled($target));
        $ev = AuditEvent::query()->where('event', 'mfa.reset')->first();
        $this->assertSame($admin->id, $ev->user_id);
        $this->assertSame($target->id, $ev->subject_id);
    }

    public function test_einrichtung_und_aktivierung_werden_protokolliert(): void
    {
        $this->user();
        $this->login();
        $this->call_api('POST', '/api/v1/auth/mfa/setup');
        $this->call_api('POST', '/api/v1/auth/mfa/confirm', ['code' => '000000']);
        $this->actingAsSystem();
        $this->assertSame(1, AuditEvent::query()->where('event', 'mfa.failed')->count());
    }
}

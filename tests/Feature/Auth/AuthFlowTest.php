<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\ChangePassword;
use App\Actions\Auth\InviteUser;
use App\Enums\Locale;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserOrganization;
use App\Models\UserSession;
use App\Notifications\InvitationNotification;
use App\Notifications\PasswordResetNotification;
use App\Tenancy\MissingTenantContext;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private const PW = UserFactory::PASSWORD;

    private Tenant $tenant;

    private User $user;

    /** @var array<string,string> Cookies der "Browser"-Sitzung */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Wie in Produktion: Sitzungen in der Datenbank, damit sie zwischen Anfragen bestehen und ablaufen.
        config(['session.driver' => 'database']);
        $this->actingAsSystem();
        $this->tenant = Tenant::factory()->create();
        $this->user = User::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'anna@example.test']);
        $this->context()->leaveSystem();
        $this->context()->clear();
    }

    /** Simuliert die SPA: Cookies werden zwischen Anfragen mitgeführt. */
    private function call_api(string $method, string $uri, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store'); // wie ein neuer Browser-Request: nur Cookie, kein Speicher im Prozess
        $this->context()->clear();
        // Der Test-Client sendet Cookies bei JSON-Anfragen nur mit withCredentials().
        $request = $this->withHeaders(['Referer' => 'http://localhost', 'Origin' => 'http://localhost'])->withCredentials();
        foreach ($this->cookies as $name => $value) {
            $request = $request->withCookie($name, $value);
        }
        $response = $request->json($method, $uri, $data);
        $sessionCookie = $response->getCookie(config('session.cookie'));
        if ($sessionCookie !== null) {
            $this->cookies[config('session.cookie')] = $sessionCookie->getValue(); // entschlüsselt
        }

        return $response;
    }

    private function login(string $email = 'anna@example.test', string $password = self::PW)
    {
        return $this->call_api('POST', '/api/v1/auth/login', ['email' => $email, 'password' => $password]);
    }

    public function test_login_liefert_benutzer_und_me_funktioniert(): void
    {
        $this->login()->assertOk()->assertJsonPath('data.email', 'anna@example.test')
            ->assertJsonPath('data.tenant.id', $this->tenant->id);
        $this->call_api('GET', '/api/v1/me')->assertOk()->assertJsonPath('data.email', 'anna@example.test');
    }

    public function test_me_ohne_anmeldung_ist_401(): void
    {
        $this->call_api('GET', '/api/v1/me')->assertUnauthorized();
    }

    public function test_logout_beendet_die_sitzung(): void
    {
        $this->login()->assertOk();
        $alt = $this->cookies;
        $this->call_api('POST', '/api/v1/auth/logout')->assertNoContent();
        $this->cookies = $alt; // ein Angreifer mit dem alten Cookie darf nichts mehr erreichen
        $this->call_api('GET', '/api/v1/me')->assertUnauthorized();
    }

    public function test_fehlermeldung_verraet_nicht_ob_das_konto_existiert(): void
    {
        $falschesPasswort = $this->login('anna@example.test', 'falsch-falsch-1A');
        $unbekannt = $this->login('niemand@example.test', 'falsch-falsch-1A');

        $falschesPasswort->assertStatus(422);
        $unbekannt->assertStatus(422);
        $this->assertSame($falschesPasswort->json(), $unbekannt->json());
    }

    public function test_sperre_nach_fehlversuchen_und_entsperrung_nach_ablauf(): void
    {
        $max = (int) config('security.lockout.max_attempts');
        for ($i = 0; $i < $max; $i++) {
            $this->login('anna@example.test', 'falsch-falsch-1A')->assertStatus(422);
        }
        // Gesperrt: auch das richtige Passwort wird abgelehnt – mit derselben Meldung
        $gesperrt = $this->login();
        $gesperrt->assertStatus(422);
        $this->assertSame($this->login('niemand@example.test', 'x')->json(), $gesperrt->json());

        $this->travel((int) config('security.lockout.minutes') + 1)->minutes();
        $this->login()->assertOk();
        $this->assertSame(0, User::query()->withoutGlobalScopes()->where('email', 'anna@example.test')->value('failed_login_count'));
    }

    public function test_erfolgreiche_anmeldung_setzt_fehlversuche_zurueck(): void
    {
        $this->login('anna@example.test', 'falsch-falsch-1A');
        $this->login('anna@example.test', 'falsch-falsch-1A');
        $this->login()->assertOk();
        $this->call_api('POST', '/api/v1/auth/logout');
        for ($i = 0; $i < (int) config('security.lockout.max_attempts') - 1; $i++) {
            $this->login('anna@example.test', 'falsch-falsch-1A');
        }
        $this->login()->assertOk(); // nicht gesperrt, weil der Zähler zurückgesetzt wurde
    }

    public function test_nicht_aktive_konten_und_gesperrte_mandanten_koennen_sich_nicht_anmelden(): void
    {
        $this->actingAsSystem();
        User::factory()->invited()->create(['tenant_id' => $this->tenant->id, 'email' => 'eingeladen@example.test', 'password' => self::PW]);
        User::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'aus@example.test', 'status' => UserStatus::Disabled]);
        $suspended = Tenant::factory()->suspended()->create();
        User::factory()->create(['tenant_id' => $suspended->id, 'email' => 'tsus@example.test']);
        $this->context()->leaveSystem();

        foreach (['eingeladen@example.test', 'aus@example.test', 'tsus@example.test'] as $email) {
            $this->login($email)->assertStatus(422);
        }
    }

    public function test_anmeldung_ist_ratenbegrenzt(): void
    {
        $status = null;
        for ($i = 0; $i < 12; $i++) {
            $status = $this->login('anna@example.test', 'falsch-falsch-1A')->status();
        }
        $this->assertSame(429, $status);
    }

    public function test_passwort_vergessen_antwortet_immer_gleich_und_sendet_nur_an_bekannte(): void
    {
        Notification::fake();
        $bekannt = $this->call_api('POST', '/api/v1/auth/password/forgot', ['email' => 'anna@example.test']);
        $unbekannt = $this->call_api('POST', '/api/v1/auth/password/forgot', ['email' => 'niemand@example.test']);

        $bekannt->assertStatus(202);
        $unbekannt->assertStatus(202);
        $this->assertSame($bekannt->json(), $unbekannt->json());
        Notification::assertSentToTimes($this->user, PasswordResetNotification::class, 1);
        Notification::assertCount(1);
    }

    public function test_passwort_zuruecksetzen_setzt_passwort_beendet_sitzungen_und_hebt_sperre_auf(): void
    {
        $this->user->forceFill(['locked_until' => now()->addHour(), 'failed_login_count' => 3])->save();
        UserSession::create(['id' => 'alte-sitzung', 'user_id' => $this->user->id, 'payload' => 'x', 'last_activity' => time()]);
        $token = Password::createToken($this->user);

        $neu = 'Neues-Passwort-2027x';
        $this->call_api('POST', '/api/v1/auth/password/reset', [
            'email' => 'anna@example.test', 'token' => $token, 'password' => $neu, 'password_confirmation' => $neu,
        ])->assertOk();

        $this->assertNull(UserSession::find('alte-sitzung'));
        $this->login('anna@example.test', self::PW)->assertStatus(422);
        $this->login('anna@example.test', $neu)->assertOk();
    }

    public function test_zuruecksetzen_mit_falschem_token_oder_unbekannter_adresse_liefert_dieselbe_meldung(): void
    {
        $neu = 'Neues-Passwort-2027x';
        $a = $this->call_api('POST', '/api/v1/auth/password/reset', ['email' => 'anna@example.test', 'token' => 'falsch', 'password' => $neu, 'password_confirmation' => $neu]);
        $b = $this->call_api('POST', '/api/v1/auth/password/reset', ['email' => 'niemand@example.test', 'token' => 'falsch', 'password' => $neu, 'password_confirmation' => $neu]);
        $a->assertStatus(422);
        $this->assertSame($a->json(), $b->json());
    }

    public function test_passwortregeln_werden_erzwungen(): void
    {
        $token = Password::createToken($this->user);
        foreach (['kurz1A', 'nurkleinbuchstaben123', 'NURGROSSBUCHSTABEN123', 'OhneZiffernAberLang'] as $schwach) {
            $this->call_api('POST', '/api/v1/auth/password/reset', [
                'email' => 'anna@example.test', 'token' => $token, 'password' => $schwach, 'password_confirmation' => $schwach,
            ])->assertStatus(422)->assertJsonValidationErrors('password');
        }
    }

    public function test_einladung_legt_benutzer_an_und_wird_per_link_angenommen(): void
    {
        Notification::fake();
        $this->actingInTenant($this->tenant);
        $org = Organization::factory()->create(['tenant_id' => $this->tenant->id]);

        $eingeladen = app(InviteUser::class)->handle('Boris Beispiel', 'Boris@Example.test', Locale::Ru, organizationIds: [$org->id]);

        $this->assertSame(UserStatus::Invited, $eingeladen->status);
        $this->assertSame($this->tenant->id, $eingeladen->tenant_id);
        $this->assertSame('boris@example.test', $eingeladen->email);
        $this->assertSame([$org->id], $eingeladen->assignedOrganizationIds());
        $this->login('boris@example.test', 'irgendwas-1A-xxxxxx')->assertStatus(422);

        $token = null;
        Notification::assertSentTo($eingeladen, InvitationNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $pw = 'Einladung-Passwort-1';
        $this->call_api('POST', '/api/v1/auth/password/reset', ['email' => 'boris@example.test', 'token' => $token, 'password' => $pw, 'password_confirmation' => $pw])->assertOk();

        $this->assertSame(UserStatus::Active, $eingeladen->fresh()->status);
        $this->login('boris@example.test', $pw)->assertOk()->assertJsonPath('data.locale', 'ru');
    }

    public function test_einladung_ist_auf_den_aktuellen_mandanten_begrenzt(): void
    {
        Notification::fake();
        $fremd = Tenant::factory()->create();
        $this->actingInTenant($this->tenant);
        $user = app(InviteUser::class)->handle('X', 'x@example.test');
        $this->assertSame($this->tenant->id, $user->tenant_id);
        $this->assertNotSame($fremd->id, $user->tenant_id);
    }

    public function test_einladung_ohne_mandantenkontext_scheitert(): void
    {
        $this->expectException(MissingTenantContext::class);
        app(InviteUser::class)->handle('X', 'x@example.test');
    }

    public function test_mails_erscheinen_in_der_sprache_des_empfaengers(): void
    {
        $this->actingAsSystem();
        $ru = User::factory()->create(['tenant_id' => $this->tenant->id, 'locale' => Locale::Ru, 'email' => 'ru@example.test']);
        $tr = User::factory()->create(['tenant_id' => $this->tenant->id, 'locale' => Locale::Tr, 'email' => 'tr@example.test']);
        $this->context()->leaveSystem();

        $ru->sendPasswordResetNotification('tok');
        $tr->sendPasswordResetNotification('tok');

        $subjects = collect($this->app['mailer']->getSymfonyTransport()->messages())
            ->map(fn ($m) => $m->getOriginalMessage()->getSubject())->all();
        $this->assertContains('Сброс пароля', $subjects);
        $this->assertContains('Parolayı sıfırla', $subjects);
    }

    public function test_passwort_aendern_prueft_aktuelles_passwort_und_beendet_andere_sitzungen(): void
    {
        $this->login()->assertOk();
        $neu = 'Anderes-Passwort-2028y';

        $this->call_api('POST', '/api/v1/auth/password/change', ['current_password' => 'falsch', 'password' => $neu, 'password_confirmation' => $neu])
            ->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->call_api('POST', '/api/v1/auth/password/change', ['current_password' => self::PW, 'password' => self::PW, 'password_confirmation' => self::PW])
            ->assertStatus(422)->assertJsonValidationErrors('password');

        UserSession::create(['id' => 'andere', 'user_id' => $this->user->id, 'payload' => 'x', 'last_activity' => time()]);
        UserSession::create(['id' => 'aktuelle', 'user_id' => $this->user->id, 'payload' => 'x', 'last_activity' => time()]);
        app(ChangePassword::class)->handle($this->user, $neu, 'aktuelle');
        $this->assertNull(UserSession::find('andere'));
        $this->assertNotNull(UserSession::find('aktuelle'));
        $this->assertTrue(Hash::check($neu, $this->user->fresh()->password));
    }

    public function test_sitzung_laeuft_nach_konfigurierter_zeit_ab(): void
    {
        config(['session.lifetime' => 10]);
        $this->login()->assertOk();
        $this->call_api('GET', '/api/v1/me')->assertOk();

        $this->travel(11)->minutes();
        $this->call_api('GET', '/api/v1/me')->assertUnauthorized();
    }

    public function test_kontext_wird_aus_dem_benutzer_abgeleitet_und_begrenzt_die_sicht(): void
    {
        $this->actingAsSystem();
        $a1 = Organization::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'a1']);
        $a2 = Organization::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'a2']);
        $fremd = Tenant::factory()->create();
        Organization::factory()->create(['tenant_id' => $fremd->id, 'name' => 'fremd']);
        UserOrganization::create(['user_id' => $this->user->id, 'organization_id' => $a1->id]);
        User::factory()->allOrganizations()->create(['tenant_id' => $this->tenant->id, 'email' => 'leitung@example.test']);
        User::factory()->platformAdmin()->create(['email' => 'plattform@example.test']);
        $this->context()->leaveSystem();

        Route::middleware(['api', 'auth:sanctum', 'tenant.context'])->get('/api/_test/orgs', fn () => Organization::orderBy('name')->pluck('name'));

        // zugewiesener Kunde: nur a1
        $this->login()->assertOk();
        $this->call_api('GET', '/api/_test/orgs')->assertOk()->assertExactJson(['a1']);
        $this->call_api('POST', '/api/v1/auth/logout');
        $this->cookies = [];

        // alle Kunden des Mandanten, aber nie fremde Mandanten
        $this->login('leitung@example.test')->assertOk();
        $this->call_api('GET', '/api/_test/orgs')->assertOk()->assertExactJson(['a1', 'a2']);
        $this->call_api('POST', '/api/v1/auth/logout');
        $this->cookies = [];

        // Plattformadministration: kein Mandantenkontext → mandantengebundene Daten bleiben gesperrt
        $this->login('plattform@example.test')->assertOk();
        $this->withoutExceptionHandling();
        $this->expectException(MissingTenantContext::class);
        $this->call_api('GET', '/api/_test/orgs');
    }
}

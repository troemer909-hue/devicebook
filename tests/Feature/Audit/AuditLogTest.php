<?php

namespace Tests\Feature\Audit;

use App\Actions\Auth\AttemptLogin;
use App\Actions\Auth\ChangePassword;
use App\Actions\Auth\InviteUser;
use App\Actions\Auth\ResetUserPassword;
use App\Actions\Roles\RoleManager;
use App\Audit\AuditEvent;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Audit\LogsChanges;
use App\Authorization\PermissionSync;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

class AuditNote extends Model
{
    use HasUuids, LogsChanges;

    public $timestamps = false;

    protected $table = 'audit_test_notes';

    protected $guarded = [];

    protected $hidden = ['secret'];
}

class AuditLogTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        app(PermissionSync::class)->handle();
        $this->actingAsSystem();
        $this->a = Tenant::factory()->create();
        $this->b = Tenant::factory()->create();
    }

    private function events(?string $type = null)
    {
        return AuditEvent::query()->when($type, fn ($q) => $q->where('event', $type))->orderBy('id')->get();
    }

    private function user(Tenant $t, array $attrs = []): User
    {
        $this->actingAsSystem();

        return User::factory()->create(['tenant_id' => $t->id] + $attrs);
    }

    public function test_anmeldung_wird_protokolliert(): void
    {
        $u = $this->user($this->a, ['email' => 'x@example.test']);
        app(AttemptLogin::class)->handle('x@example.test', UserFactory::PASSWORD);

        $e = $this->events('auth.login')->first();
        $this->assertSame($u->id, $e->user_id);
        $this->assertSame($this->a->id, $e->tenant_id);
        $this->assertSame('x@example.test', $e->actor);
    }

    public function test_fehlversuche_und_sperre_werden_protokolliert_ohne_passwort(): void
    {
        $this->user($this->a, ['email' => 'x@example.test']);
        for ($i = 0; $i < 5; $i++) {
            app(AttemptLogin::class)->handle('x@example.test', 'falsches-Passwort-123');
        }
        app(AttemptLogin::class)->handle('x@example.test', UserFactory::PASSWORD); // gesperrt
        app(AttemptLogin::class)->handle('unbekannt@example.test', 'x');

        $this->assertSame(7, $this->events('auth.login_failed')->count());
        $this->assertSame(1, $this->events('user.locked')->count());
        $this->assertSame('locked', $this->events('auth.login_failed')->get(5)->properties['reason']);
        $unknown = $this->events('auth.login_failed')->last();
        $this->assertNull($unknown->tenant_id);
        $this->assertNull($unknown->actor, 'unbekannte Adressen werden nicht gespeichert');
        $this->assertStringNotContainsString('falsches', json_encode($this->events()->toArray()));
    }

    public function test_passwort_einladung_und_rollen_werden_protokolliert(): void
    {
        $this->actingInTenant($this->a);
        $admin = $this->user($this->a);
        $this->actingInTenant($this->a);
        $invited = app(InviteUser::class)->handle('Neu', 'neu@example.test');
        $this->assertSame(1, $this->events('user.invited')->count());

        app(ChangePassword::class)->handle($admin, 'Neues-Passwort-2026!', null);
        $this->assertSame($admin->id, $this->events('auth.password_changed')->first()->user_id);

        $this->actingAsSystem();
        $token = Password::broker()->createToken($invited);
        $this->actingInTenant($this->a);
        $this->assertTrue(app(ResetUserPassword::class)->handle('neu@example.test', $token, 'Wieder-ein-Passwort-2026!'));
        $reset = $this->events('auth.password_reset')->first();
        $this->assertTrue($reset->properties['invitation_accepted']);
        $this->assertStringNotContainsString('Wieder-ein', json_encode($reset->toArray()));
    }

    public function test_rollenaenderungen_werden_protokolliert(): void
    {
        $this->actingAsSystem();
        $admin = $this->user($this->a);
        $admin->roles()->attach(Role::query()->where('key', 'tenant_admin')->firstOrFail()->id);
        $admin = $admin->fresh();
        $other = $this->user($this->a);
        $this->actingInTenant($this->a);
        $m = app(RoleManager::class);

        $role = $m->create($admin, 'Prüfer', ['users.view']);
        $m->update($admin, $role, 'Prüfer 2', ['users.view', 'audit.view']);
        $m->assign($admin, $other, $role);
        $m->revoke($admin, $other, $role);
        $m->delete($admin, $role);

        foreach (['role.created', 'role.updated', 'role.assigned', 'role.revoked', 'role.deleted'] as $t) {
            $this->assertSame(1, $this->events($t)->count(), $t);
            $this->assertSame($admin->id, $this->events($t)->first()->user_id, $t);
        }
    }

    public function test_beliebige_ereignisse_koennen_protokolliert_werden_und_geheimnisse_werden_geschwaerzt(): void
    {
        $u = $this->user($this->a);
        $this->actingInTenant($this->a);
        app(AuditLogger::class)->record(AuditEventType::ExportCreated, null, ['rows' => 5, 'api_token' => 'geheim', 'nested' => ['Password' => 'x']], $u);
        app(AuditLogger::class)->record(AuditEventType::DocumentDownloaded, $u, [], $u);
        app(AuditLogger::class)->record(AuditEventType::SupportAccessStarted, null, [], $u);
        app(AuditLogger::class)->record(AuditEventType::StatusChanged, $u, ['from' => 'a', 'to' => 'b'], $u);
        app(AuditLogger::class)->record(AuditEventType::Locked, $u, [], $u);
        app(AuditLogger::class)->record(AuditEventType::Released, $u, [], $u);

        $e = $this->events('export.created')->first();
        $this->assertSame(5, $e->properties['rows']);
        $this->assertSame('[redacted]', $e->properties['api_token']);
        $this->assertSame('[redacted]', $e->properties['nested']['Password']);
        $this->assertCount(6, $this->events());
    }

    public function test_eintraege_sind_unveraenderlich(): void
    {
        $u = $this->user($this->a);
        $e = app(AuditLogger::class)->record(AuditEventType::Login, $u, [], $u);

        foreach ([
            fn () => $e->update(['event' => 'x']),
            fn () => $e->delete(),
            fn () => $e->forceDelete(),
            fn () => AuditEvent::query()->update(['event' => 'x']),
            fn () => AuditEvent::query()->delete(),
            fn () => AuditEvent::query()->where('id', $e->id)->increment('id'),
            fn () => AuditEvent::destroy($e->id),
        ] as $i => $try) {
            try {
                $try();
                $this->fail("Pfad $i veränderte das Audit-Log");
            } catch (LogicException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(1, AuditEvent::query()->count());
    }

    public function test_kein_code_pfad_in_app_loescht_oder_aendert_audit_eintraege(): void
    {
        $erlaubt = [app_path('Audit/AuditEvent.php'), app_path('Audit/AppendOnlyBuilder.php'), app_path('Console/Commands/PurgeAuditLog.php')];
        $treffer = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));
        foreach ($it as $f) {
            if ($f->getExtension() !== 'php' || in_array($f->getPathname(), $erlaubt, true)) {
                continue;
            }
            $c = file_get_contents($f->getPathname());
            if (str_contains($c, 'purgeExpired') || str_contains($c, "'audit_events'")) {
                $treffer[] = $f->getPathname();
            }
        }
        $this->assertSame([], $treffer);
    }

    public function test_mandantentrennung_im_audit_log(): void
    {
        $ua = $this->user($this->a);
        $ub = $this->user($this->b);
        app(AuditLogger::class)->record(AuditEventType::Login, null, [], $ua);
        app(AuditLogger::class)->record(AuditEventType::Login, null, [], $ub);
        app(AuditLogger::class)->record(AuditEventType::LoginFailed); // Plattform, ohne Mandant

        $this->actingInTenant($this->a);
        $this->assertSame([$this->a->id], $this->events()->pluck('tenant_id')->unique()->values()->all());

        $this->context()->clear();
        $this->assertSame(0, AuditEvent::query()->count(), 'ohne Kontext nichts sichtbar');

        $this->actingAsSystem();
        $this->assertSame(3, AuditEvent::query()->count());
    }

    public function test_aenderungsprotokoll_trait(): void
    {
        Schema::create('audit_test_notes', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('title');
            $t->string('secret')->nullable();
        });
        $this->actingInTenant($this->a);
        $n = AuditNote::create(['title' => 'eins', 'secret' => 'GEHEIMWERT-EINS']);
        $n->update(['title' => 'zwei', 'secret' => 'GEHEIMWERT-ZWEI']);
        $n->delete();

        $this->assertSame(['model.created', 'model.updated', 'model.deleted'], $this->events()->pluck('event')->all());
        $upd = $this->events('model.updated')->first();
        $this->assertSame(['title' => 'eins'], $upd->properties['old']);
        $this->assertSame(['title' => 'zwei'], $upd->properties['new']);
        $this->assertStringNotContainsString('GEHEIMWERT', json_encode($this->events()->toArray()));
    }

    public function test_aufbewahrungsfrist_loescht_nur_alte_eintraege_und_wird_protokolliert(): void
    {
        $u = $this->user($this->a);
        $old = app(AuditLogger::class)->record(AuditEventType::Login, null, [], $u);
        $new = app(AuditLogger::class)->record(AuditEventType::Login, null, [], $u);
        DB::statement('UPDATE audit_events SET created_at = ? WHERE id = ?', [now()->subDays(4000), $old->id]);
        config(['audit.retention_days' => 3650]);

        $this->artisan('audit:purge')->assertSuccessful();

        $this->actingAsSystem();
        $this->assertNull(AuditEvent::query()->find($old->id));
        $this->assertNotNull(AuditEvent::query()->find($new->id));
        $this->assertSame(1, AuditEvent::query()->where('event', 'audit.purged')->count());
    }

    public function test_ereignistexte_in_vier_sprachen(): void
    {
        foreach (['de', 'en', 'ru', 'tr'] as $loc) {
            foreach (AuditEventType::cases() as $c) {
                $key = 'audit.events.'.str_replace('.', '_', $c->value);
                $this->assertNotSame($key, trans($key, [], $loc), "$loc $key");
            }
        }
    }
}

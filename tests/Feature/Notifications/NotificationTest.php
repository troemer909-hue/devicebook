<?php

namespace Tests\Feature\Notifications;

use App\Authorization\PermissionSync;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Models\Device;
use App\Models\DueDate;
use App\Models\NotificationLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserOrganization;
use App\Notifications\Center\DeadlineNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\Concerns\InteractsWithTenancy;
use Tests\Isolation\IsolationFixtures;
use Tests\TestCase;

/** DB-088: Notification Center – Fristerinnerungen, Service- und Terminereignisse, Einmaligkeit, Einstellungen, Eigentum. */
class NotificationTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, Organization> */
    private array $org = [];

    /** @var array<string, Device> */
    private array $dev = [];

    protected function setUp(): void
    {
        parent::setUp();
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

    private function runDeadlines(): array
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        return $this->context()->runAsSystem('test', fn () => app(DeadlineNotifier::class)->run());
    }

    private function mine(User $u, string $query = ''): array
    {
        return $this->req($u, 'GET', '/api/v1/notifications'.$query)->assertOk()->json();
    }

    public function test_fristerinnerungen_stufen_einmalig_und_nur_fuer_berechtigte_mit_sichtbarem_geraet(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $c1 = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $c2 = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $b = $this->user($this->b, SystemRole::ServiceLead);
        $d = $this->dev['a1']->id;
        $w = $this->req($lead, 'POST', "/api/v1/devices/$d/warranties", ['starts_on' => now()->subYear()->toDateString(), 'ends_on' => now()->addDays(25)->toDateString(), 'provider' => 'X'])->assertCreated()->json('data.id');

        $first = $this->runDeadlines();
        $this->assertSame(1, $first['checked']);
        $n = $this->mine($lead);
        $this->assertSame(1, $n['meta']['unread']);
        $this->assertSame('deadline.soon', $n['data'][0]['event']);
        $this->assertSame('30', $n['data'][0]['params']['stage']);
        $this->assertStringContainsString('Frist bald fällig', $n['data'][0]['text']);
        $this->assertCount(1, $this->mine($c1)['data'], 'Betreiber des Geräts erhält die Erinnerung');
        $this->assertCount(0, $this->mine($c2)['data'], 'andere Kundenorganisation nicht');
        $this->assertCount(0, $this->mine($b)['data'], 'anderer Mandant nicht');

        // Wiederholter Lauf erzeugt keine Dubletten
        $this->runDeadlines();
        $this->runDeadlines();
        $this->actingAsSystem();
        $this->assertSame(2, UserNotification::query()->count());
        $this->assertSame(2, NotificationLog::query()->where('channel', 'in_app')->count());

        // nächste Stufe (7 Tage) erinnert erneut, derselbe Schlüssel nie
        DueDate::query()->where('subject_id', $w)->update(['days_remaining' => 5]);
        $this->assertSame(2, $this->runDeadlines()['delivered']);
        $this->assertSame(0, $this->runDeadlines()['delivered']);
        DueDate::query()->where('subject_id', $w)->update(['days_remaining' => -3, 'status' => 'overdue']);
        $this->assertSame(2, $this->runDeadlines()['delivered']);
        $this->assertSame(0, $this->runDeadlines()['delivered']);
        $this->assertSame(6, UserNotification::query()->count());
        $this->assertSame('deadline.overdue', $this->mine($c1)['data'][0]['event']);
    }

    public function test_stufen_der_erinnerung(): void
    {
        $n = app(DeadlineNotifier::class);
        $this->assertSame([null, '90', '90', '30', '30', '7', '7', 'overdue'], [$n->stage(120), $n->stage(90), $n->stage(31), $n->stage(30), $n->stage(8), $n->stage(7), $n->stage(0), $n->stage(-1)]);
    }

    public function test_serviceereignisse_gehen_an_die_richtigen_empfaenger_ohne_interne_inhalte_fuer_kunden(): void
    {
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $other = $this->user($this->a, SystemRole::CustomerAdmin, ['a2']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $tech = $this->user($this->a, SystemRole::Technician);
        $id = $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'Defekt'])->assertCreated()->json('data.id');
        $this->assertSame(['service.created'], array_column($this->mine($lead)['data'], 'event'), 'Service-Leitung erfährt vom neuen Vorgang');
        $this->assertCount(0, $this->mine($customer)['data'], 'der Auslöser selbst nicht');

        $this->req($lead, 'POST', "/api/v1/service-requests/$id/assign", ['assignee_id' => $tech->id])->assertOk();
        $this->assertSame(['service.assigned'], array_column($this->mine($tech)['data'], 'event'));
        $this->req($tech, 'POST', "/api/v1/service-requests/$id/transition", ['status' => 'in_progress'])->assertOk();
        $customerEvents = array_column($this->mine($customer)['data'], 'event');
        $this->assertSame(['service.status'], $customerEvents);
        $this->assertStringContainsString('In Bearbeitung', $this->mine($customer)['data'][0]['text']);

        // interne Antwort: nur Zugewiesene, nie der Betreiber; sichtbare Antwort: auch der Betreiber
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'intern', 'visibility' => 'internal'])->assertCreated();
        $this->assertCount(1, $this->mine($customer)['data']);
        $this->req($lead, 'POST', "/api/v1/service-requests/$id/reply", ['body' => 'sichtbar', 'visibility' => 'customer'])->assertCreated();
        $this->assertSame('service.reply', $this->mine($customer)['data'][0]['event']);
        $this->assertCount(0, $this->mine($other)['data'], 'fremde Kundenorganisation erfährt nichts');
        $this->assertStringNotContainsString('intern', json_encode($this->mine($customer)));

        // Termin: Techniker und Betreiber
        $a = $this->req($lead, 'POST', "/api/v1/service-requests/$id/appointments", ['starts_at' => '2027-03-01T09:00:00Z', 'ends_at' => '2027-03-01T10:00:00Z', 'technician_id' => $tech->id])->assertCreated()->json('data.id');
        $this->assertSame('appointment.proposed', $this->mine($customer)['data'][0]['event']);
        $this->assertSame('appointment.proposed', $this->mine($tech)['data'][0]['event']);
        $this->req($customer, 'POST', "/api/v1/appointments/$a/confirm")->assertOk();
        $this->assertSame('appointment.confirmed', $this->mine($tech)['data'][0]['event']);
        $this->assertSame('appointment.proposed', $this->mine($customer)['data'][0]['event'], 'der Bestätigende erhält keine eigene Meldung');
    }

    public function test_nur_eigene_benachrichtigungen_sichtbar_und_markierbar(): void
    {
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $lead2 = $this->user($this->a, SystemRole::ServiceLead);
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'A'])->assertCreated();
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'B'])->assertCreated();
        $mine = $this->mine($lead);
        $this->assertSame(2, $mine['meta']['unread']);
        $foreign = $this->mine($lead2)['data'][0]['id'];
        $this->req($lead, 'POST', '/api/v1/notifications/read', ['ids' => [$foreign]])->assertNotFound();
        $own = $mine['data'][0]['id'];
        $this->req($lead, 'POST', '/api/v1/notifications/read', ['ids' => [$own, $foreign]])->assertNotFound();
        $this->assertSame(2, $this->mine($lead)['meta']['unread'], 'ein Fehler ändert nichts');
        $this->req($lead, 'POST', '/api/v1/notifications/read', ['ids' => [$own]])->assertOk()->assertJsonPath('data.0.read', true);
        $this->assertSame(1, $this->mine($lead)['meta']['unread']);
        $this->assertCount(1, $this->mine($lead, '?unread=1')['data']);
        $this->assertSame(2, $this->mine($lead2)['meta']['unread'], 'fremde bleiben ungelesen');
        $this->req($lead, 'POST', '/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.marked', 1);
        $this->assertSame(0, $this->mine($lead)['meta']['unread']);
        $this->assertSame(2, $this->mine($lead2)['meta']['unread']);
        $this->assertCount(0, $this->mine($customer)['data']);
    }

    public function test_einstellungen_je_kanal_und_kategorie(): void
    {
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $prefs = $this->req($lead, 'GET', '/api/v1/notification-preferences')->assertOk()->json('data');
        $this->assertCount(6, $prefs);
        $this->assertTrue(collect($prefs)->every(fn ($p) => $p['enabled']), 'Standard: alles an');
        $this->req($lead, 'PUT', '/api/v1/notification-preferences', ['preferences' => [['category' => 'x', 'channel' => 'in_app', 'enabled' => true]]])->assertUnprocessable();
        $this->req($lead, 'PUT', '/api/v1/notification-preferences', ['preferences' => [['category' => 'service', 'channel' => 'in_app', 'enabled' => false]]])->assertOk();
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'A'])->assertCreated();
        $this->assertCount(0, $this->mine($lead)['data'], 'abgeschaltete Kategorie erzeugt nichts');
        $this->assertTrue(collect($this->req($customer, 'GET', '/api/v1/notification-preferences')->json('data'))->every(fn ($p) => $p['enabled']), 'Einstellungen gehören dem Benutzer');
        $this->req($lead, 'PUT', '/api/v1/notification-preferences', ['preferences' => [['category' => 'service', 'channel' => 'in_app', 'enabled' => true]]])->assertOk();
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'B'])->assertCreated();
        $this->assertCount(1, $this->mine($lead)['data']);
    }

    /** @return array<int, Email> */
    private function sentMails(): array
    {
        return array_map(fn ($m) => $m->getOriginalMessage(), Mail::mailer('array')->getSymfonyTransport()->messages()->all());
    }

    public function test_e_mail_je_sprache_ohne_personenbezug_im_betreff_und_abschaltbar(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->actingAsSystem();
        $lead->forceFill(['locale' => 'tr'])->save();
        $this->context()->leaveSystem();
        $this->context()->clear();
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'Geheimer Gerätetitel'])->assertCreated();
        $mails = $this->sentMails();
        $this->assertCount(1, $mails);
        $this->assertSame($lead->email, $mails[0]->getTo()[0]->getAddress());
        $this->assertSame('Yeni servis talebi', $mails[0]->getSubject(), 'Betreff in der Sprache des Empfängers');
        $this->assertStringNotContainsString('SR-', $mails[0]->getSubject());
        $this->assertStringContainsString('Yeni servis talebi SR-', $mails[0]->getHtmlBody(), 'Einzelheiten stehen im Text');
        $this->assertStringContainsString('/einstellungen/benachrichtigungen', $mails[0]->getHtmlBody(), 'Hinweis auf Einstellungen/Abmeldung');
        $this->assertStringNotContainsString('Geheimer Gerätetitel', $mails[0]->getHtmlBody(), 'keine Freitexte');

        // E-Mail abgeschaltet: In-App bleibt, keine weitere Mail
        $this->req($lead, 'PUT', '/api/v1/notification-preferences', ['preferences' => [['category' => 'service', 'channel' => 'email', 'enabled' => false]]])->assertOk();
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'Zweiter'])->assertCreated();
        $this->assertCount(1, $this->sentMails());
        $this->assertCount(2, $this->mine($lead)['data']);
    }

    public function test_taegliche_zusammenfassung_buendelt_ereignisse(): void
    {
        $lead = $this->user($this->a, SystemRole::ServiceLead);
        $customer = $this->user($this->a, SystemRole::CustomerAdmin, ['a1']);
        $this->req($lead, 'PUT', '/api/v1/notification-preferences', ['preferences' => [['category' => 'service', 'channel' => 'email', 'enabled' => true, 'frequency' => 'daily']]])->assertOk();
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'A'])->assertCreated();
        $this->req($customer, 'POST', '/api/v1/service-requests', ['device_id' => $this->dev['a1']->id, 'title' => 'B'])->assertCreated();
        $this->assertCount(0, $this->sentMails(), 'nichts sofort');
        $this->artisan('notifications:digest')->assertSuccessful();
        $mails = $this->sentMails();
        $this->assertCount(1, $mails);
        $this->assertSame('Ihre tägliche Zusammenfassung', $mails[0]->getSubject());
        $this->assertSame(2, substr_count($mails[0]->getHtmlBody(), 'Neue Serviceanfrage SR-'));
        $this->artisan('notifications:digest')->assertSuccessful();
        $this->assertCount(1, $this->sentMails(), 'ein zweiter Lauf versendet nichts erneut');
    }
}

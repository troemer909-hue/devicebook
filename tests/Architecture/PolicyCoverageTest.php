<?php

namespace Tests\Architecture;

use App\Models\ArchivedFieldValue;
use App\Models\Calibration;
use App\Models\ChecklistItem;
use App\Models\DeviceAssignment;
use App\Models\DeviceComponentLink;
use App\Models\DeviceFieldIndex;
use App\Models\DeviceQrToken;
use App\Models\DeviceStatusEvent;
use App\Models\DocumentLink;
use App\Models\DocumentVersion;
use App\Models\DueDate;
use App\Models\DueDateChange;
use App\Models\ExternalReference;
use App\Models\InstrumentUsage;
use App\Models\IntegrationConfig;
use App\Models\IntegrationLog;
use App\Models\IntegrationOutbox;
use App\Models\IntegrationSuggestion;
use App\Models\NotificationDigestItem;
use App\Models\NotificationLog;
use App\Models\NotificationPreference;
use App\Models\ResultVersion;
use App\Models\Role;
use App\Models\ServiceCounter;
use App\Models\ServiceMessage;
use App\Models\ServiceStatusChange;
use App\Models\TrainingParticipant;
use App\Models\Translation;
use App\Models\TranslationUsage;
use App\Models\UserNotification;
use App\Models\UserOrganization;
use App\Models\UserSession;
use App\Models\WarrantyExtension;
use App\Models\WorkOrder;
use App\Policies\BasePolicy;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use Tests\TestCase;

/**
 * Konzept 22.4: "Ein Zugriff ohne Policy-Prüfung ist ... zu verhindern."
 * Schlägt fehl, wenn eine API-Route keine Zugriffsregel trägt oder ein Mandantenmodell keine Policy hat.
 */
class PolicyCoverageTest extends TestCase
{
    use RefreshDatabase;

    /** Mandantenmodelle ohne eigene Policy, weil sie nur über andere Modelle erreichbar sind. */
    private const OHNE_POLICY = [
        UserOrganization::class,
        UserSession::class,
        DeviceFieldIndex::class, // interner Index (ADR 0001), keine eigene API; Zugriff nur über das Gerätemodul
        ArchivedFieldValue::class, // nur anfügbares Archiv der Typmigration, kein eigener Endpunkt
        DeviceAssignment::class, // Zuordnungshistorie, Zugriff nur über das Gerät (DevicePolicy)
        DeviceStatusEvent::class, // Statusereignisse, Zugriff nur über das Gerät (DevicePolicy)
        DeviceComponentLink::class, // Verknüpfungshistorie, Zugriff nur über das Trägergerät (DevicePolicy)
        DeviceQrToken::class, // Zugriff nur über das Gerät (DevicePolicy)
        DocumentVersion::class, // Zugriff nur über das Dokument (DocumentPolicy)
        DueDate::class, // gespeicherter Fristenstatus, keine eigene API (DB-072); Anzeige über Plan und Dashboard
        DueDateChange::class, // Ereignisse für Benachrichtigungen
        ServiceStatusChange::class, // Verlauf, Zugriff nur über die Serviceanfrage (ServiceRequestPolicy)
        ServiceMessage::class, // Zugriff nur über die Serviceanfrage; interne Nachrichten nur mit Recht content.view_internal
        ServiceCounter::class, // interner Zähler
        UserNotification::class, // nur eigene Zeilen: jede Abfrage ist an user_id des Aufrufers gebunden
        NotificationPreference::class,
        Translation::class, // Zugriff nur über die Quelle des Textes (Vorgang, Policy des Vorgangs)
        TranslationUsage::class,
        IntegrationConfig::class, // nur über BizzifyService, Route je Berechtigung settings.*
        ExternalReference::class,
        IntegrationLog::class,
        IntegrationSuggestion::class,
        IntegrationOutbox::class,
        NotificationLog::class,
        NotificationDigestItem::class,
        WarrantyExtension::class, // Verlängerungen, Zugriff nur über die Garantie (WarrantyPolicy)
        WorkOrder::class, // Zugriff nur über die Serviceanfrage
        ResultVersion::class, // Fassungen, Zugriff über die Prüfaufgabe (MaintenanceTaskPolicy)
        InstrumentUsage::class, // Einsätze, Zugriff über die Durchführung
        Calibration::class, // Zugriff über das Messmittel (MeasuringInstrumentPolicy)
        ChecklistItem::class, // Punkte, Zugriff nur über die Version (ChecklistVersionPolicy)
        TrainingParticipant::class, // personenbezogen, Zugriff nur über die Einweisung (TrainingPolicy)
        DocumentLink::class, // Verknüpfung, Zugriff nur über das Dokument (DocumentPolicy)
        Role::class, // folgt mit den Rollenendpunkten (roles.manage)
    ];

    public function test_jede_api_route_hat_eine_zugriffsregel(): void
    {
        $ohne = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $mw = $route->gatherMiddleware();
            $geregelt = collect($mw)->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'can:') || str_starts_with($m, 'access:') || str_starts_with($m, 'App\\Http\\Middleware\\DeclareAccess')));
            if (! $geregelt) {
                $ohne[] = implode('|', $route->methods()).' /'.$route->uri();
            }
        }
        $this->assertSame([], $ohne, "API-Routen ohne Zugriffsregel (can:… oder access:public|authenticated):\n".implode("\n", $ohne));
    }

    public function test_authenticated_routen_verlangen_anmeldung(): void
    {
        foreach (Route::getRoutes() as $route) {
            $mw = $route->gatherMiddleware();
            if (in_array('access:authenticated', $mw, true)) {
                $this->assertContains('auth:sanctum', $mw, '/'.$route->uri());
                $this->assertContains('tenant.context', $mw, '/'.$route->uri());
            }
        }
    }

    public function test_jedes_mandantenmodell_hat_eine_policy_auf_basis_der_basispolicy(): void
    {
        $fehlend = [];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if (! is_subclass_of($class, Model::class) || in_array($class, self::OHNE_POLICY, true)) {
                continue;
            }
            if (! in_array(BelongsToTenant::class, class_uses_recursive($class), true)) {
                continue;
            }
            $policy = Gate::getPolicyFor($class);
            if ($policy === null || ! $policy instanceof BasePolicy) {
                $fehlend[] = $class;
            }
        }
        $this->assertSame([], $fehlend, 'Modelle ohne Policy auf Basis von BasePolicy');
        $this->assertNotNull((new ReflectionClass(BasePolicy::class))->getMethod('allows'));
    }
}

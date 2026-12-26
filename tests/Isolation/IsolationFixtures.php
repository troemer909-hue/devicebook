<?php

namespace Tests\Isolation;

use App\Enums\OrganizationScope;
use App\Enums\ReleaseStatus;
use App\Enums\UserStatus;
use App\Models\Appointment;
use App\Models\Brand;
use App\Models\Checklist;
use App\Models\ChecklistItem;
use App\Models\ChecklistVersion;
use App\Models\DeadlineRequirement;
use App\Models\DeadlineRuleVersion;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceCategory;
use App\Models\DeviceComponentLink;
use App\Models\DeviceHandover;
use App\Models\DeviceModel;
use App\Models\DeviceQrToken;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentVersion;
use App\Models\ExportRun;
use App\Models\FieldDefinition;
use App\Models\FieldGroup;
use App\Models\Finding;
use App\Models\ImportRun;
use App\Models\InspectionType;
use App\Models\Installation;
use App\Models\LabelBatch;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\Manufacturer;
use App\Models\MeasuringInstrument;
use App\Models\ModelDocument;
use App\Models\ModelRevision;
use App\Models\ModelVariant;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ResultVersion;
use App\Models\ServiceAttachment;
use App\Models\ServiceRequest;
use App\Models\Site;
use App\Models\SiteRoom;
use App\Models\SupportAccessGrant;
use App\Models\TemporaryAccess;
use App\Models\Tenant;
use App\Models\Training;
use App\Models\TrainingParticipant;
use App\Models\TypeMigrationRun;
use App\Models\User;
use App\Models\UserOrganization;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Wie die Probe an echte Objekte von Mandant A / Kunde A kommt: Pfadparametername → Erzeuger.
 * Neue Routen mit {parameter} brauchen hier einen Eintrag, sonst schlägt IsolationSuiteTest fehl.
 * Der Erzeuger bekommt Mandant, Kundenorganisation und gibt die ID des Objekts zurück.
 */
final class IsolationFixtures
{
    /** @return array<string, callable(Tenant, Organization): array{id: string, marker: string}> */
    public static function creators(): array
    {
        return [
            // Jede Probe erhält einen frischen Kunden: Eine Gegenprobe (z. B. Löschen) darf spätere Proben nicht beeinflussen.
            'organization' => function ($tenant, $org) {
                $fresh = Organization::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Kunde '.uniqid()]);

                return ['id' => $fresh->id, 'marker' => $fresh->name];
            },
            // Kunde mit abgelaufener Auslaufphase und ohne Sperrvermerk, damit die Löschung selbst geprüft werden kann (DB-101)
            'customer' => function ($tenant, $org) {
                $fresh = Organization::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Loeschkunde '.uniqid()]);
                $fresh->forceFill(['ended_at' => now()->subDays(100), 'erase_after' => now()->subDays(10)])->save();

                return ['id' => $fresh->id, 'marker' => $fresh->name];
            },
            // Jede Probe erhält eine frische offene Anfrage: Freigeben, Ablehnen und Widerrufen verbrauchen sie.
            'grant' => function ($tenant, $org) {
                $platform = User::factory()->create(['tenant_id' => null, 'is_platform_admin' => true, 'email' => 'fixture-'.uniqid().'@plattform.example.test']);
                $grant = SupportAccessGrant::query()->create([
                    'tenant_id' => $tenant->id, 'requested_by_user_id' => $platform->id, 'requested_by_name' => $platform->name,
                    'reason' => 'Fixture-Grund '.uniqid(), 'status' => 'requested', 'duration_minutes' => 60, 'requested_at' => now(),
                ]);

                return ['id' => $grant->id, 'marker' => $grant->reason];
            },
            // Standort, Raum und Abteilung gehören dem Kunden A1 (Mandant A); jede Probe erhält frische Datensätze.
            'site' => function ($tenant, $org) {
                $site = Site::factory()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'name' => 'Fixture-Standort '.uniqid()]);

                return ['id' => $site->id, 'marker' => $site->name];
            },
            'room' => function ($tenant, $org) {
                $site = Site::factory()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id]);
                $room = SiteRoom::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'site_id' => $site->id, 'name' => 'Fixture-Raum '.uniqid()]);

                return ['id' => $room->id, 'marker' => $room->name];
            },
            'department' => function ($tenant, $org) {
                $site = Site::factory()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id]);
                $department = Department::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'site_id' => $site->id, 'name' => 'Fixture-Abteilung '.uniqid()]);

                return ['id' => $department->id, 'marker' => $department->name];
            },
            'manufacturer' => function ($tenant) {
                $m = Manufacturer::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Hersteller '.uniqid()]);

                return ['id' => $m->id, 'marker' => $m->name];
            },
            'brand' => function ($tenant) {
                $m = Manufacturer::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Hersteller '.uniqid()]);
                $b = Brand::query()->create(['tenant_id' => $tenant->id, 'manufacturer_id' => $m->id, 'name' => 'Fixture-Marke '.uniqid()]);

                return ['id' => $b->id, 'marker' => $b->name];
            },
            'category' => function ($tenant) {
                $c = DeviceCategory::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Kategorie '.uniqid()]);

                return ['id' => $c->id, 'marker' => $c->name];
            },
            // Typ mit freigegebener Version 1; „version“ ist ein frischer Entwurf mit einer Gruppe, „group“ gehört zu einem Entwurf.
            'deviceType' => function ($tenant) {
                $t = DeviceType::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Typ '.uniqid()]);
                DeviceTypeVersion::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $t->id, 'version' => 1])->forceFill(['status' => ReleaseStatus::Approved])->save();

                return ['id' => $t->id, 'marker' => $t->name];
            },
            'version' => function ($tenant) {
                $t = DeviceType::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Typ '.uniqid()]);
                $v = DeviceTypeVersion::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $t->id, 'version' => 1, 'source' => 'Fixture-Quelle '.uniqid()]);

                return ['id' => $v->id, 'marker' => $t->name];
            },
            'group' => function ($tenant) {
                $t = DeviceType::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Typ '.uniqid()]);
                $v = DeviceTypeVersion::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $t->id, 'version' => 1]);
                $g = FieldGroup::query()->create(['tenant_id' => $tenant->id, 'device_type_version_id' => $v->id, 'name' => 'Fixture-Gruppe '.uniqid()]);

                return ['id' => $g->id, 'marker' => $g->name];
            },
            'field' => function ($tenant) {
                $t = DeviceType::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Typ '.uniqid()]);
                $v = DeviceTypeVersion::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $t->id, 'version' => 1]);
                $f = FieldDefinition::query()->create(['tenant_id' => $tenant->id, 'device_type_version_id' => $v->id, 'key' => 'feld', 'type' => 'text', 'label' => 'Fixture-Feld '.uniqid()]);

                return ['id' => $f->id, 'marker' => $f->label];
            },
            // Modell mit Entwurfsrevision 1 (ohne Typversion); „variant“ und „document“ gehören dazu. Die Revision für Freigabe-Proben hat eine freigegebene Typversion.
            'run' => function ($tenant) {
                $t = DeviceType::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Typ '.uniqid()]);
                $v = DeviceTypeVersion::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $t->id, 'version' => 1]);
                $r = TypeMigrationRun::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $t->id, 'target_version_id' => $v->id, 'mode' => 'dry_run', 'status' => 'done', 'report' => [], 'initiated_by_name' => 'Fixture-Person '.uniqid()]);

                return ['id' => $r->id, 'marker' => $r->initiated_by_name];
            },
            // Gerät des Kunden A1 (Mandant A) mit freigegebener Typversion; marker = Name
            'device' => function ($tenant, $org) {
                $device = self::device($tenant, $org);

                return ['id' => $device->id, 'marker' => $device->name];
            },
            // Internes Dokument mit freigegebener Fassung an einem Gerät des Kunden; marker = Titel
            'deviceDocument' => function ($tenant, $org) {
                [$document] = self::document($tenant, $org);

                return ['id' => $document->id, 'marker' => $document->title];
            },
            // Freigegebene Fassung desselben Aufbaus; marker = Dateiname
            'docVersion' => function ($tenant, $org) {
                [, $version] = self::document($tenant, $org);

                return ['id' => $version->id, 'marker' => $version->original_name];
            },
            // Importlauf mit Datei, Zuordnung und Bericht für Kunde A1; marker = Dateiname
            'importRun' => function ($tenant, $org) {
                $id = (string) Str::uuid();
                $dir = 'imports/'.$tenant->id;
                Storage::disk('local')->put("$dir/$id.csv", "Bezeichnung\nFixture-Import\n");
                Storage::disk('local')->put("$dir/$id-report.csv", "Zeile;Fehler\n");
                $run = ImportRun::query()->create([
                    'id' => $id, 'tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_type_id' => self::device($tenant, $org)->device_type_id, 'original_name' => 'fixture-'.uniqid().'.csv',
                    'file_path' => "$dir/$id.csv", 'report_path' => "$dir/$id-report.csv", 'source_encoding' => 'UTF-8', 'delimiter' => ';', 'columns' => ['Bezeichnung'], 'sample' => [['Fixture-Import']],
                    'mapping' => ['name' => 'Bezeichnung'], 'status' => 'uploaded', 'total_rows' => 1,
                ]);

                return ['id' => $run->id, 'marker' => $run->original_name];
            },
            // Übergabe-Archivkopie des Kunden A1 (Vorbesitzer); marker = Name der durchführenden Person
            'handover' => function ($tenant, $org) {
                $device = self::device($tenant, $org);
                $to = Organization::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Zielkunde '.uniqid()]);
                $h = DeviceHandover::query()->create([
                    'tenant_id' => $tenant->id, 'organization_id' => $org->id, 'to_organization_id' => $to->id, 'device_id' => $device->id, 'reason' => 'sale', 'handover_date' => '2026-01-01',
                    'categories' => ['core' => true], 'open_items' => 'block', 'device_ids' => [$device->id], 'archive' => ['from' => ['id' => $org->id, 'name' => $org->name]], 'performed_by_name' => 'Fixture-Übergabe '.uniqid(),
                ]);

                return ['id' => $h->id, 'marker' => $h->performed_by_name];
            },
            // Installation und Einweisung am Gerät des Kunden A1; marker = Notiz bzw. Thema
            'inspectionTask' => fn ($tenant, $org) => self::inspectionTask($tenant, $org, false),
            'reviewedTask' => fn ($tenant, $org) => self::inspectionTask($tenant, $org, true),
            'report' => function ($tenant, $org) {
                $device = self::device($tenant, $org);
                $r = Report::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => $device->id, 'report_type' => 'device_sheet', 'subject_id' => $device->id, 'locale' => 'de', 'status' => 'failed', 'error' => 'Fixture-Marker-'.uniqid()]);

                return ['id' => $r->id, 'marker' => $r->error];
            },
            'serviceRequest' => function ($tenant, $org) {
                $device = self::device($tenant, $org);
                $r = ServiceRequest::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => $device->id, 'number' => random_int(1000, 99999999), 'title' => 'Fixture-Marker-'.uniqid(), 'status' => 'new', 'priority' => 'normal']);

                return ['id' => $r->id, 'marker' => $r->title];
            },
            'serviceAttachment' => function ($tenant, $org) {
                $r = ServiceRequest::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => self::device($tenant, $org)->id, 'number' => random_int(1000, 99999999), 'title' => 'Fixture-Marker-'.uniqid(), 'status' => 'new', 'priority' => 'normal']);
                $d = Document::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'title' => 'Fixture-Anhang', 'document_type' => 'other', 'visibility' => 'customer_visible']);
                $a = ServiceAttachment::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'service_request_id' => $r->id, 'document_id' => $d->id]);

                return ['id' => $a->id, 'marker' => $r->title];
            },
            'appointment' => function ($tenant, $org) {
                $r = ServiceRequest::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => self::device($tenant, $org)->id, 'number' => random_int(1000, 99999999), 'title' => 'Fixture-Marker-'.uniqid(), 'status' => 'new', 'priority' => 'normal']);
                $a = Appointment::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'service_request_id' => $r->id, 'device_id' => $r->device_id, 'starts_at' => '2027-03-01 09:00:00', 'ends_at' => '2027-03-01 10:00:00', 'status' => 'proposed', 'note' => 'Fixture-Marker-'.uniqid()]);

                return ['id' => $a->id, 'marker' => $a->note];
            },
            'access' => function ($tenant, $org) {
                $u = User::factory()->create(['tenant_id' => $tenant->id, 'organization_scope' => OrganizationScope::Assigned, 'status' => UserStatus::Active]);
                $a = TemporaryAccess::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'user_id' => $u->id, 'purpose' => 'Fixture-Marker-'.uniqid(), 'expires_at' => now()->addDays(10)]);

                return ['id' => $a->id, 'marker' => $a->purpose];
            },
            'warranty' => function ($tenant, $org) {
                $w = self::warranty($tenant, $org);

                return ['id' => $w->id, 'marker' => $w->provider];
            },
            'warrantyClaim' => function ($tenant, $org) {
                $w = self::warranty($tenant, $org);
                $c = WarrantyClaim::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'warranty_id' => $w->id, 'device_id' => $w->device_id, 'reported_on' => '2026-05-01', 'description' => 'Fixture-Marker-'.uniqid(), 'status' => 'open']);

                return ['id' => $c->id, 'marker' => $c->description];
            },
            'finding' => function ($tenant, $org) {
                $t = self::inspectionTask($tenant, $org, true);
                $f = Finding::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => MaintenanceTask::query()->findOrFail($t['id'])->device_id, 'maintenance_task_id' => $t['id'], 'severity' => 'minor', 'description' => 'Fixture-Mangel '.uniqid(), 'status' => 'open']);

                return ['id' => $f->id, 'marker' => $f->description];
            },
            'instrument' => function ($tenant) {
                $i = MeasuringInstrument::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Messmittel '.uniqid(), 'calibration_interval_months' => 12]);

                return ['id' => $i->id, 'marker' => $i->name];
            },
            'maintenancePlan' => function ($tenant, $org) {
                $plan = self::maintenancePlan($tenant, $org);

                return ['id' => $plan->id, 'marker' => $plan->notes];
            },
            'maintenanceTask' => function ($tenant, $org) {
                $plan = self::maintenancePlan($tenant, $org);
                $t = MaintenanceTask::query()->create([
                    'tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => $plan->device_id, 'maintenance_plan_id' => $plan->id, 'title' => 'Fixture-Wartung '.uniqid(),
                    'status' => 'open', 'open_key' => $plan->id, 'due_on' => '2026-06-01',
                ]);

                return ['id' => $t->id, 'marker' => $t->title];
            },
            'installation' => function ($tenant, $org) {
                $device = self::device($tenant, $org);
                $i = Installation::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => $device->id, 'installed_on' => '2025-01-10', 'notes' => 'Fixture-Installation '.uniqid()]);

                return ['id' => $i->id, 'marker' => $i->notes];
            },
            'training' => function ($tenant, $org) {
                $device = self::device($tenant, $org);
                $t = Training::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => $device->id, 'trained_on' => '2025-01-11', 'topic' => 'Fixture-Einweisung '.uniqid(), 'trainer_name' => 'Fixture-Einweiser']);
                TrainingParticipant::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'training_id' => $t->id, 'name' => 'Fixture-Teilnehmer '.uniqid()]);

                return ['id' => $t->id, 'marker' => $t->topic];
            },
            // Fertiger Export mit Datei; marker = Name der erstellenden Person
            'exportRun' => function ($tenant) {
                $id = (string) Str::uuid();
                $path = 'exports/'.$tenant->id.'/'.$id.'.csv';
                Storage::disk('local')->put($path, "Bezeichnung\n");
                $run = ExportRun::query()->create([
                    'id' => $id, 'tenant_id' => $tenant->id, 'created_by_name' => 'Fixture-Export '.uniqid(), 'kind' => 'devices', 'columns' => ['name'], 'filters' => [], 'status' => 'done', 'total' => 0,
                    'file_path' => $path, 'file_size' => 12, 'expires_at' => now()->addHour(),
                ]);

                return ['id' => $run->id, 'marker' => $run->created_by_name];
            },
            // Fertiger Etikettenauftrag mit PDF; marker = Name der erstellenden Person
            'batch' => function ($tenant) {
                $id = (string) Str::uuid();
                $path = 'labels/'.$tenant->id.'/'.$id.'.pdf';
                Storage::disk('local')->put($path, '%PDF-1.4 fixture');
                $batch = LabelBatch::query()->create([
                    'id' => $id, 'tenant_id' => $tenant->id, 'created_by_name' => 'Fixture-Person '.uniqid(), 'layout' => 'standard', 'mode' => 'new_only', 'options' => [], 'device_ids' => [],
                    'status' => 'done', 'total' => 1, 'printed' => 1, 'file_path' => $path, 'file_size' => 16, 'expires_at' => now()->addHour(),
                ]);

                return ['id' => $batch->id, 'marker' => $batch->created_by_name];
            },
            // Aktiver QR-Token eines Geräts des Kunden A1; marker = Name des Geräts
            'qrToken' => function ($tenant, $org) {
                $device = self::device($tenant, $org);
                $token = DeviceQrToken::query()->create([
                    'tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => $device->id, 'token_hash' => hash('sha256', 'fixture-'.uniqid()), 'status' => 'active', 'issued_at' => now(),
                ]);

                return ['id' => $token->id, 'marker' => $device->name];
            },
            // Aktive Komponentenverknüpfung zweier Geräte des Kunden A1; marker = Name der Komponente
            'link' => function ($tenant, $org) {
                $parent = self::device($tenant, $org);
                $child = self::device($tenant, $org);
                $link = DeviceComponentLink::query()->create([
                    'tenant_id' => $tenant->id, 'organization_id' => $org->id, 'parent_device_id' => $parent->id, 'child_device_id' => $child->id, 'attached_at' => now(),
                ]);

                return ['id' => $link->id, 'marker' => $child->name];
            },
            'checklist' => fn ($tenant) => self::checklist($tenant, true),
            'checklistVersion' => fn ($tenant) => self::checklist($tenant, false),
            'requirement' => fn ($tenant) => self::requirement($tenant, true),
            'rule' => fn ($tenant) => self::requirement($tenant, false),
            'model' => fn ($tenant) => self::model($tenant, 'model'),
            'variant' => fn ($tenant) => self::model($tenant, 'variant'),
            'revision' => fn ($tenant) => self::model($tenant, 'revision'),
            'document' => fn ($tenant) => self::model($tenant, 'document'),
            'tenant' => fn ($tenant, $org) => ['id' => $tenant->id, 'marker' => $tenant->name],
            'user' => function ($tenant, $org) {
                $u = User::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Geheimer Name '.uniqid(), 'organization_scope' => OrganizationScope::Assigned]);
                UserOrganization::create(['user_id' => $u->id, 'organization_id' => $org->id]);

                return ['id' => $u->id, 'marker' => $u->email];
            },
        ];
    }

    /**
     * Gültige Anfragekörper für Routen mit Schreibzugriff. Angreifer und Eigentümer senden denselben Körper;
     * der Eigentümer muss damit Erfolg haben (Gegenprobe), der Angreifer darf nichts erreichen.
     *
     * @param  array<string, string>  $ids  Parametername → ID
     * @return array<string, mixed>
     */
    public static function device(Tenant $tenant, Organization $org): Device
    {
        $type = DeviceType::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Typ '.uniqid()]);
        $version = DeviceTypeVersion::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $type->id, 'version' => 1]);
        FieldDefinition::query()->create(['tenant_id' => $tenant->id, 'device_type_version_id' => $version->id, 'key' => 'betriebsstunden', 'type' => 'decimal', 'label' => 'Betriebsstunden', 'unit' => 'h', 'sort_order' => 1]);
        $version->forceFill(['status' => ReleaseStatus::Approved])->save();
        $site = Site::factory()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id]);

        return Device::query()->create([
            'tenant_id' => $tenant->id, 'organization_id' => $org->id, 'site_id' => $site->id, 'device_type_id' => $type->id, 'device_type_version_id' => $version->id,
            'name' => 'Fixture-Gerät '.uniqid(),
        ]);
    }

    /** Für die Freigabe-Probe muss das Gerät gesperrt sein; Anbauen und Tauschen brauchen eine weitere Komponente des Kunden. */
    private static function warranty(Tenant $tenant, Organization $org): Warranty
    {
        return Warranty::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => self::device($tenant, $org)->id, 'kind' => 'manufacturer', 'provider' => 'Fixture-Marker-'.uniqid(), 'starts_on' => '2026-01-01', 'ends_on' => '2027-12-31']);
    }

    /** Für die Verknüpfung: eine abgeschlossene Wartung am Gerät des Vorgangs. */
    private static function doneTaskFor(string $requestId): array
    {
        return app(TenantContext::class)->runAsSystem('isolation.fixture', function () use ($requestId) {
            $r = ServiceRequest::query()->findOrFail($requestId);
            $t = MaintenanceTask::query()->create(['tenant_id' => $r->tenant_id, 'organization_id' => $r->organization_id, 'device_id' => $r->device_id, 'title' => 'Fixture-Wartung', 'status' => 'done', 'kind' => 'maintenance', 'completed_on' => '2026-06-02']);

            return ['task_id' => $t->id];
        });
    }

    /** Wiedereröffnung braucht einen abgeschlossenen, Arbeitsdokumentation einen laufenden Vorgang. */
    private static function closedRequest(string $id, string $status, array $payload): array
    {
        app(TenantContext::class)->runAsSystem('isolation.fixture', fn () => ServiceRequest::query()->whereKey($id)->update(['status' => $status]));

        return $payload;
    }

    private static function blocked(string $deviceId): array
    {
        app(TenantContext::class)->runAsSystem('isolation.fixture', fn () => Device::query()->whereKey($deviceId)->update(['operating_status' => 'blocked']));

        return ['reason' => 'Fixture-Freigabe'];
    }

    /** @return array<string, string> */
    private static function inspectionPlanPayload(string $deviceId): array
    {
        return app(TenantContext::class)->runAsSystem('isolation.fixture', function () use ($deviceId) {
            $device = Device::query()->findOrFail($deviceId);
            $type = InspectionType::query()->create(['tenant_id' => $device->tenant_id, 'name' => 'Fixture-Prüfart '.uniqid()]);

            return ['deadline_requirement_id' => self::deviceRequirement($device, 'inspection')->id, 'inspection_type_id' => $type->id];
        });
    }

    private static function planRequirementId(string $deviceId): string
    {
        return app(TenantContext::class)->runAsSystem('isolation.fixture', fn () => self::deviceRequirement(Device::query()->findOrFail($deviceId))->id);
    }

    /** Zielkunde mit Standort im selben Mandanten für die Übergabeprobe. */
    private static function handoverTarget(Organization $org): array
    {
        return app(TenantContext::class)->runAsSystem('isolation.fixture', function () use ($org) {
            $to = Organization::factory()->create(['tenant_id' => $org->tenant_id, 'name' => 'Fixture-Zielkunde '.uniqid()]);
            $site = Site::factory()->create(['tenant_id' => $org->tenant_id, 'organization_id' => $to->id]);

            return ['target_organization_id' => $to->id, 'handover_date' => '2026-02-01', 'reason' => 'sale', 'site_id' => $site->id];
        });
    }

    private static function spare(Organization $org): string
    {
        return app(TenantContext::class)->runAsSystem('isolation.fixture', fn () => self::device(Tenant::query()->findOrFail($org->tenant_id), $org)->id);
    }

    /** @return array{0: Document, 1: DocumentVersion} */
    public static function document(Tenant $tenant, Organization $org): array
    {
        $device = self::device($tenant, $org);
        $document = Document::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'title' => 'Fixture-Dokument '.uniqid(), 'document_type' => 'manual', 'visibility' => 'internal']);
        DocumentLink::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'document_id' => $document->id, 'linkable_type' => 'device', 'linkable_id' => $device->id]);
        $id = (string) Str::uuid();
        $path = 'documents/'.$tenant->id.'/'.$document->id.'/'.$id;
        Storage::disk('local')->put($path, '%PDF-1.4 fixture');
        $version = DocumentVersion::query()->create([
            'id' => $id, 'tenant_id' => $tenant->id, 'organization_id' => $org->id, 'document_id' => $document->id, 'version_no' => 1, 'original_name' => 'fixture-'.uniqid().'.pdf',
            'mime' => 'application/pdf', 'size' => 16, 'sha256' => hash('sha256', '%PDF-1.4 fixture'), 'storage_path' => $path, 'scan_status' => 'clean', 'scanned_at' => now(),
        ]);
        $document->update(['current_version_id' => $version->id]);

        return [$document, $version];
    }

    public static function payload(string $routeKey, array $ids, Organization $org): array
    {
        return match ($routeKey) {
            'POST api/v1/devices/{device}/release' => self::blocked($ids['device']),
            'POST api/v1/service-requests/{serviceRequest}/reopen' => self::closedRequest($ids['serviceRequest'], 'completed', ['reason' => 'Fixture-Grund']),
            'POST api/v1/service-requests/{serviceRequest}/work-orders' => self::closedRequest($ids['serviceRequest'], 'in_work', ['performed_on' => '2026-05-02', 'work_done' => 'Fixture-Arbeit']),
            'POST api/v1/devices/{device}/installations' => ['installed_on' => '2025-02-01', 'notes' => 'Probe'],
            'POST api/v1/devices/{device}/inspection-plans' => self::inspectionPlanPayload($ids['device']),
            'POST api/v1/devices/{device}/maintenance-plans' => ['deadline_requirement_id' => self::planRequirementId($ids['device'])],
            'POST api/v1/inspection-tasks/{inspectionTask}/complete' => ['completed_on' => '2026-06-03', 'result' => 'passed'],
            'POST api/v1/inspection-tasks/{reviewedTask}/amend' => ['result' => 'failed', 'reason' => 'Korrektur', 'findings' => [['severity' => 'minor', 'description' => 'Fixture']]],
            'POST api/v1/findings/{finding}/resolve' => ['resolved_on' => '2026-06-05'],
            'PATCH api/v1/instruments/{instrument}' => ['notes' => 'Geändert '.uniqid()],
            'POST api/v1/instruments/{instrument}/calibrations' => ['calibrated_on' => '2026-01-10', 'result' => 'passed'],
            'PATCH api/v1/maintenance-plans/{maintenancePlan}' => ['notes' => 'Geändert '.uniqid()],
            'PATCH api/v1/maintenance-tasks/{maintenanceTask}' => ['planned_for' => '2026-05-01'],
            'POST api/v1/maintenance-tasks/{maintenanceTask}/complete' => ['completed_on' => '2026-05-02'],
            'POST api/v1/devices/{device}/counter-readings' => ['counter_key' => 'betriebsstunden', 'value' => 10, 'read_on' => '2025-03-01'],
            'PATCH api/v1/installations/{installation}' => ['notes' => 'Geändert '.uniqid()],
            'POST api/v1/devices/{device}/trainings' => ['trained_on' => '2025-02-02', 'topic' => 'Probe', 'participants' => [['name' => 'Probe Person']]],
            'PATCH api/v1/trainings/{training}' => ['topic' => 'Geändert '.uniqid()],
            'POST api/v1/devices/{device}/handover' => self::handoverTarget($org),
            'POST api/v1/devices/{device}/status' => ['status' => 'fault', 'reason' => 'Fixture-Störung'],
            'POST api/v1/devices/{device}/labels' => ['layout' => 'small'],
            'PUT api/v1/imports/{importRun}/mapping' => ['mapping' => ['name' => 'Bezeichnung']],
            'POST api/v1/imports/{importRun}/run' => ['dry_run' => true],
            'PATCH api/v1/documents/{deviceDocument}' => ['title' => 'Umbenannt '.uniqid()],
            'POST api/v1/service-requests/{serviceRequest}/transition' => ['status' => 'in_progress'],
            'POST api/v1/service-attachments/{serviceAttachment}/report' => ['reason' => 'Fixture-Meldung'],
            'POST api/v1/service-requests/{serviceRequest}/attachments' => ['__files' => ['file' => UploadedFile::fake()->image('probe.png', 20, 20)]],
            'POST api/v1/service-requests/{serviceRequest}/linked-tasks' => self::doneTaskFor($ids['serviceRequest']),
            'POST api/v1/service-requests/{serviceRequest}/appointments' => ['starts_at' => '2027-03-02T09:00:00Z', 'ends_at' => '2027-03-02T10:00:00Z'],
            'PATCH api/v1/appointments/{appointment}' => ['starts_at' => '2027-03-03T09:00:00Z', 'ends_at' => '2027-03-03T10:00:00Z'],
            'POST api/v1/appointments/{appointment}/cancel' => ['reason' => 'Fixture-Grund'],
            'POST api/v1/devices/{device}/warranties' => ['starts_on' => '2026-02-01', 'duration_months' => 24, 'provider' => 'Probe'],
            'PATCH api/v1/warranties/{warranty}' => ['note' => 'Geändert '.uniqid()],
            'POST api/v1/warranties/{warranty}/extensions' => ['new_ends_on' => '2030-01-01', 'reason' => 'Probe'],
            'POST api/v1/warranties/{warranty}/claims' => ['reported_on' => '2026-06-01', 'description' => 'Probe-Fall'],
            'PATCH api/v1/warranty-claims/{warrantyClaim}' => ['status' => 'accepted'],
            'POST api/v1/temporary-access/{access}/revoke' => ['reason' => 'Probe'],
            'POST api/v1/service-requests/{serviceRequest}/assign' => ['assignee_id' => null],
            'POST api/v1/service-requests/{serviceRequest}/reply' => ['body' => 'Fixture-Antwort'],
            'POST api/v1/devices/{device}/reports' => ['report_type' => 'device_sheet', 'locale' => 'de'],
            'POST api/v1/devices/{device}/block', 'POST api/v1/device-components/{link}/detach', 'POST api/v1/devices/{device}/qr-tokens/reissue', 'POST api/v1/qr-tokens/{qrToken}/deactivate' => ['reason' => 'Fixture-Grund'],
            'POST api/v1/devices/{device}/components' => ['child_device_id' => self::spare($org)],
            'POST api/v1/device-components/{link}/swap' => ['child_device_id' => self::spare($org), 'reason' => 'Fixture-Tausch'],
            'PATCH api/v1/organizations/{organization}' => ['name' => 'Umbenannt '.uniqid()],
            'POST api/v1/organizations/{customer}/erase' => ['confirm_name' => (string) Organization::query()->find($ids['customer'])?->name],
            'POST api/v1/organizations/{organization}/admins' => ['name' => 'Probe Admin', 'email' => 'probe-'.uniqid().'@probe.example.test'],
            'PATCH api/v1/sites/{site}' => ['name' => 'Umbenannt '.uniqid()],
            'POST api/v1/sites/{site}/rooms', 'POST api/v1/sites/{site}/departments', 'PATCH api/v1/rooms/{room}', 'PATCH api/v1/departments/{department}' => ['name' => 'Neu '.uniqid()],
            'PUT api/v1/sites/{site}/responsibles' => ['user_ids' => []],
            'PATCH api/v1/catalog/manufacturers/{manufacturer}', 'PATCH api/v1/catalog/brands/{brand}', 'PATCH api/v1/catalog/categories/{category}' => ['name' => 'Umbenannt '.uniqid()],
            'PATCH api/v1/catalog/device-types/{deviceType}', 'POST api/v1/catalog/device-type-versions/{version}/groups', 'PATCH api/v1/catalog/field-groups/{group}' => ['name' => 'Neu '.uniqid()],
            'PATCH api/v1/catalog/device-type-versions/{version}' => ['source' => 'Datenblatt '.uniqid()],
            'POST api/v1/catalog/device-type-versions/{version}/fields' => ['key' => 'k'.bin2hex(random_bytes(3)), 'type' => 'text', 'label' => 'Feld '.uniqid()],
            'POST api/v1/catalog/device-type-versions/{version}/validate' => ['values' => []],
            'PATCH api/v1/catalog/field-definitions/{field}' => ['label' => 'Neu '.uniqid()],
            'POST api/v1/catalog/device-type-versions/{version}/migrations' => ['mode' => 'dry_run'],
            'PATCH api/v1/devices/{device}' => ['name' => 'Umbenannt '.uniqid()],
            'POST api/v1/devices/{device}/decommission' => ['date' => '2026-01-01', 'reason' => 'Fixture-Grund'],
            'PATCH api/v1/catalog/deadline-requirements/{requirement}' => ['name' => 'Umbenannt '.uniqid()],
            'PATCH api/v1/catalog/checklists/{checklist}' => ['name' => 'Umbenannt '.uniqid()],
            'PUT api/v1/catalog/checklist-versions/{checklistVersion}/items' => ['items' => [['key' => 'neu', 'type' => 'text', 'label' => 'Bemerkung']]],
            'PATCH api/v1/catalog/checklist-versions/{checklistVersion}' => ['notes' => 'Notiz '.uniqid()],
            'PATCH api/v1/catalog/deadline-rules/{rule}' => ['source_text' => 'Quelle '.uniqid()],
            'PATCH api/v1/catalog/models/{model}' => ['name' => 'Umbenannt '.uniqid()],
            'POST api/v1/catalog/models/{model}/variants' => ['name' => 'Variante '.uniqid()],
            'PATCH api/v1/catalog/model-variants/{variant}' => ['name' => 'Neu '.uniqid()],
            'PATCH api/v1/catalog/model-revisions/{revision}' => ['source' => 'Datenblatt '.uniqid()],
            'POST api/v1/catalog/model-revisions/{revision}/documents' => ['kind' => 'manual', 'title' => 'Handbuch '.uniqid()],
            'PATCH api/v1/catalog/model-documents/{document}' => ['title' => 'Neu '.uniqid()],
            'PUT api/v1/users/{user}/role' => ['role' => 'employee'],
            'PUT api/v1/users/{user}/organizations' => ['scope' => 'assigned', 'organization_ids' => [$org->id]],
            default => [],
        };
    }

    /** @return array{id: string, marker: string} */
    private static function model(Tenant $tenant, string $what): array
    {
        $m = Manufacturer::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Hersteller '.uniqid()]);
        $t = DeviceType::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Typ '.uniqid()]);
        $tv = DeviceTypeVersion::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $t->id, 'version' => 1]);
        $tv->forceFill(['status' => ReleaseStatus::Approved])->save();
        $model = DeviceModel::query()->create(['tenant_id' => $tenant->id, 'manufacturer_id' => $m->id, 'device_type_id' => $t->id, 'name' => 'Fixture-Modell '.uniqid()]);
        $rev = ModelRevision::query()->create(['tenant_id' => $tenant->id, 'device_model_id' => $model->id, 'revision' => 1, 'device_type_version_id' => $tv->id, 'source' => 'Fixture-Quelle '.uniqid()]);
        if (in_array($what, ['model', 'variant'], true)) {
            $rev->forceFill(['status' => ReleaseStatus::Approved])->save(); // damit „neue Revision ableiten“ möglich ist
        }
        $variant = ModelVariant::query()->create(['tenant_id' => $tenant->id, 'device_model_id' => $model->id, 'name' => 'Fixture-Variante '.uniqid()]);
        $doc = ModelDocument::query()->create(['tenant_id' => $tenant->id, 'model_revision_id' => $rev->id, 'kind' => 'manual', 'title' => 'Fixture-Dokument '.uniqid()]);

        return match ($what) {
            'variant' => ['id' => $variant->id, 'marker' => $variant->name],
            'revision' => ['id' => $rev->id, 'marker' => $model->name],
            'document' => ['id' => $doc->id, 'marker' => $doc->title],
            default => ['id' => $model->id, 'marker' => $model->name],
        };
    }

    /** Prüfaufgabe (offen oder abgeschlossen mit Ergebnisfassung 1) an einem Fixture-Gerät. */
    private static function inspectionTask(Tenant $tenant, Organization $org, bool $done): array
    {
        $plan = self::maintenancePlan($tenant, $org);
        $t = MaintenanceTask::query()->create([
            'tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => $plan->device_id, 'maintenance_plan_id' => $plan->id, 'kind' => 'inspection', 'title' => 'Fixture-Prüfung '.uniqid(),
            'status' => $done ? 'done' : 'open', 'open_key' => $done ? null : $plan->id, 'due_on' => '2026-06-01', 'completed_on' => $done ? '2026-06-02' : null, 'result' => $done ? 'passed' : null,
        ]);
        if ($done) {
            ResultVersion::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'maintenance_task_id' => $t->id, 'version' => 1, 'result' => 'passed']);
        }

        return ['id' => $t->id, 'marker' => $t->title];
    }

    /** Wartungsplan an einem Fixture-Gerät mit freigegebener Regel (ohne Aufgabe). */
    private static function maintenancePlan(Tenant $tenant, Organization $org): MaintenancePlan
    {
        $device = self::device($tenant, $org);
        $req = self::deviceRequirement($device);

        return MaintenancePlan::query()->create(['tenant_id' => $tenant->id, 'organization_id' => $org->id, 'device_id' => $device->id, 'deadline_requirement_id' => $req->id, 'notes' => 'Fixture-Plan '.uniqid()]);
    }

    /** Wartungsanforderung mit freigegebener Zeitregel zum Typ des Geräts. */
    public static function deviceRequirement(Device $device, string $kind = 'maintenance'): DeadlineRequirement
    {
        $req = DeadlineRequirement::query()->create(['tenant_id' => $device->tenant_id, 'device_type_id' => $device->device_type_id, 'kind' => $kind, 'name' => 'Fixture-Wartung '.uniqid()]);
        $v = DeadlineRuleVersion::query()->create([
            'tenant_id' => $device->tenant_id, 'deadline_requirement_id' => $req->id, 'version' => 1, 'interval_type' => 'time', 'time_value' => 12, 'time_unit' => 'months',
            'source_kind' => 'manufacturer', 'source_text' => 'Fixture-Quelle',
        ]);
        $v->forceFill(['status' => ReleaseStatus::Approved])->save();

        return $req;
    }

    /** Checkliste mit Version 1: freigegeben (für „Version ableiten“) oder als Entwurf (für Freigabe, Änderung, Löschen). */
    private static function checklist(Tenant $tenant, bool $approved): array
    {
        $t = DeviceType::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Typ '.uniqid()]);
        $list = Checklist::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $t->id, 'kind' => 'maintenance', 'name' => 'Fixture-Checkliste '.uniqid()]);
        $v = ChecklistVersion::query()->create(['tenant_id' => $tenant->id, 'checklist_id' => $list->id, 'version' => 1]);
        ChecklistItem::query()->create(['tenant_id' => $tenant->id, 'checklist_version_id' => $v->id, 'sort_order' => 1, 'key' => 'sicht', 'type' => 'yes_no', 'label' => 'Sichtprüfung']);
        if ($approved) {
            $v->forceFill(['status' => ReleaseStatus::Approved])->save();
        }

        return ['id' => $approved ? $list->id : $v->id, 'marker' => $list->name];
    }

    /** Fristenanforderung mit Version 1: freigegeben (für „neue Version ableiten“) oder als Entwurf (für Freigabe, Änderung, Löschen). */
    private static function requirement(Tenant $tenant, bool $approved): array
    {
        $t = DeviceType::query()->create(['tenant_id' => $tenant->id, 'name' => 'Fixture-Typ '.uniqid()]);
        $req = DeadlineRequirement::query()->create(['tenant_id' => $tenant->id, 'device_type_id' => $t->id, 'kind' => 'maintenance', 'name' => 'Fixture-Frist '.uniqid()]);
        $v = DeadlineRuleVersion::query()->create([
            'tenant_id' => $tenant->id, 'deadline_requirement_id' => $req->id, 'version' => 1, 'interval_type' => 'time', 'time_value' => 12, 'time_unit' => 'months',
            'source_kind' => 'manufacturer', 'source_text' => 'Fixture-Quelle '.uniqid(),
        ]);
        if ($approved) {
            $v->forceFill(['status' => ReleaseStatus::Approved])->save();
        }

        return ['id' => $approved ? $req->id : $v->id, 'marker' => $req->name];
    }
}

<?php

namespace App\Providers;

use App\Ai\AnthropicProvider;
use App\Ai\TranslationProvider;
use App\Audit\AuditEvent;
use App\Authorization\ArrayManifest;
use App\Authorization\PermissionRegistry;
use App\Catalog\Migration\DeviceValueStore;
use App\Catalog\Migration\EloquentDeviceValueStore;
use App\Documents\Scan\ClamAvScanner;
use App\Documents\Scan\SignatureScanner;
use App\Documents\Scan\VirusScanner;
use App\Events\CounterReadingRecorded;
use App\Events\ServiceAppointmentChanged;
use App\Events\ServiceRequestChanged;
use App\Integrations\Bizzify\BizzifyClient;
use App\Integrations\Bizzify\BizzifyService;
use App\Integrations\Bizzify\HttpBizzifyClient;
use App\Maintenance\MaintenanceManager;
use App\Models\Appointment;
use App\Models\Brand;
use App\Models\Checklist;
use App\Models\ChecklistVersion;
use App\Models\CounterReading;
use App\Models\DeadlineRequirement;
use App\Models\DeadlineRuleVersion;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceCategory;
use App\Models\DeviceHandover;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\DeviceTypeVersion;
use App\Models\Document;
use App\Models\ExportRun;
use App\Models\FieldDefinition;
use App\Models\FieldGroup;
use App\Models\Finding;
use App\Models\ImportRun;
use App\Models\ImportTemplate;
use App\Models\InspectionType;
use App\Models\Installation;
use App\Models\LabelBatch;
use App\Models\License;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\Manufacturer;
use App\Models\MeasuringInstrument;
use App\Models\ModelDocument;
use App\Models\ModelRevision;
use App\Models\ModelVariant;
use App\Models\Organization;
use App\Models\Report;
use App\Models\ServiceAttachment;
use App\Models\ServiceRequest;
use App\Models\Site;
use App\Models\SiteRoom;
use App\Models\SupportAccessGrant;
use App\Models\TemporaryAccess;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\TenantSetting;
use App\Models\Training;
use App\Models\TypeMigrationRun;
use App\Models\User;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Modules\LicenseService;
use App\Modules\ModuleManager;
use App\Modules\ModuleRegistry;
use App\Notifications\Center\ServiceNotifier;
use App\Policies\AppointmentPolicy;
use App\Policies\AuditEventPolicy;
use App\Policies\BrandPolicy;
use App\Policies\ChecklistPolicy;
use App\Policies\ChecklistVersionPolicy;
use App\Policies\CounterReadingPolicy;
use App\Policies\DeadlineRequirementPolicy;
use App\Policies\DeadlineRuleVersionPolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\DeviceCategoryPolicy;
use App\Policies\DeviceHandoverPolicy;
use App\Policies\DeviceModelPolicy;
use App\Policies\DevicePolicy;
use App\Policies\DeviceTypePolicy;
use App\Policies\DeviceTypeVersionPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\ExportPolicy;
use App\Policies\FieldDefinitionPolicy;
use App\Policies\FieldGroupPolicy;
use App\Policies\FindingPolicy;
use App\Policies\ImportPolicy;
use App\Policies\InspectionTypePolicy;
use App\Policies\InstallationPolicy;
use App\Policies\LabelBatchPolicy;
use App\Policies\LicensePolicy;
use App\Policies\MaintenancePlanPolicy;
use App\Policies\MaintenanceTaskPolicy;
use App\Policies\ManufacturerPolicy;
use App\Policies\MeasuringInstrumentPolicy;
use App\Policies\ModelDocumentPolicy;
use App\Policies\ModelRevisionPolicy;
use App\Policies\ModelVariantPolicy;
use App\Policies\OrganizationPolicy;
use App\Policies\ReportPolicy;
use App\Policies\ServiceAttachmentPolicy;
use App\Policies\ServiceRequestPolicy;
use App\Policies\SitePolicy;
use App\Policies\SiteRoomPolicy;
use App\Policies\SupportAccessGrantPolicy;
use App\Policies\TemporaryAccessPolicy;
use App\Policies\TenantModulePolicy;
use App\Policies\TenantPolicy;
use App\Policies\TenantSettingPolicy;
use App\Policies\TrainingPolicy;
use App\Policies\TypeMigrationRunPolicy;
use App\Policies\UserPolicy;
use App\Policies\WarrantyClaimPolicy;
use App\Policies\WarrantyPolicy;
use App\Tenancy\SupportAccessContext;
use App\Tenancy\TenantAwareUserProvider;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(BizzifyClient::class, HttpBizzifyClient::class);
        $this->app->bind(TranslationProvider::class, fn () => match (config('ai.translation.provider')) {
            default => new AnthropicProvider,
        });
        $this->app->bind(VirusScanner::class, fn () => config('documents.scanner') === 'clamav' ? new ClamAvScanner : new SignatureScanner);
        $this->app->scoped(TenantContext::class);
        $this->app->bind(DeviceValueStore::class, EloquentDeviceValueStore::class);

        // Alle Manifeste: Kernmodule aus config/modules.php (core) und optionale Module (manifests)
        $this->app->singleton(ModuleRegistry::class, function ($app) {
            $entries = [];
            foreach (config('modules.core') as $module => $def) {
                $entries[] = [new ArrayManifest($module, $def['permissions'], $def['roles'] ?? []), true];
            }
            foreach (config('modules.manifests') as $class) {
                $entries[] = [$app->make($class), false];
            }

            return new ModuleRegistry($entries);
        });
        $this->app->singleton(PermissionRegistry::class, function ($app) {
            $manifests = [];
            foreach (config('modules.core') as $module => $def) {
                $manifests[] = new ArrayManifest($module, $def['permissions'], $def['roles'] ?? []);
            }
            foreach (config('modules.manifests') as $class) {
                $manifests[] = $app->make($class);
            }

            return new PermissionRegistry($manifests);
        });
        $this->app->scoped(SupportAccessContext::class);
        $this->app->scoped(LicenseService::class);
        $this->app->scoped(ModuleManager::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Jede Berechtigung ist als Gate verfügbar: $user->can('users.manage')
        foreach ($this->app->make(PermissionRegistry::class)->keys() as $key) {
            Gate::define($key, fn (User $user) => $user->hasPermission($key));
        }

        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(AuditEvent::class, AuditEventPolicy::class);
        Gate::policy(License::class, LicensePolicy::class);
        Gate::policy(TenantModule::class, TenantModulePolicy::class);
        Gate::policy(TenantSetting::class, TenantSettingPolicy::class);
        Gate::policy(Manufacturer::class, ManufacturerPolicy::class);
        Gate::policy(Brand::class, BrandPolicy::class);
        Gate::policy(DeviceCategory::class, DeviceCategoryPolicy::class);
        Gate::policy(DeviceType::class, DeviceTypePolicy::class);
        Gate::policy(DeviceModel::class, DeviceModelPolicy::class);
        Gate::policy(Device::class, DevicePolicy::class);
        Gate::policy(LabelBatch::class, LabelBatchPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(ImportRun::class, ImportPolicy::class);
        Gate::policy(ExportRun::class, ExportPolicy::class);
        Gate::policy(Checklist::class, ChecklistPolicy::class);
        Gate::policy(MeasuringInstrument::class, MeasuringInstrumentPolicy::class);
        Gate::policy(MaintenancePlan::class, MaintenancePlanPolicy::class);
        Gate::policy(Finding::class, FindingPolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        Gate::policy(ServiceRequest::class, ServiceRequestPolicy::class);
        Gate::policy(Warranty::class, WarrantyPolicy::class);
        Gate::policy(WarrantyClaim::class, WarrantyClaimPolicy::class);
        Gate::policy(Appointment::class, AppointmentPolicy::class);
        Gate::policy(TemporaryAccess::class, TemporaryAccessPolicy::class);
        Gate::policy(ServiceAttachment::class, ServiceAttachmentPolicy::class);
        Gate::policy(InspectionType::class, InspectionTypePolicy::class);
        Gate::policy(MaintenanceTask::class, MaintenanceTaskPolicy::class);
        // Ein neuer Zählerstand stößt die Fristneuberechnung der Wartungsaufgaben an (DB-066)
        Event::listen(CounterReadingRecorded::class, fn (CounterReadingRecorded $e) => app(MaintenanceManager::class)->generateAll($e->reading->device_id));
        // Benachrichtigungen (DB-088): Service-Ereignisse und Termine; ein Fehler dort bricht den Auslöser nie ab
        Event::listen(ServiceRequestChanged::class, function (ServiceRequestChanged $e) {
            try {
                app(ServiceNotifier::class)->request($e);
            } catch (\Throwable $x) {
                report($x);
            }
        });
        // Bizzify (DB-098): abgeschlossener Serviceeinsatz → Rückmeldung vormerken (nur Eastcon-Mandant, nur wenn aktiviert)
        Event::listen(ServiceRequestChanged::class, function (ServiceRequestChanged $e) {
            if ($e->change === 'status' && $e->status === 'completed') {
                try {
                    $r = ServiceRequest::query()->find($e->serviceRequestId);
                    $r && app(BizzifyService::class)->queueFeedback($r);
                } catch (\Throwable $x) {
                    report($x);
                }
            }
        });
        Event::listen(ServiceAppointmentChanged::class, function (ServiceAppointmentChanged $e) {
            try {
                app(ServiceNotifier::class)->appointment($e);
            } catch (\Throwable $x) {
                report($x);
            }
        });
        Gate::policy(CounterReading::class, CounterReadingPolicy::class);
        Gate::policy(ChecklistVersion::class, ChecklistVersionPolicy::class);
        Gate::policy(Installation::class, InstallationPolicy::class);
        Gate::policy(Training::class, TrainingPolicy::class);
        Gate::policy(DeviceHandover::class, DeviceHandoverPolicy::class);
        Gate::policy(ImportTemplate::class, ImportPolicy::class);
        Gate::policy(ModelVariant::class, ModelVariantPolicy::class);
        Gate::policy(ModelRevision::class, ModelRevisionPolicy::class);
        Gate::policy(ModelDocument::class, ModelDocumentPolicy::class);
        Gate::policy(DeviceTypeVersion::class, DeviceTypeVersionPolicy::class);
        Gate::policy(FieldGroup::class, FieldGroupPolicy::class);
        Gate::policy(FieldDefinition::class, FieldDefinitionPolicy::class);
        Gate::policy(DeadlineRequirement::class, DeadlineRequirementPolicy::class);
        Gate::policy(DeadlineRuleVersion::class, DeadlineRuleVersionPolicy::class);
        Gate::policy(TypeMigrationRun::class, TypeMigrationRunPolicy::class);
        Gate::policy(Site::class, SitePolicy::class);
        Gate::policy(SiteRoom::class, SiteRoomPolicy::class);
        Gate::policy(Department::class, DepartmentPolicy::class);
        Gate::policy(SupportAccessGrant::class, SupportAccessGrantPolicy::class);
        Gate::policy(Tenant::class, TenantPolicy::class);

        Auth::provider('tenant-eloquent', fn ($app, array $config) => new TenantAwareUserProvider($app['hash'], $config['model']));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.login'))->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('mfa', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.mfa'))->by(($request->hasSession() ? $request->session()->getId() : '').'|'.$request->ip()));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.password_reset'))->by($request->ip()));
        // Allgemeine Grenze für die API: je angemeldetem Benutzer, sonst je IP
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.api'))->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        // QR-Auflösung (öffentlich erreichbar, Aufzählung von Geräten verhindern); wird von der Gerätemodul-Route verwendet
        RateLimiter::for('qr', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.qr'))->by($request->ip()));
    }
}

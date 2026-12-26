<?php

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuditEventController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BizzifyController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\ChecklistController;
use App\Http\Controllers\Api\V1\CounterReadingController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeadlineRequirementController;
use App\Http\Controllers\Api\V1\DeadlineRuleVersionController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\DeviceCategoryController;
use App\Http\Controllers\Api\V1\DeviceComponentController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\DeviceHandoverController;
use App\Http\Controllers\Api\V1\DeviceQrController;
use App\Http\Controllers\Api\V1\DeviceRecordController;
use App\Http\Controllers\Api\V1\DeviceTypeController;
use App\Http\Controllers\Api\V1\DeviceTypeVersionController;
use App\Http\Controllers\Api\V1\DocumentController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\FieldDefinitionController;
use App\Http\Controllers\Api\V1\FieldGroupController;
use App\Http\Controllers\Api\V1\ImportController;
use App\Http\Controllers\Api\V1\InspectionController;
use App\Http\Controllers\Api\V1\InstrumentController;
use App\Http\Controllers\Api\V1\LabelController;
use App\Http\Controllers\Api\V1\MaintenanceController;
use App\Http\Controllers\Api\V1\ManufacturerController;
use App\Http\Controllers\Api\V1\MfaController;
use App\Http\Controllers\Api\V1\ModelController;
use App\Http\Controllers\Api\V1\ModelDocumentController;
use App\Http\Controllers\Api\V1\ModelRevisionController;
use App\Http\Controllers\Api\V1\ModelVariantController;
use App\Http\Controllers\Api\V1\ModuleController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\OrganizationEndingController;
use App\Http\Controllers\Api\V1\Platform\SupportAccessController as PlatformSupportAccessController;
use App\Http\Controllers\Api\V1\Platform\TenantController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ResponsibilityController;
use App\Http\Controllers\Api\V1\RetentionSettingsController;
use App\Http\Controllers\Api\V1\ServiceRequestController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Controllers\Api\V1\SiteRoomController;
use App\Http\Controllers\Api\V1\SupportAccessController;
use App\Http\Controllers\Api\V1\TemporaryAccessController;
use App\Http\Controllers\Api\V1\TranslationController;
use App\Http\Controllers\Api\V1\TypeMigrationController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\WarrantyController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:api')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'time' => now()->toIso8601String(),
    ]))->middleware('access:public');

    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->middleware(['access:public', 'throttle:login']);
        Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware(['access:public', 'throttle:password-reset']);
        // Zweiter Faktor während der angefangenen Anmeldung (Sitzung merkt sich den Benutzer, er ist noch nicht angemeldet)
        Route::post('/mfa/verify', [MfaController::class, 'verify'])->middleware(['access:public', 'throttle:mfa']);
        Route::post('/mfa/setup', [MfaController::class, 'setup'])->middleware(['access:public', 'throttle:mfa']);
        Route::post('/mfa/confirm', [MfaController::class, 'confirm'])->middleware(['access:public', 'throttle:mfa']);
        Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware(['access:public', 'throttle:password-reset']);

        Route::middleware(['auth:sanctum', 'tenant.context', 'access:authenticated'])->group(function () {
            Route::post('/mfa/recovery-codes', [MfaController::class, 'regenerateRecoveryCodes'])->middleware('throttle:mfa');
            Route::delete('/mfa', [MfaController::class, 'disable']);
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/password/change', [AuthController::class, 'changePassword']);
        });
    });

    Route::middleware(['auth:sanctum', 'tenant.context', 'access:authenticated'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/audit-events', [AuditEventController::class, 'index'])->middleware('can:audit.view');
        Route::get('/audit-events/export', [AuditEventController::class, 'export'])->middleware('can:audit.view');
        Route::delete('/users/{user}/mfa', [MfaController::class, 'reset'])->middleware('can:users.manage');
        Route::get('/modules', [ModuleController::class, 'index'])->middleware('can:settings.view');
        Route::post('/modules/enable', [ModuleController::class, 'enable'])->middleware('can:settings.manage');
        Route::post('/modules/disable', [ModuleController::class, 'disable'])->middleware('can:settings.manage');
        // Plattformverwaltung: nur Verwaltungsdaten der Mandanten (kein Zugriff auf Mandantendaten)
        Route::prefix('platform')->middleware('can:platform.manage_tenants')->group(function () {
            Route::get('/tenants', [TenantController::class, 'index']);
            Route::post('/tenants', [TenantController::class, 'store']);
            Route::get('/tenants/{tenant}', [TenantController::class, 'show']);
            Route::patch('/tenants/{tenant}', [TenantController::class, 'update']);
            Route::post('/tenants/{tenant}/suspend', [TenantController::class, 'suspend']);
            Route::post('/tenants/{tenant}/activate', [TenantController::class, 'activate']);
            Route::put('/tenants/{tenant}/license', [TenantController::class, 'assignLicense']);
            Route::post('/tenants/{tenant}/license/renew', [TenantController::class, 'renewLicense']);
            Route::post('/tenants/{tenant}/admins', [TenantController::class, 'inviteAdmin']);
        });
        Route::prefix('platform')->middleware('can:platform.request_support')->group(function () {
            Route::get('/tenants/{tenant}/support-access', [PlatformSupportAccessController::class, 'index']);
            Route::post('/tenants/{tenant}/support-access', [PlatformSupportAccessController::class, 'store']);
            Route::post('/support-access/enter', [PlatformSupportAccessController::class, 'enter']);
            Route::post('/support-access/leave', [PlatformSupportAccessController::class, 'leave']);
        });
        // Mandantenseite: Anfragen der Plattformverwaltung freigeben
        Route::get('/support-access', [SupportAccessController::class, 'index'])->middleware('can:support.grant');
        Route::post('/support-access/{grant}/approve', [SupportAccessController::class, 'approve'])->middleware('can:support.grant');
        Route::post('/support-access/{grant}/deny', [SupportAccessController::class, 'deny'])->middleware('can:support.grant');
        Route::post('/support-access/{grant}/revoke', [SupportAccessController::class, 'revoke'])->middleware('can:support.grant');
        Route::patch('/profile', [ProfileController::class, 'update']);
        Route::get('/users', [UserController::class, 'index'])->middleware('can:users.view');
        Route::get('/users/roles', [UserController::class, 'assignableRoles'])->middleware('can:users.view');
        Route::post('/users', [UserController::class, 'store'])->middleware('can:users.manage');
        Route::put('/users/{user}/role', [UserController::class, 'changeRole'])->middleware('can:users.manage');
        Route::post('/users/{user}/disable', [UserController::class, 'disable'])->middleware('can:users.manage');
        Route::post('/users/{user}/enable', [UserController::class, 'enable'])->middleware('can:users.manage');
        // Geräte (Geräteakte)
        Route::get('/devices', [DeviceController::class, 'index'])->middleware('can:devices.view');
        Route::post('/devices', [DeviceController::class, 'store'])->middleware('can:devices.manage');
        Route::get('/devices/{device}', [DeviceController::class, 'show'])->middleware('can:devices.view');
        Route::patch('/devices/{device}', [DeviceController::class, 'update'])->middleware('can:devices.manage');
        Route::post('/devices/{device}/decommission', [DeviceController::class, 'decommission'])->middleware('can:devices.decommission');
        Route::post('/devices/{device}/status', [DeviceController::class, 'setStatus'])->middleware('can:devices.manage');
        Route::post('/devices/{device}/block', [DeviceController::class, 'block'])->middleware('can:devices.manage');
        Route::post('/devices/{device}/release', [DeviceController::class, 'release'])->middleware('can:devices.release');
        Route::get('/devices/{device}/components', [DeviceComponentController::class, 'index'])->middleware('can:devices.view');
        Route::post('/devices/{device}/components', [DeviceComponentController::class, 'store'])->middleware('can:devices.manage');
        Route::post('/device-components/{link}/detach', [DeviceComponentController::class, 'detach'])->middleware('can:devices.manage');
        Route::post('/device-components/{link}/swap', [DeviceComponentController::class, 'swap'])->middleware('can:devices.manage');
        Route::get('/devices/{device}/qr-tokens', [DeviceQrController::class, 'index'])->middleware('can:devices.view');
        Route::post('/devices/{device}/qr-tokens', [DeviceQrController::class, 'store'])->middleware('can:devices.manage');
        Route::post('/devices/{device}/qr-tokens/reissue', [DeviceQrController::class, 'reissue'])->middleware('can:devices.manage');
        Route::post('/qr-tokens/{qrToken}/deactivate', [DeviceQrController::class, 'deactivate'])->middleware('can:devices.manage');
        // QR-Auflösung: nur angemeldet, begrenzt je IP; Antwort enthält nur die Gerätekennung nach Policy-Prüfung
        Route::post('/qr/resolve', [DeviceQrController::class, 'resolve'])->middleware('throttle:qr');
        // Service Desk (DB-080)
        Route::get('/service-requests', [ServiceRequestController::class, 'index'])->middleware('can:service.view');
        Route::post('/service-requests', [ServiceRequestController::class, 'store'])->middleware('can:service.create');
        Route::get('/service-requests/{serviceRequest}', [ServiceRequestController::class, 'show'])->middleware('can:service.view');
        Route::post('/service-requests/{serviceRequest}/transition', [ServiceRequestController::class, 'transition'])->middleware('can:service.reply');
        Route::post('/service-requests/{serviceRequest}/assign', [ServiceRequestController::class, 'assign'])->middleware('can:service.manage');
        Route::post('/service-requests/{serviceRequest}/reply', [ServiceRequestController::class, 'reply'])->middleware('can:service.reply');
        Route::post('/service-requests/{serviceRequest}/reopen', [ServiceRequestController::class, 'reopen'])->middleware('can:service.manage');
        Route::post('/service-requests/{serviceRequest}/attachments', [ServiceRequestController::class, 'attach'])->middleware('can:service.reply');
        Route::post('/service-attachments/{serviceAttachment}/report', [ServiceRequestController::class, 'reportAttachment'])->middleware('can:service.reply');
        Route::post('/service-requests/{serviceRequest}/linked-tasks', [ServiceRequestController::class, 'linkTask'])->middleware('can:service.work');
        Route::get('/appointments', [AppointmentController::class, 'index'])->middleware('can:service.view');
        Route::post('/service-requests/{serviceRequest}/appointments', [AppointmentController::class, 'store'])->middleware('can:service.work');
        Route::patch('/appointments/{appointment}', [AppointmentController::class, 'update'])->middleware('can:service.work');
        Route::post('/appointments/{appointment}/confirm', [AppointmentController::class, 'confirm'])->middleware('can:service.reply');
        Route::post('/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->middleware('can:service.reply');
        Route::post('/service-requests/{serviceRequest}/work-orders', [ServiceRequestController::class, 'documentWork'])->middleware('can:service.work');
        // Zeitlich begrenzter Zugang externer Prüfer (DB-099)
        Route::get('/temporary-access', [TemporaryAccessController::class, 'index'])->middleware('can:users.view');
        Route::post('/temporary-access', [TemporaryAccessController::class, 'store'])->middleware('can:users.manage');
        Route::post('/temporary-access/{access}/revoke', [TemporaryAccessController::class, 'revoke'])->middleware('can:users.manage');
        // Bizzify nur für den Eastcon-Mandanten (DB-097/098); andere Mandanten erhalten 404
        Route::get('/integrations/bizzify', [BizzifyController::class, 'status'])->middleware('can:settings.view');
        Route::put('/integrations/bizzify', [BizzifyController::class, 'setEnabled'])->middleware('can:settings.manage');
        Route::get('/integrations/bizzify/contacts', [BizzifyController::class, 'contacts'])->middleware('can:organizations.manage');
        Route::post('/integrations/bizzify/matches', [BizzifyController::class, 'matches'])->middleware('can:organizations.manage');
        Route::put('/integrations/bizzify/links', [BizzifyController::class, 'link'])->middleware('can:organizations.manage');
        Route::delete('/integrations/bizzify/links', [BizzifyController::class, 'unlink'])->middleware('can:organizations.manage');
        Route::get('/integrations/bizzify/suggestions', [BizzifyController::class, 'suggestions'])->middleware('can:devices.import');
        Route::post('/integrations/bizzify/pull', [BizzifyController::class, 'pull'])->middleware('can:devices.import');
        Route::post('/integrations/bizzify/suggestions/accept', [BizzifyController::class, 'accept'])->middleware('can:devices.import');
        Route::post('/integrations/bizzify/suggestions/dismiss', [BizzifyController::class, 'dismiss'])->middleware('can:devices.import');
        Route::get('/integrations/bizzify/outbox', [BizzifyController::class, 'outbox'])->middleware('can:settings.view');
        Route::post('/integrations/bizzify/outbox/retry', [BizzifyController::class, 'retryOutbox'])->middleware('can:settings.manage');
        // KI-Übersetzung auf Anforderung (DB-095)
        Route::post('/translations', [TranslationController::class, 'store'])->middleware('can:translations.use');
        Route::get('/settings/ai-translation', [TranslationController::class, 'settings'])->middleware('can:settings.view');
        Route::put('/settings/ai-translation', [TranslationController::class, 'saveSettings'])->middleware('can:settings.manage');
        // Eigene Benachrichtigungen (DB-088)
        Route::get('/notifications', [NotificationController::class, 'index'])->middleware('access:authenticated');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->middleware('access:authenticated');
        Route::post('/notifications/read', [NotificationController::class, 'read'])->middleware('access:authenticated');
        Route::get('/notification-preferences', [NotificationController::class, 'preferences'])->middleware('access:authenticated');
        Route::put('/notification-preferences', [NotificationController::class, 'savePreferences'])->middleware('access:authenticated');
        // Garantien (DB-086)
        Route::get('/warranties', [WarrantyController::class, 'index'])->middleware('can:warranties.view');
        Route::get('/devices/{device}/warranties', [WarrantyController::class, 'forDevice'])->middleware('can:warranties.view');
        Route::post('/devices/{device}/warranties', [WarrantyController::class, 'store'])->middleware('can:warranties.manage');
        Route::get('/warranties/{warranty}', [WarrantyController::class, 'show'])->middleware('can:warranties.view');
        Route::patch('/warranties/{warranty}', [WarrantyController::class, 'update'])->middleware('can:warranties.manage');
        Route::post('/warranties/{warranty}/extensions', [WarrantyController::class, 'extend'])->middleware('can:warranties.manage');
        Route::post('/warranties/{warranty}/claims', [WarrantyController::class, 'addClaim'])->middleware('can:warranties.manage');
        Route::patch('/warranty-claims/{warrantyClaim}', [WarrantyController::class, 'decideClaim'])->middleware('can:warranties.manage');
        // Dashboard (DB-077)
        Route::get('/dashboard', [DashboardController::class, 'summary'])->middleware('can:devices.view');
        Route::get('/dashboard/deadlines', [DashboardController::class, 'deadlines'])->middleware('can:devices.view');
        Route::get('/dashboard/appointments', [DashboardController::class, 'appointments'])->middleware('can:devices.view');
        Route::get('/dashboard/devices', [DashboardController::class, 'devices'])->middleware('can:devices.view');
        // PDF-Protokolle (DB-073); Auslieferung des PDF über das Dokumentenzentrum
        Route::get('/devices/{device}/reports', [ReportController::class, 'index'])->middleware('can:maintenance.view');
        Route::post('/devices/{device}/reports', [ReportController::class, 'store'])->middleware('can:maintenance.perform');
        Route::get('/reports/{report}', [ReportController::class, 'show'])->middleware('can:maintenance.view');
        // Prüfungen (DB-069): Rechte wie die Wartung (maintenance.*)
        Route::get('/inspection-types', [InspectionController::class, 'types'])->middleware('can:maintenance.view');
        Route::post('/inspection-types', [InspectionController::class, 'storeType'])->middleware('can:maintenance.manage');
        Route::get('/devices/{device}/inspection-plans', [InspectionController::class, 'plans'])->middleware('can:maintenance.view');
        Route::post('/devices/{device}/inspection-plans', [InspectionController::class, 'storePlan'])->middleware('can:maintenance.manage');
        Route::get('/inspection-tasks', [InspectionController::class, 'tasks'])->middleware('can:maintenance.view');
        Route::post('/inspection-tasks/{inspectionTask}/complete', [InspectionController::class, 'complete'])->middleware('can:maintenance.perform');
        Route::get('/inspection-tasks/{inspectionTask}/versions', [InspectionController::class, 'versions'])->middleware('can:maintenance.view');
        Route::post('/inspection-tasks/{reviewedTask}/amend', [InspectionController::class, 'amend'])->middleware('can:maintenance.perform');
        Route::get('/findings', [InspectionController::class, 'findings'])->middleware('can:maintenance.view');
        Route::post('/findings/{finding}/resolve', [InspectionController::class, 'resolveFinding'])->middleware('can:maintenance.perform');
        // Messmittel und Kalibrierung (DB-068)
        Route::get('/instruments', [InstrumentController::class, 'index'])->middleware('can:instruments.view');
        Route::post('/instruments', [InstrumentController::class, 'store'])->middleware('can:instruments.manage');
        Route::get('/instruments/{instrument}', [InstrumentController::class, 'show'])->middleware('can:instruments.view');
        Route::patch('/instruments/{instrument}', [InstrumentController::class, 'update'])->middleware('can:instruments.manage');
        Route::post('/instruments/{instrument}/retire', [InstrumentController::class, 'retire'])->middleware('can:instruments.manage');
        Route::get('/instruments/{instrument}/calibrations', [InstrumentController::class, 'calibrations'])->middleware('can:instruments.view');
        Route::post('/instruments/{instrument}/calibrations', [InstrumentController::class, 'calibrate'])->middleware('can:instruments.manage');
        // Wartungspläne und -aufgaben (DB-067)
        Route::get('/devices/{device}/maintenance-plans', [MaintenanceController::class, 'plans'])->middleware('can:maintenance.view');
        Route::post('/devices/{device}/maintenance-plans', [MaintenanceController::class, 'storePlan'])->middleware('can:maintenance.manage');
        Route::patch('/maintenance-plans/{maintenancePlan}', [MaintenanceController::class, 'updatePlan'])->middleware('can:maintenance.manage');
        Route::get('/calendar', [MaintenanceController::class, 'calendar'])->middleware('can:maintenance.view');
        Route::get('/maintenance-tasks', [MaintenanceController::class, 'tasks'])->middleware('can:maintenance.view');
        Route::get('/maintenance-tasks/{maintenanceTask}', [MaintenanceController::class, 'task'])->middleware('can:maintenance.view');
        Route::patch('/maintenance-tasks/{maintenanceTask}', [MaintenanceController::class, 'schedule'])->middleware('can:maintenance.manage');
        Route::post('/maintenance-tasks/{maintenanceTask}/complete', [MaintenanceController::class, 'complete'])->middleware('can:maintenance.perform');
        Route::post('/maintenance-tasks/{maintenanceTask}/cancel', [MaintenanceController::class, 'cancel'])->middleware('can:maintenance.manage');
        // Zählerstände (DB-066)
        Route::get('/devices/{device}/counter-readings', [CounterReadingController::class, 'index'])->middleware('can:devices.view');
        Route::get('/devices/{device}/counters', [CounterReadingController::class, 'current'])->middleware('can:devices.view');
        Route::post('/devices/{device}/counter-readings', [CounterReadingController::class, 'store'])->middleware('can:devices.manage');
        // Register der Geräteakte: Installation und Einweisung (DB-063)
        Route::get('/devices/{device}/installations', [DeviceRecordController::class, 'installations'])->middleware('can:devices.view');
        Route::post('/devices/{device}/installations', [DeviceRecordController::class, 'storeInstallation'])->middleware('can:devices.manage');
        Route::patch('/installations/{installation}', [DeviceRecordController::class, 'updateInstallation'])->middleware('can:devices.manage');
        Route::get('/devices/{device}/trainings', [DeviceRecordController::class, 'trainings'])->middleware('can:devices.view');
        Route::post('/devices/{device}/trainings', [DeviceRecordController::class, 'storeTraining'])->middleware('can:devices.manage');
        Route::patch('/trainings/{training}', [DeviceRecordController::class, 'updateTraining'])->middleware('can:devices.manage');
        Route::post('/trainings/{training}/anonymize', [DeviceRecordController::class, 'anonymizeTraining'])->middleware('can:devices.release');
        // Geräteübergabe an einen anderen Kunden (nur Serviceorganisation, devices.handover) und Archivkopien
        Route::get('/devices/{device}/handover', [DeviceHandoverController::class, 'preview'])->middleware('can:devices.handover');
        Route::post('/devices/{device}/handover', [DeviceHandoverController::class, 'store'])->middleware('can:devices.handover');
        Route::get('/device-handovers', [DeviceHandoverController::class, 'index'])->middleware('can:devices.view');
        Route::get('/device-handovers/{handover}', [DeviceHandoverController::class, 'show'])->middleware('can:devices.view');
        // CSV-Export von Gerätelisten (Berechtigung devices.export; Datei zeitlich begrenzt abrufbar)
        Route::get('/exports/columns', [ExportController::class, 'columns'])->middleware('can:devices.export');
        Route::get('/exports', [ExportController::class, 'index'])->middleware('can:devices.export');
        Route::post('/exports/reports', [ExportController::class, 'storeReport'])->middleware('can:devices.export');
        Route::post('/exports/devices', [ExportController::class, 'storeDevices'])->middleware('can:devices.export');
        Route::get('/exports/{exportRun}', [ExportController::class, 'show'])->middleware('can:devices.export');
        Route::get('/exports/{exportRun}/download', [ExportController::class, 'download'])->middleware('can:devices.export');
        // CSV-Import von Geräten (Berechtigung devices.import); Upload-Route ohne Pfadparameter
        Route::get('/imports', [ImportController::class, 'index'])->middleware('can:devices.import');
        Route::post('/imports', [ImportController::class, 'store'])->middleware('can:devices.import');
        Route::get('/import-templates', [ImportController::class, 'templates'])->middleware('can:devices.import');
        Route::get('/imports/{importRun}', [ImportController::class, 'show'])->middleware('can:devices.import');
        Route::get('/imports/{importRun}/targets', [ImportController::class, 'targets'])->middleware('can:devices.import');
        Route::put('/imports/{importRun}/mapping', [ImportController::class, 'mapping'])->middleware('can:devices.import');
        Route::post('/imports/{importRun}/run', [ImportController::class, 'run'])->middleware('can:devices.import');
        Route::post('/imports/{importRun}/cancel', [ImportController::class, 'cancel'])->middleware('can:devices.import');
        Route::get('/imports/{importRun}/report', [ImportController::class, 'report'])->middleware('can:devices.import');
        // Dokumentenzentrum (Dateien nur über den berechtigten Abruf; Upload-Routen ohne Pfadparameter: Gerät/Dokument im Formular)
        Route::get('/documents', [DocumentController::class, 'index'])->middleware('can:documents.view');
        Route::post('/documents', [DocumentController::class, 'store'])->middleware('can:documents.manage');
        Route::post('/document-versions', [DocumentController::class, 'storeVersion'])->middleware('can:documents.manage');
        Route::get('/documents/{deviceDocument}', [DocumentController::class, 'show'])->middleware('can:documents.view');
        Route::patch('/documents/{deviceDocument}', [DocumentController::class, 'update'])->middleware('can:documents.manage');
        Route::get('/document-versions/{docVersion}/download', [DocumentController::class, 'download'])->middleware('can:documents.view');
        // QR-Etiketten (PDF als Hintergrundjob)
        Route::get('/labels/settings', [LabelController::class, 'settings'])->middleware('can:devices.view');
        Route::put('/labels/settings', [LabelController::class, 'saveSettings'])->middleware('can:settings.manage');
        Route::post('/labels', [LabelController::class, 'store'])->middleware('can:devices.manage');
        Route::post('/devices/{device}/labels', [LabelController::class, 'storeForDevice'])->middleware('can:devices.manage');
        Route::get('/label-batches/{batch}', [LabelController::class, 'show'])->middleware('can:devices.manage');
        Route::get('/label-batches/{batch}/download', [LabelController::class, 'download'])->middleware('can:devices.manage');
        // Katalog: Hersteller, Marken, Kategorien (global oder mandanteneigen)
        Route::get('/catalog/manufacturers', [ManufacturerController::class, 'index'])->middleware('can:catalog.view');
        Route::post('/catalog/manufacturers', [ManufacturerController::class, 'store'])->middleware('can:catalog.manage');
        Route::get('/catalog/manufacturers/{manufacturer}', [ManufacturerController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/manufacturers/{manufacturer}', [ManufacturerController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/manufacturers/{manufacturer}', [ManufacturerController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/manufacturers/{manufacturer}/copy', [ManufacturerController::class, 'copy'])->middleware('can:catalog.manage');
        Route::get('/catalog/brands', [BrandController::class, 'index'])->middleware('can:catalog.view');
        Route::post('/catalog/brands', [BrandController::class, 'store'])->middleware('can:catalog.manage');
        Route::get('/catalog/brands/{brand}', [BrandController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/brands/{brand}', [BrandController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/brands/{brand}', [BrandController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/brands/{brand}/copy', [BrandController::class, 'copy'])->middleware('can:catalog.manage');
        Route::get('/catalog/categories', [DeviceCategoryController::class, 'index'])->middleware('can:catalog.view');
        Route::post('/catalog/categories', [DeviceCategoryController::class, 'store'])->middleware('can:catalog.manage');
        Route::get('/catalog/categories/{category}', [DeviceCategoryController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/categories/{category}', [DeviceCategoryController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/categories/{category}', [DeviceCategoryController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/categories/{category}/copy', [DeviceCategoryController::class, 'copy'])->middleware('can:catalog.manage');
        // Gerätetypen, Typversionen, Feldgruppen
        Route::get('/catalog/device-types', [DeviceTypeController::class, 'index'])->middleware('can:catalog.view');
        Route::post('/catalog/device-types', [DeviceTypeController::class, 'store'])->middleware('can:catalog.manage');
        Route::get('/catalog/device-types/{deviceType}', [DeviceTypeController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/device-types/{deviceType}', [DeviceTypeController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/device-types/{deviceType}', [DeviceTypeController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/device-types/{deviceType}/copy', [DeviceTypeController::class, 'copy'])->middleware('can:catalog.manage');
        Route::post('/catalog/device-types/{deviceType}/versions', [DeviceTypeController::class, 'deriveVersion'])->middleware('can:catalog.manage');
        Route::get('/catalog/device-type-versions/{version}', [DeviceTypeVersionController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/device-type-versions/{version}', [DeviceTypeVersionController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/device-type-versions/{version}', [DeviceTypeVersionController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/device-type-versions/{version}/approve', [DeviceTypeVersionController::class, 'approve'])->middleware('can:catalog.manage');
        Route::post('/catalog/device-type-versions/{version}/withdraw', [DeviceTypeVersionController::class, 'withdraw'])->middleware('can:catalog.manage');
        Route::post('/catalog/device-type-versions/{version}/groups', [DeviceTypeVersionController::class, 'storeGroup'])->middleware('can:catalog.manage');
        Route::post('/catalog/device-type-versions/{version}/fields', [DeviceTypeVersionController::class, 'storeField'])->middleware('can:catalog.manage');
        Route::post('/catalog/device-type-versions/{version}/validate', [DeviceTypeVersionController::class, 'validateValues'])->middleware('can:catalog.view');
        Route::patch('/catalog/field-definitions/{field}', [FieldDefinitionController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/field-definitions/{field}', [FieldDefinitionController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::patch('/catalog/field-groups/{group}', [FieldGroupController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/field-groups/{group}', [FieldGroupController::class, 'destroy'])->middleware('can:catalog.manage');
        // Modelle, Varianten, Revisionen, Herstellerdokumente
        Route::get('/catalog/models', [ModelController::class, 'index'])->middleware('can:catalog.view');
        Route::post('/catalog/models', [ModelController::class, 'store'])->middleware('can:catalog.manage');
        Route::get('/catalog/models/{model}', [ModelController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/models/{model}', [ModelController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/models/{model}', [ModelController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/models/{model}/copy', [ModelController::class, 'copy'])->middleware('can:catalog.manage');
        Route::post('/catalog/models/{model}/revisions', [ModelController::class, 'deriveRevision'])->middleware('can:catalog.manage');
        Route::post('/catalog/models/{model}/variants', [ModelController::class, 'storeVariant'])->middleware('can:catalog.manage');
        Route::patch('/catalog/model-variants/{variant}', [ModelVariantController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/model-variants/{variant}', [ModelVariantController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::get('/catalog/model-revisions/{revision}', [ModelRevisionController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/model-revisions/{revision}', [ModelRevisionController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/model-revisions/{revision}', [ModelRevisionController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/model-revisions/{revision}/approve', [ModelRevisionController::class, 'approve'])->middleware('can:catalog.manage');
        Route::post('/catalog/model-revisions/{revision}/withdraw', [ModelRevisionController::class, 'withdraw'])->middleware('can:catalog.manage');
        Route::post('/catalog/model-revisions/{revision}/documents', [ModelRevisionController::class, 'storeDocument'])->middleware('can:catalog.manage');
        Route::patch('/catalog/model-documents/{document}', [ModelDocumentController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/model-documents/{document}', [ModelDocumentController::class, 'destroy'])->middleware('can:catalog.manage');
        // Fristenregeln (Anforderungen und versionierte Regeln)
        Route::get('/catalog/deadline-requirements', [DeadlineRequirementController::class, 'index'])->middleware('can:catalog.view');
        Route::post('/catalog/deadline-requirements', [DeadlineRequirementController::class, 'store'])->middleware('can:catalog.manage');
        Route::get('/catalog/deadline-requirements/{requirement}', [DeadlineRequirementController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/deadline-requirements/{requirement}', [DeadlineRequirementController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/deadline-requirements/{requirement}', [DeadlineRequirementController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/deadline-requirements/{requirement}/copy', [DeadlineRequirementController::class, 'copy'])->middleware('can:catalog.manage');
        Route::post('/catalog/deadline-requirements/{requirement}/versions', [DeadlineRequirementController::class, 'deriveVersion'])->middleware('can:catalog.manage');
        // Versionierte Checklisten (DB-064)
        Route::get('/catalog/checklists', [ChecklistController::class, 'index'])->middleware('can:catalog.view');
        Route::post('/catalog/checklists', [ChecklistController::class, 'store'])->middleware('can:catalog.manage');
        Route::get('/catalog/checklists/{checklist}', [ChecklistController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/checklists/{checklist}', [ChecklistController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/checklists/{checklist}', [ChecklistController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/checklists/{checklist}/versions', [ChecklistController::class, 'derive'])->middleware('can:catalog.manage');
        Route::get('/catalog/checklist-versions/{checklistVersion}', [ChecklistController::class, 'version'])->middleware('can:catalog.view');
        Route::patch('/catalog/checklist-versions/{checklistVersion}', [ChecklistController::class, 'updateVersion'])->middleware('can:catalog.manage');
        Route::put('/catalog/checklist-versions/{checklistVersion}/items', [ChecklistController::class, 'setItems'])->middleware('can:catalog.manage');
        Route::delete('/catalog/checklist-versions/{checklistVersion}', [ChecklistController::class, 'destroyVersion'])->middleware('can:catalog.manage');
        Route::post('/catalog/checklist-versions/{checklistVersion}/approve', [ChecklistController::class, 'approve'])->middleware('can:catalog.manage');
        Route::post('/catalog/checklist-versions/{checklistVersion}/withdraw', [ChecklistController::class, 'withdraw'])->middleware('can:catalog.manage');
        Route::get('/catalog/deadline-rules/{rule}', [DeadlineRuleVersionController::class, 'show'])->middleware('can:catalog.view');
        Route::patch('/catalog/deadline-rules/{rule}', [DeadlineRuleVersionController::class, 'update'])->middleware('can:catalog.manage');
        Route::delete('/catalog/deadline-rules/{rule}', [DeadlineRuleVersionController::class, 'destroy'])->middleware('can:catalog.manage');
        Route::post('/catalog/deadline-rules/{rule}/approve', [DeadlineRuleVersionController::class, 'approve'])->middleware('can:catalog.manage');
        Route::post('/catalog/deadline-rules/{rule}/withdraw', [DeadlineRuleVersionController::class, 'withdraw'])->middleware('can:catalog.manage');
        // Migration von Geräten auf neue Typversionen (Probelauf, Ausführung, Bericht)
        Route::post('/catalog/device-type-versions/{version}/migrations', [TypeMigrationController::class, 'store'])->middleware('can:catalog.manage');
        Route::get('/catalog/type-migrations', [TypeMigrationController::class, 'index'])->middleware('can:catalog.view');
        Route::get('/catalog/type-migrations/{run}', [TypeMigrationController::class, 'show'])->middleware('can:catalog.view');
        Route::get('/catalog/type-migrations/{run}/export', [TypeMigrationController::class, 'export'])->middleware('can:catalog.view');
        // Standorte, Räume, Abteilungen
        Route::get('/sites', [SiteController::class, 'index'])->middleware('can:sites.view');
        Route::post('/sites', [SiteController::class, 'store'])->middleware('can:sites.manage');
        Route::get('/sites/{site}', [SiteController::class, 'show'])->middleware('can:sites.view');
        Route::patch('/sites/{site}', [SiteController::class, 'update'])->middleware('can:sites.manage');
        Route::delete('/sites/{site}', [SiteController::class, 'destroy'])->middleware('can:sites.manage');
        Route::put('/sites/{site}/responsibles', [SiteController::class, 'setResponsibles'])->middleware('can:sites.manage');
        Route::get('/sites/{site}/rooms', [SiteRoomController::class, 'index'])->middleware('can:sites.view');
        Route::post('/sites/{site}/rooms', [SiteRoomController::class, 'store'])->middleware('can:sites.manage');
        Route::patch('/rooms/{room}', [SiteRoomController::class, 'update'])->middleware('can:sites.manage');
        Route::delete('/rooms/{room}', [SiteRoomController::class, 'destroy'])->middleware('can:sites.manage');
        Route::get('/sites/{site}/departments', [DepartmentController::class, 'index'])->middleware('can:sites.view');
        Route::post('/sites/{site}/departments', [DepartmentController::class, 'store'])->middleware('can:sites.manage');
        Route::patch('/departments/{department}', [DepartmentController::class, 'update'])->middleware('can:sites.manage');
        Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->middleware('can:sites.manage');
        Route::get('/organizations', [OrganizationController::class, 'index'])->middleware('can:organizations.view');
        Route::post('/organizations', [OrganizationController::class, 'store'])->middleware('can:organizations.manage');
        Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])->middleware('can:organizations.view');
        Route::patch('/organizations/{organization}', [OrganizationController::class, 'update'])->middleware('can:organizations.manage');
        Route::delete('/organizations/{organization}', [OrganizationController::class, 'destroy'])->middleware('can:organizations.manage');
        Route::post('/organizations/{organization}/admins', [OrganizationController::class, 'inviteAdmin'])->middleware('can:users.manage');
        Route::post('/organizations/{organization}/end-contract', [OrganizationEndingController::class, 'begin'])->middleware('can:organizations.end');
        Route::post('/organizations/{organization}/cancel-end', [OrganizationEndingController::class, 'cancel'])->middleware('can:organizations.end');
        Route::get('/organizations/{organization}/erasure-check', [OrganizationEndingController::class, 'check'])->middleware('can:organizations.end');
        Route::post('/organizations/{customer}/erase', [OrganizationEndingController::class, 'erase'])->middleware('can:organizations.end');
        Route::get('/settings/retention', [RetentionSettingsController::class, 'show'])->middleware('can:settings.view');
        Route::put('/settings/retention', [RetentionSettingsController::class, 'update'])->middleware('can:settings.manage');
        Route::get('/organizations/{organization}/responsibles', [OrganizationController::class, 'responsibles'])->middleware('can:users.view');
        Route::put('/users/{user}/organizations', [ResponsibilityController::class, 'update'])->middleware('can:users.manage');
    });
});

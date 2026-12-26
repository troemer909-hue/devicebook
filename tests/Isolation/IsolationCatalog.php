<?php

namespace Tests\Isolation;

use Tests\Feature\Audit\AuditEventsApiTest;
use Tests\Feature\Auth\AuthFlowTest;
use Tests\Feature\Auth\MfaTest;
use Tests\Feature\Catalog\CatalogTest;
use Tests\Feature\Catalog\ChecklistTest;
use Tests\Feature\Catalog\DeadlineRuleTest;
use Tests\Feature\Catalog\DeviceTypeTest;
use Tests\Feature\Catalog\ModelCatalogTest;
use Tests\Feature\Catalog\TypeMigrationTest;
use Tests\Feature\Devices\DeviceQrTest;
use Tests\Feature\Devices\DeviceTest;
use Tests\Feature\Devices\HandoverTest;
use Tests\Feature\Devices\LabelTest;
use Tests\Feature\Documents\DocumentTest;
use Tests\Feature\Exports\ExportTest;
use Tests\Feature\Imports\ImportTest;
use Tests\Feature\Modules\ModuleManagementTest;
use Tests\Feature\Organizations\OrganizationListTest;
use Tests\Feature\Organizations\OrganizationManagementTest;
use Tests\Feature\Platform\SupportAccessTest;
use Tests\Feature\Platform\TenantAdministrationTest;
use Tests\Feature\Sites\SiteManagementTest;
use Tests\Feature\Users\UserManagementTest;

/**
 * Isolationsnachweis je API-Route (Konzept 19, 22.4). Jede Route unter /api/ MUSS hier stehen,
 * sonst schlägt IsolationSuiteTest fehl. Arten:
 *  - public:  keine mandantenbezogenen Daten (Begründung Pflicht)
 *  - self:    wirkt nur auf den angemeldeten Benutzer, keine Objekt-IDs in der Anfrage; Nachweis = Testmethode
 *  - probe:   Pfadparameter; IsolationSuiteTest probt automatisch mit fremdem Mandanten und fremdem Kunden
 *  - platform: Pfadparameter nur für die Plattformverwaltung; die Probe prüft, dass Mandantenbenutzer (jeder Mandant) abgewiesen werden,
 *             der Nachweis (Testmethode) zeigt das Verhalten für Plattformadministratoren
 *  - tenant:  wie probe, aber für mandantsweite Daten ohne Kundenbezug (Katalog): geprobt wird nur mit einem fremden Mandanten
 *  - list:    Liste ohne ID; Nachweis = Testmethode, die fremde Mandanten/Kunden aus der Liste ausschließt
 *
 * Neue Route → Eintrag ergänzen (und den Nachweis schreiben). Format des Schlüssels: "METHODE uri".
 */
final class IsolationCatalog
{
    /** @return array<string, array{type: string, reason?: string, test?: string}> */
    public static function entries(): array
    {
        $auth = AuthFlowTest::class;

        return [
            'GET api/v1/health' => ['type' => 'public', 'reason' => 'Betriebsstatus ohne Daten'],
            'POST api/v1/auth/login' => ['type' => 'public', 'reason' => 'Anmeldung; gleichartige Fehlermeldung, siehe Test'],
            'POST api/v1/auth/password/forgot' => ['type' => 'public', 'reason' => 'Antwort unabhängig von der Adresse'],
            'POST api/v1/auth/password/reset' => ['type' => 'public', 'reason' => 'Token-geschützt, gleichartige Fehlermeldung'],
            'POST api/v1/auth/logout' => ['type' => 'self', 'test' => $auth.'::test_logout_beendet_die_sitzung'],
            'POST api/v1/auth/password/change' => ['type' => 'self', 'test' => $auth.'::test_passwort_aendern_prueft_aktuelles_passwort_und_beendet_andere_sitzungen'],
            'POST api/v1/auth/mfa/verify' => ['type' => 'public', 'reason' => 'wirkt nur auf den Benutzer der angefangenen Anmeldung in der eigenen Sitzung; einheitliche Fehlermeldung'],
            'POST api/v1/auth/mfa/setup' => ['type' => 'self', 'test' => MfaTest::class.'::test_einrichtung_mit_bestaetigung_und_wiederherstellungscodes'],
            'POST api/v1/auth/mfa/confirm' => ['type' => 'self', 'test' => MfaTest::class.'::test_einrichtung_mit_bestaetigung_und_wiederherstellungscodes'],
            'POST api/v1/auth/mfa/recovery-codes' => ['type' => 'self', 'test' => MfaTest::class.'::test_wiederherstellungscodes_neu_erzeugen'],
            'DELETE api/v1/auth/mfa' => ['type' => 'self', 'test' => MfaTest::class.'::test_ausschalten_nur_ohne_rollenpflicht'],
            'DELETE api/v1/users/{user}/mfa' => ['type' => 'probe'],
            'GET api/v1/organizations' => ['type' => 'list', 'test' => OrganizationListTest::class.'::test_liste_enthaelt_nur_eigene_kunden_des_eigenen_mandanten'],
            'POST api/v1/organizations' => ['type' => 'self', 'test' => OrganizationManagementTest::class.'::test_kunde_anlegen_aendern_loeschen_im_eigenen_mandanten'],
            'GET api/v1/organizations/{organization}' => ['type' => 'probe'],
            'PATCH api/v1/organizations/{organization}' => ['type' => 'probe'],
            'DELETE api/v1/organizations/{organization}' => ['type' => 'probe'],
            'POST api/v1/organizations/{organization}/admins' => ['type' => 'probe'],
            'GET api/v1/organizations/{organization}/responsibles' => ['type' => 'probe'],
            'PUT api/v1/users/{user}/organizations' => ['type' => 'probe'],
            'GET api/v1/audit-events' => ['type' => 'list', 'test' => AuditEventsApiTest::class.'::test_mandanten_und_kundentrennung'],
            'GET api/v1/audit-events/export' => ['type' => 'list', 'test' => AuditEventsApiTest::class.'::test_export_ist_begrenzt_wie_die_liste_und_wird_protokolliert'],
            'GET api/v1/modules' => ['type' => 'list', 'test' => ModuleManagementTest::class.'::test_modulliste_zeigt_nur_den_eigenen_mandanten'],
            'POST api/v1/modules/enable' => ['type' => 'self', 'test' => ModuleManagementTest::class.'::test_aktivierung_wirkt_nur_im_eigenen_mandanten'],
            'POST api/v1/modules/disable' => ['type' => 'self', 'test' => ModuleManagementTest::class.'::test_aktivierung_wirkt_nur_im_eigenen_mandanten'],
            // Plattformverwaltung: Nur Plattformadministratoren; die Probe prüft, dass Mandantenbenutzer abgewiesen werden
            'GET api/v1/platform/tenants' => ['type' => 'list', 'test' => TenantAdministrationTest::class.'::test_liste_nur_fuer_plattformverwaltung_und_ohne_mandantendaten'],
            'POST api/v1/platform/tenants' => ['type' => 'self', 'test' => TenantAdministrationTest::class.'::test_anlage_erzeugt_standardeinstellungen_lizenz_und_einladung'],
            'GET api/v1/platform/tenants/{tenant}' => ['type' => 'platform', 'test' => TenantAdministrationTest::class.'::test_liste_nur_fuer_plattformverwaltung_und_ohne_mandantendaten'],
            'PATCH api/v1/platform/tenants/{tenant}' => ['type' => 'platform', 'test' => TenantAdministrationTest::class.'::test_stammdaten_aendern'],
            'POST api/v1/platform/tenants/{tenant}/suspend' => ['type' => 'platform', 'test' => TenantAdministrationTest::class.'::test_sperren_beendet_sitzungen_und_verhindert_zugriff'],
            'POST api/v1/platform/tenants/{tenant}/activate' => ['type' => 'platform', 'test' => TenantAdministrationTest::class.'::test_sperren_beendet_sitzungen_und_verhindert_zugriff'],
            'PUT api/v1/platform/tenants/{tenant}/license' => ['type' => 'platform', 'test' => TenantAdministrationTest::class.'::test_lizenz_zuweisen_und_verlaengern'],
            'POST api/v1/platform/tenants/{tenant}/license/renew' => ['type' => 'platform', 'test' => TenantAdministrationTest::class.'::test_lizenz_zuweisen_und_verlaengern'],
            'POST api/v1/platform/tenants/{tenant}/admins' => ['type' => 'platform', 'test' => TenantAdministrationTest::class.'::test_weiteren_mandantenadministrator_einladen'],
            'GET api/v1/platform/tenants/{tenant}/support-access' => ['type' => 'platform', 'test' => SupportAccessTest::class.'::test_anfrage_freigabe_zugriff_und_protokoll'],
            'POST api/v1/platform/tenants/{tenant}/support-access' => ['type' => 'platform', 'test' => SupportAccessTest::class.'::test_anfrage_freigabe_zugriff_und_protokoll'],
            'POST api/v1/platform/support-access/enter' => ['type' => 'self', 'test' => SupportAccessTest::class.'::test_ohne_freigabe_kein_zugriff'],
            'POST api/v1/platform/support-access/leave' => ['type' => 'self', 'test' => SupportAccessTest::class.'::test_anfrage_freigabe_zugriff_und_protokoll'],
            'GET api/v1/support-access' => ['type' => 'list', 'test' => SupportAccessTest::class.'::test_mandant_sieht_nur_eigene_anfragen'],
            'POST api/v1/support-access/{grant}/approve' => ['type' => 'probe'],
            'POST api/v1/support-access/{grant}/deny' => ['type' => 'probe'],
            'POST api/v1/support-access/{grant}/revoke' => ['type' => 'probe'],
            'PATCH api/v1/profile' => ['type' => 'self', 'test' => UserManagementTest::class.'::test_profil_aendern'],
            'GET api/v1/users' => ['type' => 'list', 'test' => UserManagementTest::class.'::test_liste_zeigt_nur_verwaltbare_benutzer'],
            'GET api/v1/users/roles' => ['type' => 'list', 'test' => UserManagementTest::class.'::test_vergebbare_rollen_ohne_rechteausweitung'],
            'POST api/v1/users' => ['type' => 'self', 'test' => UserManagementTest::class.'::test_einladen_mit_rolle_und_zustaendigkeit'],
            'PUT api/v1/users/{user}/role' => ['type' => 'probe'],
            'POST api/v1/users/{user}/disable' => ['type' => 'probe'],
            'POST api/v1/users/{user}/enable' => ['type' => 'probe'],
            'GET api/v1/sites' => ['type' => 'list', 'test' => SiteManagementTest::class.'::test_liste_nur_eigener_kunde_und_verantwortliche'],
            'POST api/v1/sites' => ['type' => 'self', 'test' => SiteManagementTest::class.'::test_standort_anlegen_aendern_loeschen'],
            'GET api/v1/sites/{site}' => ['type' => 'probe'],
            'PATCH api/v1/sites/{site}' => ['type' => 'probe'],
            'DELETE api/v1/sites/{site}' => ['type' => 'probe'],
            'PUT api/v1/sites/{site}/responsibles' => ['type' => 'probe'],
            'GET api/v1/sites/{site}/rooms' => ['type' => 'probe'],
            'POST api/v1/sites/{site}/rooms' => ['type' => 'probe'],
            'PATCH api/v1/rooms/{room}' => ['type' => 'probe'],
            'DELETE api/v1/rooms/{room}' => ['type' => 'probe'],
            'GET api/v1/sites/{site}/departments' => ['type' => 'probe'],
            'POST api/v1/sites/{site}/departments' => ['type' => 'probe'],
            'PATCH api/v1/departments/{department}' => ['type' => 'probe'],
            'DELETE api/v1/departments/{department}' => ['type' => 'probe'],
            'GET api/v1/catalog/manufacturers' => ['type' => 'list', 'test' => CatalogTest::class.'::test_liste_zeigt_globale_und_eigene_eintraege_aber_keine_fremden'],
            'POST api/v1/catalog/manufacturers' => ['type' => 'self', 'test' => CatalogTest::class.'::test_eintraege_anlegen_aendern_loeschen'],
            'GET api/v1/catalog/manufacturers/{manufacturer}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/manufacturers/{manufacturer}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/manufacturers/{manufacturer}' => ['type' => 'tenant'],
            'POST api/v1/catalog/manufacturers/{manufacturer}/copy' => ['type' => 'tenant'],
            'GET api/v1/catalog/brands' => ['type' => 'list', 'test' => CatalogTest::class.'::test_liste_zeigt_globale_und_eigene_eintraege_aber_keine_fremden'],
            'POST api/v1/catalog/brands' => ['type' => 'self', 'test' => CatalogTest::class.'::test_eintraege_anlegen_aendern_loeschen'],
            'GET api/v1/catalog/brands/{brand}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/brands/{brand}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/brands/{brand}' => ['type' => 'tenant'],
            'POST api/v1/catalog/brands/{brand}/copy' => ['type' => 'tenant'],
            'GET api/v1/catalog/categories' => ['type' => 'list', 'test' => CatalogTest::class.'::test_liste_zeigt_globale_und_eigene_eintraege_aber_keine_fremden'],
            'POST api/v1/catalog/categories' => ['type' => 'self', 'test' => CatalogTest::class.'::test_eintraege_anlegen_aendern_loeschen'],
            'GET api/v1/catalog/categories/{category}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/categories/{category}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/categories/{category}' => ['type' => 'tenant'],
            'POST api/v1/catalog/categories/{category}/copy' => ['type' => 'tenant'],
            'GET api/v1/catalog/device-types' => ['type' => 'list', 'test' => DeviceTypeTest::class.'::test_liste_zeigt_globale_und_eigene_typen'],
            'POST api/v1/catalog/device-types' => ['type' => 'self', 'test' => DeviceTypeTest::class.'::test_typ_anlegen_beginnt_mit_entwurf'],
            'GET api/v1/catalog/device-types/{deviceType}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/device-types/{deviceType}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/device-types/{deviceType}' => ['type' => 'tenant'],
            'POST api/v1/catalog/device-types/{deviceType}/copy' => ['type' => 'tenant'],
            'POST api/v1/catalog/device-types/{deviceType}/versions' => ['type' => 'tenant'],
            'GET api/v1/catalog/device-type-versions/{version}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/device-type-versions/{version}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/device-type-versions/{version}' => ['type' => 'tenant'],
            'POST api/v1/catalog/device-type-versions/{version}/approve' => ['type' => 'tenant'],
            'POST api/v1/catalog/device-type-versions/{version}/withdraw' => ['type' => 'tenant'],
            'POST api/v1/catalog/device-type-versions/{version}/groups' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/field-groups/{group}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/field-groups/{group}' => ['type' => 'tenant'],
            'POST api/v1/catalog/device-type-versions/{version}/fields' => ['type' => 'tenant'],
            'POST api/v1/catalog/device-type-versions/{version}/validate' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/field-definitions/{field}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/field-definitions/{field}' => ['type' => 'tenant'],
            'GET api/v1/catalog/models' => ['type' => 'list', 'test' => ModelCatalogTest::class.'::test_liste_filter_und_mandantentrennung'],
            'POST api/v1/catalog/models' => ['type' => 'self', 'test' => ModelCatalogTest::class.'::test_modell_anlegen_beginnt_mit_entwurfsrevision'],
            'GET api/v1/catalog/models/{model}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/models/{model}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/models/{model}' => ['type' => 'tenant'],
            'POST api/v1/catalog/models/{model}/copy' => ['type' => 'tenant'],
            'POST api/v1/catalog/models/{model}/revisions' => ['type' => 'tenant'],
            'POST api/v1/catalog/models/{model}/variants' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/model-variants/{variant}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/model-variants/{variant}' => ['type' => 'tenant'],
            'GET api/v1/catalog/model-revisions/{revision}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/model-revisions/{revision}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/model-revisions/{revision}' => ['type' => 'tenant'],
            'POST api/v1/catalog/model-revisions/{revision}/approve' => ['type' => 'tenant'],
            'POST api/v1/catalog/model-revisions/{revision}/withdraw' => ['type' => 'tenant'],
            'POST api/v1/catalog/model-revisions/{revision}/documents' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/model-documents/{document}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/model-documents/{document}' => ['type' => 'tenant'],
            'GET api/v1/devices' => ['type' => 'list', 'test' => DeviceTest::class.'::test_liste_nur_eigener_mandant_und_kunde'],
            'POST api/v1/devices' => ['type' => 'self', 'test' => DeviceTest::class.'::test_geraet_anlegen_referenziert_typversion_und_revision'],
            'GET api/v1/devices/{device}' => ['type' => 'probe'],
            'PATCH api/v1/devices/{device}' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/decommission' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/status' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/block' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/release' => ['type' => 'probe'],
            'GET api/v1/devices/{device}/components' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/components' => ['type' => 'probe'],
            'POST api/v1/device-components/{link}/detach' => ['type' => 'probe'],
            'POST api/v1/device-components/{link}/swap' => ['type' => 'probe'],
            'GET api/v1/devices/{device}/qr-tokens' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/qr-tokens' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/qr-tokens/reissue' => ['type' => 'probe'],
            'POST api/v1/qr-tokens/{qrToken}/deactivate' => ['type' => 'probe'],
            'POST api/v1/qr/resolve' => ['type' => 'self', 'test' => DeviceQrTest::class.'::test_fremde_deaktivierte_und_unbekannte_token_liefern_dieselbe_neutrale_antwort'],
            'POST api/v1/devices/{device}/labels' => ['type' => 'probe'],
            'GET api/v1/devices/{device}/handover' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/handover' => ['type' => 'probe'],
            'GET api/v1/device-handovers/{handover}' => ['type' => 'probe'],
            'GET api/v1/device-handovers' => ['type' => 'list', 'test' => HandoverTest::class.'::test_vorbesitzer_verliert_zugriff_und_behaelt_archivkopie'],
            'GET api/v1/devices/{device}/counter-readings' => ['type' => 'probe'],
            'GET api/v1/devices/{device}/counters' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/counter-readings' => ['type' => 'probe'],
            'GET api/v1/devices/{device}/installations' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/installations' => ['type' => 'probe'],
            'PATCH api/v1/installations/{installation}' => ['type' => 'probe'],
            'GET api/v1/devices/{device}/trainings' => ['type' => 'probe'],
            'POST api/v1/devices/{device}/trainings' => ['type' => 'probe'],
            'PATCH api/v1/trainings/{training}' => ['type' => 'probe'],
            'POST api/v1/trainings/{training}/anonymize' => ['type' => 'probe'],
            'GET api/v1/exports/{exportRun}' => ['type' => 'probe'],
            'GET api/v1/exports/{exportRun}/download' => ['type' => 'probe'],
            'GET api/v1/exports/columns' => ['type' => 'self', 'test' => ExportTest::class.'::test_spalten_enthalten_nur_sichtbare_felder_und_werte_bleiben_verborgen'],
            'POST api/v1/exports/devices' => ['type' => 'self', 'test' => ExportTest::class.'::test_nur_berechtigte_daten_werden_exportiert'],
            'GET api/v1/imports/{importRun}' => ['type' => 'probe'],
            'GET api/v1/imports/{importRun}/targets' => ['type' => 'probe'],
            'PUT api/v1/imports/{importRun}/mapping' => ['type' => 'probe'],
            'POST api/v1/imports/{importRun}/run' => ['type' => 'probe'],
            'POST api/v1/imports/{importRun}/cancel' => ['type' => 'probe'],
            'GET api/v1/imports/{importRun}/report' => ['type' => 'probe'],
            'GET api/v1/imports' => ['type' => 'list', 'test' => ImportTest::class.'::test_liste_und_vorlagen_sind_mandanten_und_kundengetrennt'],
            'GET api/v1/import-templates' => ['type' => 'list', 'test' => ImportTest::class.'::test_liste_und_vorlagen_sind_mandanten_und_kundengetrennt'],
            'POST api/v1/imports' => ['type' => 'self', 'test' => ImportTest::class.'::test_upload_erkennt_kodierung_trennzeichen_und_schlaegt_zuordnung_vor'],
            'GET api/v1/documents/{deviceDocument}' => ['type' => 'probe'],
            'PATCH api/v1/documents/{deviceDocument}' => ['type' => 'probe'],
            'GET api/v1/document-versions/{docVersion}/download' => ['type' => 'probe'],
            'GET api/v1/documents' => ['type' => 'list', 'test' => DocumentTest::class.'::test_liste_nur_dokumente_des_eigenen_geraets_und_kunden'],
            'POST api/v1/documents' => ['type' => 'self', 'test' => DocumentTest::class.'::test_upload_prueft_inhalt_nicht_endung'],
            'POST api/v1/document-versions' => ['type' => 'self', 'test' => DocumentTest::class.'::test_neue_fassung_ueberschreibt_nichts'],
            'GET api/v1/label-batches/{batch}' => ['type' => 'probe'],
            'GET api/v1/label-batches/{batch}/download' => ['type' => 'probe'],
            'GET api/v1/labels/settings' => ['type' => 'self', 'test' => LabelTest::class.'::test_einstellungen_je_mandant'],
            'PUT api/v1/labels/settings' => ['type' => 'self', 'test' => LabelTest::class.'::test_einstellungen_je_mandant'],
            'POST api/v1/labels' => ['type' => 'self', 'test' => LabelTest::class.'::test_sammelauftrag_nur_eigene_geraete_und_grenzen'],
            'GET api/v1/catalog/deadline-requirements' => ['type' => 'list', 'test' => DeadlineRuleTest::class.'::test_liste_filter_und_mandantentrennung'],
            'POST api/v1/catalog/deadline-requirements' => ['type' => 'self', 'test' => DeadlineRuleTest::class.'::test_anlegen_verlangt_quelle_und_beginnt_mit_entwurf'],
            'GET api/v1/catalog/deadline-requirements/{requirement}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/deadline-requirements/{requirement}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/deadline-requirements/{requirement}' => ['type' => 'tenant'],
            'POST api/v1/catalog/deadline-requirements/{requirement}/copy' => ['type' => 'tenant'],
            'POST api/v1/catalog/deadline-requirements/{requirement}/versions' => ['type' => 'tenant'],
            'GET api/v1/catalog/checklists' => ['type' => 'list', 'test' => ChecklistTest::class.'::test_liste_filter_und_mandantentrennung'],
            'POST api/v1/catalog/checklists' => ['type' => 'self', 'test' => ChecklistTest::class.'::test_anlegen_prueft_messwerte_und_beginnt_mit_entwurf'],
            'GET api/v1/catalog/checklists/{checklist}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/checklists/{checklist}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/checklists/{checklist}' => ['type' => 'tenant'],
            'POST api/v1/catalog/checklists/{checklist}/versions' => ['type' => 'tenant'],
            'GET api/v1/catalog/checklist-versions/{checklistVersion}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/checklist-versions/{checklistVersion}' => ['type' => 'tenant'],
            'PUT api/v1/catalog/checklist-versions/{checklistVersion}/items' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/checklist-versions/{checklistVersion}' => ['type' => 'tenant'],
            'POST api/v1/catalog/checklist-versions/{checklistVersion}/approve' => ['type' => 'tenant'],
            'POST api/v1/catalog/checklist-versions/{checklistVersion}/withdraw' => ['type' => 'tenant'],
            'GET api/v1/catalog/deadline-rules/{rule}' => ['type' => 'tenant'],
            'PATCH api/v1/catalog/deadline-rules/{rule}' => ['type' => 'tenant'],
            'DELETE api/v1/catalog/deadline-rules/{rule}' => ['type' => 'tenant'],
            'POST api/v1/catalog/deadline-rules/{rule}/approve' => ['type' => 'tenant'],
            'POST api/v1/catalog/deadline-rules/{rule}/withdraw' => ['type' => 'tenant'],
            'POST api/v1/catalog/device-type-versions/{version}/migrations' => ['type' => 'tenant'],
            'GET api/v1/catalog/type-migrations' => ['type' => 'list', 'test' => TypeMigrationTest::class.'::test_liste_und_mandantentrennung'],
            'GET api/v1/catalog/type-migrations/{run}' => ['type' => 'tenant'],
            'GET api/v1/catalog/type-migrations/{run}/export' => ['type' => 'tenant'],
            'GET api/v1/me' => ['type' => 'self', 'test' => $auth.'::test_kontext_wird_aus_dem_benutzer_abgeleitet_und_begrenzt_die_sicht'],
        ];
    }
}

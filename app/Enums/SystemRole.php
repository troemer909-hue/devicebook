<?php

namespace App\Enums;

/** Standardrollen (Konzept 16). Sie sind im Code definiert und werden in die Tabelle roles gespiegelt. */
enum SystemRole: string
{
    case SystemAdmin = 'system_admin';
    case TenantAdmin = 'tenant_admin';
    case CustomerAdmin = 'customer_admin';
    case SiteManager = 'site_manager';
    case Employee = 'employee';
    case Technician = 'technician';
    case ServiceLead = 'service_lead';
    case ExternalInspector = 'external_inspector';
    case ReadOnly = 'read_only';

    /** Nur für die Plattformverwaltung (kein Mandant). */
    public function isPlatform(): bool
    {
        return $this === self::SystemAdmin;
    }
}

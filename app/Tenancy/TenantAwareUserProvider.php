<?php

namespace App\Tenancy;

use Illuminate\Auth\EloquentUserProvider;

/**
 * Benutzer-Provider für die Anmeldung: Beim Auflösen des Benutzers gibt es noch keinen
 * Mandantenkontext (er wird erst aus dem Benutzer abgeleitet). Daher ohne Mandantenfilter laden.
 * Nur für Authentifizierung verwenden, nicht für Fachabfragen.
 */
class TenantAwareUserProvider extends EloquentUserProvider
{
    public function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)->withoutGlobalScopes();
    }
}

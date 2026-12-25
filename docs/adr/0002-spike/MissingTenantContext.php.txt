<?php

namespace App\Tenancy;

use RuntimeException;

class MissingTenantContext extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Kein Mandantenkontext gesetzt: Zugriff auf mandantengebundene Daten verweigert.');
    }
}

<?php

namespace App\Tenancy;

use RuntimeException;

/** Versuch, die Mandanten- oder Organisationsgrenze zu verletzen (Schreibzugriff). */
class TenantViolation extends RuntimeException {}

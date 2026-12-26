<?php

namespace App\Integrations\Bizzify;

/** Bizzify nicht erreichbar oder nicht konfiguriert; DeviceBook arbeitet davon unberührt weiter. */
class BizzifyUnavailable extends \RuntimeException {}

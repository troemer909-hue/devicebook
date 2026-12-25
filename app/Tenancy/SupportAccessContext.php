<?php

namespace App\Tenancy;

use App\Models\SupportAccessGrant;
use App\Models\User;

/**
 * Hält pro Anfrage fest, ob ein Plattformadministrator gerade über eine freigegebene Anfrage auf einen Mandanten
 * zugreift. Nur die Middleware setzt ihn, und nur nach Prüfung der Freigabe.
 */
class SupportAccessContext
{
    private ?SupportAccessGrant $grant = null;

    private ?string $userId = null;

    public function activate(User $user, SupportAccessGrant $grant): void
    {
        $this->grant = $grant;
        $this->userId = $user->getKey();
    }

    public function clear(): void
    {
        $this->grant = null;
        $this->userId = null;
    }

    public function activeFor(User $user): ?SupportAccessGrant
    {
        return $this->grant !== null && $this->userId === $user->getKey() ? $this->grant : null;
    }
}

<?php

namespace App\Tenancy;

use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Hält pro Anfrage/Job den Mandanten und die erlaubten Kundenorganisationen (ADR 0002).
 * Als "scoped" Singleton registriert: wird zwischen Anfragen und Queue-Jobs zurückgesetzt.
 */
class TenantContext
{
    private ?string $tenantId = null;

    /** @var string[]|null null = alle Organisationen des Mandanten */
    private ?array $organizationIds = null;

    private bool $system = false;

    /** @param  string[]|null  $organizationIds */
    public function set(string $tenantId, ?array $organizationIds = null): void
    {
        $this->tenantId = $tenantId;
        $this->organizationIds = $organizationIds;
    }

    public function clear(): void
    {
        $this->tenantId = null;
        $this->organizationIds = null;
    }

    public function tenantId(): string
    {
        return $this->tenantId ?? throw new MissingTenantContext;
    }

    /** @return string[]|null */
    public function organizationIds(): ?array
    {
        return $this->organizationIds;
    }

    public function hasTenant(): bool
    {
        return $this->tenantId !== null;
    }

    public function isSystem(): bool
    {
        return $this->system;
    }

    /**
     * Führt einen Block im Kontext eines bestimmten Mandanten aus (z. B. Plattformverwaltung, Einrichtung eines
     * Mandanten) und stellt danach den vorherigen Kontext wieder her. Nur für ausdrücklich dafür gebaute
     * Dienste; der Aufrufer ist für die Berechtigungsprüfung verantwortlich.
     *
     * @param  string[]|null  $organizationIds
     */
    public function runForTenant(string $tenantId, Closure $callback, ?array $organizationIds = null): mixed
    {
        $before = $this->snapshot();
        $wasSystem = $this->system;
        $this->system = false; // innerhalb gilt die Mandantenfilterung, auch wenn außen der Systemkontext aktiv ist
        $this->set($tenantId, $organizationIds);
        try {
            return $callback();
        } finally {
            $this->restore($before);
            $this->system = $wasSystem;
        }
    }

    /** Systemkontext für einen Block; wird immer protokolliert. */
    public function runAsSystem(string $reason, Closure $callback): mixed
    {
        $previous = $this->system;
        $this->enterSystem($reason);
        try {
            return $callback();
        } finally {
            $this->system = $previous;
        }
    }

    /** Dauerhafter Systemkontext (z. B. Konsolenbefehle, Seeder, Tests); mit leaveSystem() beenden. */
    public function enterSystem(string $reason): void
    {
        Log::info('tenancy.system_context', ['reason' => $reason]);
        $this->system = true;
    }

    public function leaveSystem(): void
    {
        $this->system = false;
    }

    /** Kontext für Hintergrundjobs: erfassen und später wiederherstellen. */
    public function snapshot(): array
    {
        return ['tenant' => $this->tenantId, 'orgs' => $this->organizationIds];
    }

    public function restore(array $snapshot): void
    {
        $this->tenantId = $snapshot['tenant'];
        $this->organizationIds = $snapshot['orgs'];
    }
}

<?php

namespace App\Audit;

use App\Models\Organization;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Einziger Schreibpfad ins Audit-Log. Werte, deren Feldname geheim klingt, werden nie gespeichert. */
class AuditLogger
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(
        AuditEventType $type,
        ?Model $subject = null,
        array $properties = [],
        ?User $actor = null,
        ?string $tenantId = null,
        ?string $organizationId = null,
    ): AuditEvent {
        $actor ??= Auth::user() instanceof User ? Auth::user() : null;
        $tenantId ??= $subject?->getAttribute('tenant_id')
            ?? $actor?->tenant_id
            ?? ($this->context->hasTenant() ? $this->context->tenantId() : null);
        $organizationId ??= $subject instanceof Organization ? $subject->getKey() : $subject?->getAttribute('organization_id');

        $request = app()->bound('request') ? request() : null;

        return AuditEvent::query()->create([
            'tenant_id' => $tenantId,
            'organization_id' => $organizationId,
            'user_id' => $actor?->getKey(),
            'actor' => $actor?->email,
            'event' => $type->value,
            'subject_type' => $subject !== null ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey() !== null ? (string) $subject->getKey() : null,
            'properties' => $properties === [] ? null : $this->redact($properties),
            'ip' => $request?->ip(),
            'user_agent' => $request !== null ? mb_substr((string) $request->userAgent(), 0, 255) : null,
        ]);
    }

    /** @param  array<mixed>  $data */
    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSecret($key)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }

    private function isSecret(string $key): bool
    {
        $key = mb_strtolower($key);
        foreach (config('audit.redact') as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }
}

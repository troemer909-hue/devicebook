<?php

namespace App\Tenancy;

use Illuminate\Database\Eloquent\Builder;

/** Schließt Umgehungen über Massenoperationen (insert, upsert, update). */
class TenantAwareBuilder extends Builder
{
    public function insert(array $values)
    {
        $rows = array_is_list($values) ? $values : [$values];
        $ctx = app(TenantContext::class);
        if (! $ctx->isSystem()) {
            foreach ($rows as &$row) {
                if (isset($row['tenant_id']) && $row['tenant_id'] !== $ctx->tenantId()) {
                    throw new TenantViolation('Fremder Mandant beim Massen-Insert.');
                }
                $row['tenant_id'] = $ctx->tenantId();
                $this->guardOrganization($row['organization_id'] ?? null);
            }
            unset($row);
        }

        return parent::insert($rows);
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        throw new TenantViolation('upsert() ist für mandantengebundene Modelle gesperrt; Datensätze einzeln speichern.');
    }

    public function update(array $values)
    {
        if (array_key_exists('tenant_id', $values) && ! app(TenantContext::class)->isSystem()) {
            throw new TenantViolation('tenant_id darf nicht geändert werden.');
        }

        return parent::update($values);
    }

    private function guardOrganization(?string $organizationId): void
    {
        // Nur Modelle mit Kundenbezug; Modelle ohne organization_id (z. B. Benutzer) haben nichts zu prüfen.
        if (! in_array(BelongsToOrganization::class, class_uses_recursive($this->getModel()), true)) {
            return;
        }
        $allowed = app(TenantContext::class)->organizationIds();
        if ($allowed !== null && ! in_array($organizationId, $allowed, true)) {
            throw new TenantViolation('Organisation nicht zugewiesen.');
        }
    }
}

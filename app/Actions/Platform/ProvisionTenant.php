<?php

namespace App\Actions\Platform;

use App\Actions\Auth\InviteUser;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\Locale;
use App\Enums\OperatingMode;
use App\Enums\OrganizationScope;
use App\Enums\OrganizationType;
use App\Models\Organization;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Modules\LicenseManager;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Legt einen Mandanten an: Stammdaten, Standardeinstellungen, bei Eigenbetrieb die Organisation „Eigener Betrieb“,
 * optional die Lizenz und die Einladung des ersten Mandantenadministrators. Standardrollen sind global und stehen
 * dem neuen Mandanten sofort zur Verfügung. Nur für die Plattformverwaltung (Aufrufer prüft platform.manage_tenants).
 */
class ProvisionTenant
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly InviteUser $invite,
        private readonly LicenseManager $licenses,
    ) {}

    /**
     * @param  array{name: string, slug?: ?string, default_locale?: ?string, country?: ?string, operating_mode?: ?string, plan?: ?string, license_starts_at?: mixed, license_expires_at?: mixed, admin_name: string, admin_email: string}  $data
     */
    public function handle(?User $actor, array $data): Tenant
    {
        $tenant = DB::transaction(function () use ($actor, $data) {
            $tenant = Tenant::create([
                'name' => trim($data['name']),
                'slug' => $this->slug($data['slug'] ?? null, $data['name']),
                'default_locale' => $data['default_locale'] ?? Locale::De->value,
                'country' => $data['country'] ?? 'DE',
                'operating_mode' => $data['operating_mode'] ?? OperatingMode::Service->value,
            ]);

            $this->context->runForTenant($tenant->id, function () use ($tenant) {
                foreach ((array) config('tenant.defaults') as $key => $value) {
                    TenantSetting::query()->create(['tenant_id' => $tenant->id, 'key' => $key, 'value' => $value]);
                }
                if ($tenant->operating_mode === OperatingMode::OwnOperation) {
                    Organization::query()->create(['tenant_id' => $tenant->id, 'name' => $tenant->name, 'type' => OrganizationType::OwnOperation]);
                }
            });
            $this->audit->record(AuditEventType::TenantCreated, $tenant, [
                'slug' => $tenant->slug, 'operating_mode' => $tenant->operating_mode->value, 'default_locale' => $tenant->default_locale->value,
            ], $actor, $tenant->id);

            return $tenant;
        });

        if (! empty($data['plan'])) {
            $this->licenses->assign(
                $actor,
                $tenant,
                $data['plan'],
                isset($data['license_starts_at']) ? Carbon::parse($data['license_starts_at']) : null,
                isset($data['license_expires_at']) ? Carbon::parse($data['license_expires_at']) : null,
            );
        }
        $this->inviteAdmin($actor, $tenant, $data['admin_name'], $data['admin_email']);

        return $tenant->refresh();
    }

    /** Lädt einen Mandantenadministrator ein (erster oder weiterer). */
    public function inviteAdmin(?User $actor, Tenant $tenant, string $name, string $email, ?Locale $locale = null): User
    {
        $role = Role::query()->where('key', 'tenant_admin')->whereNull('tenant_id')->firstOrFail();

        return $this->context->runForTenant($tenant->id, function () use ($actor, $tenant, $name, $email, $locale, $role) {
            $user = $this->invite->handle($name, $email, $locale ?? $tenant->default_locale, OrganizationScope::All);
            UserRole::query()->firstOrCreate(['user_id' => $user->id, 'role_id' => $role->id]);
            $this->audit->record(AuditEventType::RoleAssigned, $user, ['role' => 'tenant_admin', 'role_id' => $role->id, 'by' => 'platform'], $actor, $tenant->id);

            return $user;
        });
    }

    private function slug(?string $slug, string $name): string
    {
        $base = Str::slug($slug ?: $name) ?: 'mandant';
        $candidate = $base;
        while (Tenant::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.Str::lower(Str::random(4));
        }

        return $candidate;
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Actions\Platform\ChangeTenantStatus;
use App\Actions\Platform\ProvisionTenant;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\AssignLicenseRequest;
use App\Http\Requests\Platform\InviteTenantAdminRequest;
use App\Http\Requests\Platform\RenewLicenseRequest;
use App\Http\Requests\Platform\StoreTenantRequest;
use App\Http\Requests\Platform\UpdateTenantRequest;
use App\Http\Resources\TenantResource;
use App\Models\Tenant;
use App\Modules\LicenseManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

/** Mandantenverwaltung der Plattformverwaltung (DB-024). Liefert nur Verwaltungsdaten. */
class TenantController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Tenant::class);

        return TenantResource::collection(Tenant::query()->orderBy('name')->get());
    }

    public function show(Tenant $tenant): TenantResource
    {
        $this->authorize('view', $tenant);

        return new TenantResource($tenant);
    }

    public function store(StoreTenantRequest $request, ProvisionTenant $provision): JsonResponse
    {
        $this->authorize('create', Tenant::class);
        $tenant = $provision->handle($request->user(), $request->validated());

        return (new TenantResource($tenant))->response()->setStatusCode(201);
    }

    public function update(UpdateTenantRequest $request, Tenant $tenant, AuditLogger $audit): TenantResource
    {
        $this->authorize('update', $tenant);
        $tenant->update($request->validated());
        $audit->record(AuditEventType::TenantUpdated, $tenant, $request->validated(), $request->user(), $tenant->id);

        return new TenantResource($tenant);
    }

    public function suspend(Request $request, Tenant $tenant, ChangeTenantStatus $status): TenantResource
    {
        $this->authorize('update', $tenant);

        return new TenantResource($status->suspend($request->user(), $tenant));
    }

    public function activate(Request $request, Tenant $tenant, ChangeTenantStatus $status): TenantResource
    {
        $this->authorize('update', $tenant);

        return new TenantResource($status->activate($request->user(), $tenant));
    }

    public function assignLicense(AssignLicenseRequest $request, Tenant $tenant, LicenseManager $licenses): TenantResource
    {
        $this->authorize('update', $tenant);
        $v = $request->validated();
        $licenses->assign(
            $request->user(),
            $tenant,
            $v['plan'],
            isset($v['starts_at']) ? Carbon::parse($v['starts_at']) : null,
            isset($v['expires_at']) ? Carbon::parse($v['expires_at']) : null,
            $v['features'] ?? null,
        );

        return new TenantResource($tenant->refresh());
    }

    public function renewLicense(RenewLicenseRequest $request, Tenant $tenant, LicenseManager $licenses): TenantResource
    {
        $this->authorize('update', $tenant);
        $expires = $request->validated('expires_at');
        $licenses->renew($request->user(), $tenant, $expires === null ? null : Carbon::parse($expires));

        return new TenantResource($tenant->refresh());
    }

    public function inviteAdmin(InviteTenantAdminRequest $request, Tenant $tenant, ProvisionTenant $provision): JsonResponse
    {
        $this->authorize('update', $tenant);
        $v = $request->validated();
        $provision->inviteAdmin($request->user(), $tenant, $v['name'], $v['email'], isset($v['locale']) ? Locale::from($v['locale']) : null);

        return response()->json(['message' => __('tenants.created')], 202);
    }
}

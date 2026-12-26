<?php

namespace App\Http\Controllers\Api\V1;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Retention\RetentionSettingsRequest;
use App\Models\TenantSetting;
use App\Retention\RetentionPolicy;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/** Aufbewahrungsfristen des Mandanten (DB-101): anzeigen und innerhalb der Grenzen ändern; Änderungen stehen im Änderungsprotokoll. */
class RetentionSettingsController extends Controller
{
    public function show(RetentionPolicy $policy): JsonResponse
    {
        return response()->json(['data' => $policy->forCurrentTenant()]);
    }

    public function update(RetentionSettingsRequest $request, RetentionPolicy $policy, TenantContext $context, AuditLogger $audit): JsonResponse
    {
        $clean = $policy->validate($request->validated('retention'));
        $current = (array) (TenantSetting::query()->where('key', 'retention')->value('value') ?? []);
        $new = array_merge($current, $clean);
        TenantSetting::query()->updateOrCreate(['tenant_id' => $context->tenantId(), 'key' => 'retention'], ['value' => $new]);
        $audit->record(AuditEventType::RetentionConfigured, null, ['changed' => array_keys($clean)], $request->user(), $context->tenantId());

        return response()->json(['data' => $policy->merge($new)]);
    }
}

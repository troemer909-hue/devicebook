<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Retention\EndContractRequest;
use App\Http\Requests\Retention\EraseRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Retention\OrganizationEnding;
use Illuminate\Http\JsonResponse;

/** Vertragsende und Löschung eines Kunden (DB-101); die Regeln stehen in OrganizationEnding. Recht `organizations.end`. */
class OrganizationEndingController extends Controller
{
    public function begin(EndContractRequest $request, Organization $organization, OrganizationEnding $ending): JsonResponse
    {
        $this->authorize('view', $organization);

        return response()->json(['data' => new OrganizationResource($ending->begin($request->user(), $organization, $request->validated('grace_days')))]);
    }

    public function cancel(Organization $organization, OrganizationEnding $ending): JsonResponse
    {
        $this->authorize('view', $organization);

        return response()->json(['data' => new OrganizationResource($ending->cancel(request()->user(), $organization))]);
    }

    public function check(Organization $organization, OrganizationEnding $ending): JsonResponse
    {
        $this->authorize('view', $organization);
        $blockers = $ending->blockers($organization);

        return response()->json(['data' => [
            'ended_at' => $organization->ended_at?->toIso8601String(), 'erase_after' => $organization->erase_after?->toIso8601String(),
            'blockers' => collect($blockers)->map(fn (int $n, string $k) => ['reason' => $k, 'label' => __("retention.blockers.$k"), 'count' => $n])->values(),
            'can_erase' => $organization->ended_at !== null && $organization->erase_after !== null && $organization->erase_after->isPast() && $blockers === [],
        ]]);
    }

    public function erase(EraseRequest $request, Organization $customer, OrganizationEnding $ending): JsonResponse
    {
        $this->authorize('view', $customer);

        return response()->json(['data' => $ending->erase($request->user(), $customer, $request->validated('confirm_name'))]);
    }
}

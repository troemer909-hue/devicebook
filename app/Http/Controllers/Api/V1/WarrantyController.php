<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Warranty\WarrantyClaimDecisionRequest;
use App\Http\Requests\Warranty\WarrantyClaimRequest;
use App\Http\Requests\Warranty\WarrantyExtensionRequest;
use App\Http\Requests\Warranty\WarrantyRequest;
use App\Http\Requests\Warranty\WarrantyUpdateRequest;
use App\Http\Resources\WarrantyResource;
use App\Models\Device;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Warranty\WarrantyManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Garantien (DB-086): dünner Controller, die Regeln stehen im WarrantyManager. */
class WarrantyController extends Controller
{
    /** Übersicht über alle sichtbaren Garantien; Filter: Gerät, Status (ok|soon|overdue). */
    public function index(Request $request, WarrantyManager $warranties): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Warranty::class);
        $q = Warranty::query()->whereIn('device_id', Device::query()->visibleTo($request->user())->select('devices.id'))->with('extensions')->orderBy('ends_on')->orderBy('id');
        if ($request->filled('device_id')) {
            $q->where('device_id', $request->query('device_id'));
        }
        $rows = $q->limit(500)->get();
        $names = Device::query()->whereIn('id', $rows->pluck('device_id'))->pluck('name', 'id');
        $rows->each(fn (Warranty $w) => $w->setAttribute('device_name', $names[$w->device_id] ?? null));
        if ($request->filled('status')) {
            $want = (array) $request->query('status');
            $rows = $rows->filter(fn (Warranty $w) => in_array($warranties->status($w)['status'], $want, true))->values();
        }

        return WarrantyResource::collection($rows);
    }

    public function forDevice(Device $device): AnonymousResourceCollection
    {
        $this->authorize('view', $device);
        $this->authorize('viewAny', Warranty::class);

        return WarrantyResource::collection(Warranty::query()->where('device_id', $device->id)->with('extensions')->orderBy('ends_on')->get());
    }

    public function store(WarrantyRequest $request, Device $device, WarrantyManager $warranties): JsonResponse
    {
        $this->authorize('view', $device);
        $this->authorize('create', Warranty::class);

        return (new WarrantyResource($warranties->create($request->user(), $device, $request->validated())->load('extensions')))->response()->setStatusCode(201);
    }

    public function show(Warranty $warranty): WarrantyResource
    {
        $this->authorize('view', $warranty);

        return (new WarrantyResource($warranty->load(['extensions', 'claims'])))->withDetail();
    }

    public function update(WarrantyUpdateRequest $request, Warranty $warranty, WarrantyManager $warranties): WarrantyResource
    {
        $this->authorize('update', $warranty);

        return new WarrantyResource($warranties->update($request->user(), $warranty, $request->validated()));
    }

    public function extend(WarrantyExtensionRequest $request, Warranty $warranty, WarrantyManager $warranties): WarrantyResource
    {
        $this->authorize('update', $warranty);

        return (new WarrantyResource($warranties->extend($request->user(), $warranty, $request->validated('new_ends_on'), $request->validated('reason'))->load('claims')))->withDetail();
    }

    public function addClaim(WarrantyClaimRequest $request, Warranty $warranty, WarrantyManager $warranties): JsonResponse
    {
        $this->authorize('update', $warranty);
        $c = $warranties->addClaim($request->user(), $warranty, $request->validated());

        return response()->json(['data' => ['id' => $c->id, 'status' => $c->status, 'reported_on' => $c->reported_on->toDateString(), 'description' => $c->description, 'claim_notice' => __('warranty.claim_notice')]], 201);
    }

    public function decideClaim(WarrantyClaimDecisionRequest $request, WarrantyClaim $warrantyClaim, WarrantyManager $warranties): JsonResponse
    {
        $this->authorize('update', $warrantyClaim);
        $c = $warranties->decideClaim($request->user(), $warrantyClaim, $request->validated('status'), $request->validated('decision_note'), $request->validated('decided_on'));

        return response()->json(['data' => ['id' => $c->id, 'status' => $c->status, 'decision_note' => $c->decision_note, 'decided_on' => $c->decided_on?->toDateString()]]);
    }
}

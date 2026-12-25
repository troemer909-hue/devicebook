<?php

namespace App\Http\Controllers\Api\V1;

use App\Handover\HandoverManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Handover\HandoverRequest;
use App\Http\Resources\DeviceHandoverResource;
use App\Models\Device;
use App\Models\DeviceHandover;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DeviceHandoverController extends Controller
{
    public function preview(Device $device, HandoverManager $handover): JsonResponse
    {
        $this->authorize('handover', $device);

        return response()->json(['data' => $handover->preview($device)]);
    }

    public function store(HandoverRequest $request, Device $device, HandoverManager $handover): JsonResponse
    {
        $this->authorize('handover', $device);
        [$record, $token] = $handover->handOver($request->user(), $device, $request->validated());

        return (new DeviceHandoverResource($record))->additional(['qr_token' => $token])->response()->setStatusCode(201);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', DeviceHandover::class);
        $query = DeviceHandover::query()->with('target')->orderByDesc('handover_date')->orderByDesc('created_at');
        if ($request->filled('device_id')) {
            $query->where('device_id', $request->query('device_id'));
        }

        return DeviceHandoverResource::collection($query->limit(200)->get());
    }

    public function show(DeviceHandover $handover): DeviceHandoverResource
    {
        $this->authorize('view', $handover);

        return (new DeviceHandoverResource($handover->load('target')))->additional(['with_archive' => true]);
    }
}

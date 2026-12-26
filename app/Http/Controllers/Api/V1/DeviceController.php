<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Devices\DeviceManager;
use App\Actions\Devices\DeviceSearch;
use App\Actions\Devices\DeviceStatusManager;
use App\Enums\OperatingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Devices\DecommissionRequest;
use App\Http\Requests\Devices\DeviceRequest;
use App\Http\Requests\Devices\DeviceStatusRequest;
use App\Http\Requests\Devices\ReasonRequest;
use App\Http\Resources\DeviceResource;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DeviceController extends Controller
{
    public function index(Request $request, DeviceSearch $search): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Device::class);

        return DeviceResource::collection($search->paginate($request->user(), $request->query()));
    }

    public function show(Device $device): DeviceResource
    {
        $this->authorize('view', $device);

        return new DeviceResource($device->load(['site', 'organization', 'type', 'manufacturer', 'model', 'assignments', 'statusEvents']));
    }

    public function store(DeviceRequest $request, DeviceManager $devices): JsonResponse
    {
        $this->authorize('create', Device::class);
        $device = $devices->create($request->user(), $request->validated());

        return (new DeviceResource($device->load(['site', 'organization', 'type', 'manufacturer', 'model'])))->response()->setStatusCode(201);
    }

    public function update(DeviceRequest $request, Device $device, DeviceManager $devices): DeviceResource
    {
        $this->authorize('update', $device);

        return new DeviceResource($devices->update($request->user(), $device, $request->validated())->load(['site', 'organization', 'type', 'manufacturer', 'model']));
    }

    public function decommission(DecommissionRequest $request, Device $device, DeviceManager $devices): DeviceResource
    {
        $this->authorize('decommission', $device);

        return new DeviceResource($devices->decommission($request->user(), $device, $request->validated('date'), $request->validated('reason')));
    }

    public function setStatus(DeviceStatusRequest $request, Device $device, DeviceStatusManager $statuses): DeviceResource
    {
        $this->authorize('update', $device);

        return $this->full($statuses->set($request->user(), $device, OperatingStatus::from($request->validated('status')), $request->validated('reason')));
    }

    public function block(ReasonRequest $request, Device $device, DeviceStatusManager $statuses): DeviceResource
    {
        $this->authorize('update', $device);

        return $this->full($statuses->block($request->user(), $device, $request->validated('reason')));
    }

    public function release(ReasonRequest $request, Device $device, DeviceStatusManager $statuses): DeviceResource
    {
        $this->authorize('release', $device);

        return $this->full($statuses->release($request->user(), $device, $request->validated('reason'), $request->validated('inspection_task_id')));
    }

    private function full(Device $device): DeviceResource
    {
        return new DeviceResource($device->load(['site', 'organization', 'type', 'manufacturer', 'model', 'statusEvents']));
    }
}

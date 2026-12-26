<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Maintenance\InspectionAmendRequest;
use App\Http\Requests\Maintenance\InspectionCompleteRequest;
use App\Http\Requests\Maintenance\MaintenancePlanRequest;
use App\Http\Resources\FindingResource;
use App\Http\Resources\MaintenancePlanResource;
use App\Http\Resources\MaintenanceTaskResource;
use App\Http\Resources\ResultVersionResource;
use App\Maintenance\MaintenanceManager;
use App\Models\Device;
use App\Models\Finding;
use App\Models\InspectionType;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\ResultVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Prüfungen: gleiche Grundlage wie die Wartung (Plan, Aufgabe, Fälligkeit), aber eigene Prüffrist, Prüfarten, Mängel und unveränderliche Ergebnisfassungen. */
class InspectionController extends Controller
{
    public function types(): JsonResponse
    {
        $this->authorize('viewAny', MaintenanceTask::class);

        return response()->json(['data' => InspectionType::query()->orderBy('name')->get(['id', 'name', 'description'])]);
    }

    public function storeType(Request $request): JsonResponse
    {
        $this->authorize('create', MaintenancePlan::class);
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:1000']]);
        if (InspectionType::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($data['name'])])->exists()) {
            abort(422, __('maintenance.inspection_type_taken'));
        }
        $type = InspectionType::query()->create($data);

        return response()->json(['data' => ['id' => $type->id, 'name' => $type->name, 'description' => $type->description]], 201);
    }

    public function plans(Device $device): AnonymousResourceCollection
    {
        $this->authorize('view', $device);

        return MaintenancePlanResource::collection(MaintenancePlan::query()->where('device_id', $device->id)->where('kind', 'inspection')->with(['device', 'requirement'])->get());
    }

    public function storePlan(MaintenancePlanRequest $request, Device $device, MaintenanceManager $maintenance): JsonResponse
    {
        $this->authorize('update', $device);
        $this->authorize('create', MaintenancePlan::class);

        return (new MaintenancePlanResource($maintenance->createPlan($request->user(), $device, $request->validated() + $request->only('inspection_type_id'), 'inspection')))->response()->setStatusCode(201);
    }

    public function tasks(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', MaintenanceTask::class);
        $q = MaintenanceTask::query()->where('kind', 'inspection')->whereIn('device_id', Device::query()->visibleTo($request->user())->select('devices.id'))->orderByRaw('due_on IS NULL')->orderBy('due_on');
        foreach (['status', 'device_id', 'inspection_type_id', 'result'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }

        return MaintenanceTaskResource::collection($q->limit(500)->get());
    }

    public function complete(InspectionCompleteRequest $request, MaintenanceTask $inspectionTask, MaintenanceManager $maintenance): MaintenanceTaskResource
    {
        $this->authorize('complete', $inspectionTask);
        abort_unless($inspectionTask->kind === 'inspection', 404);

        return new MaintenanceTaskResource($maintenance->complete($request->user(), $inspectionTask, $request->validated()));
    }

    public function versions(MaintenanceTask $inspectionTask): AnonymousResourceCollection
    {
        $this->authorize('view', $inspectionTask);
        abort_unless($inspectionTask->kind === 'inspection', 404);

        return ResultVersionResource::collection(ResultVersion::query()->where('maintenance_task_id', $inspectionTask->id)->orderBy('version')->get());
    }

    public function amend(InspectionAmendRequest $request, MaintenanceTask $reviewedTask, MaintenanceManager $maintenance): JsonResponse
    {
        $this->authorize('complete', $reviewedTask);
        abort_unless($reviewedTask->kind === 'inspection', 404);

        return (new ResultVersionResource($maintenance->amend($request->user(), $reviewedTask, $request->validated())))->response()->setStatusCode(201);
    }

    public function findings(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', MaintenanceTask::class);
        $q = Finding::query()->whereIn('device_id', Device::query()->visibleTo($request->user())->select('devices.id'))->orderByDesc('created_at');
        foreach (['status', 'device_id', 'severity'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }

        return FindingResource::collection($q->limit(500)->get());
    }

    public function resolveFinding(Request $request, Finding $finding, MaintenanceManager $maintenance): FindingResource
    {
        $this->authorize('update', $finding);
        $data = $request->validate(['resolved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'resolution' => ['nullable', 'string', 'max:2000']]);

        return new FindingResource($maintenance->resolveFinding($request->user(), $finding, $data));
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Dashboard\DashboardService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\DashboardRequest;
use App\Models\Device;
use Illuminate\Http\JsonResponse;

/** Dashboard (DB-077). Reine Lesezugriffe über den DashboardService; Sichtbarkeit wie bei der Geräteliste (Mandant, Organisation, Standort). */
class DashboardController extends Controller
{
    public function summary(DashboardRequest $request, DashboardService $dashboard): JsonResponse
    {
        $this->authorize('viewAny', Device::class);

        return response()->json(['data' => $dashboard->summary($request->user(), $request->filters())]);
    }

    public function deadlines(DashboardRequest $request, DashboardService $dashboard): JsonResponse
    {
        $this->authorize('viewAny', Device::class);

        return response()->json(['data' => $dashboard->deadlineList($request->user(), $request->filters(), $request->validated('deadline_status'), (int) ($request->validated('limit') ?? 20))]);
    }

    public function appointments(DashboardRequest $request, DashboardService $dashboard): JsonResponse
    {
        $this->authorize('viewAny', Device::class);
        // Techniker sehen standardmäßig nur ihre eigenen Termine; Leitung kann mit mine=1 einschränken
        $mine = $request->boolean('mine') || ! $request->user()->hasPermission('maintenance.manage');

        return response()->json(['data' => $dashboard->appointmentList($request->user(), $request->filters(), $mine && $request->user()->hasPermission('content.view_internal'), (int) ($request->validated('limit') ?? 20))]);
    }

    public function devices(DashboardRequest $request, DashboardService $dashboard): JsonResponse
    {
        $this->authorize('viewAny', Device::class);

        return response()->json(['data' => $dashboard->deviceList($request->user(), $request->filters(), $request->validated('status') ?? 'blocked', (int) ($request->validated('limit') ?? 20))]);
    }
}

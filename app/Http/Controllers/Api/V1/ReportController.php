<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ReportRequest;
use App\Http\Resources\ReportResource;
use App\Models\Device;
use App\Models\Report;
use App\Reports\ReportManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

/** PDF-Protokolle (DB-073). Das PDF selbst wird über das Dokumentenzentrum ausgeliefert (Scan, Berechtigung, Abrufprotokoll). */
class ReportController extends Controller
{
    public function index(Device $device): AnonymousResourceCollection
    {
        $this->authorize('view', $device);
        $this->authorize('viewAny', Report::class);

        return ReportResource::collection(Report::query()->where('device_id', $device->id)->orderByDesc('created_at')->limit(200)->get());
    }

    public function store(ReportRequest $request, ReportManager $reports, Device $device): JsonResponse
    {
        $this->authorize('view', $device);
        $this->authorize('create', Report::class);
        $type = $request->validated('report_type');
        $subjectId = $request->validated('subject_id') ?? ($type === 'device_sheet' ? $device->id : null);
        if ($subjectId === null) {
            throw ValidationException::withMessages(['subject_id' => __('reports.subject_unknown')]);
        }
        $report = $reports->request($request->user(), $type, $subjectId, $request->validated('locale') ?? $request->user()->locale->value, $request->validated('visibility') ?? 'internal');
        if ($report->device_id !== $device->id) {
            throw ValidationException::withMessages(['subject_id' => __('reports.subject_unknown')]);
        }

        return (new ReportResource($report))->response()->setStatusCode($report->wasRecentlyCreated ? 202 : 200);
    }

    public function show(Report $report): ReportResource
    {
        $this->authorize('view', $report);

        return new ReportResource($report);
    }
}

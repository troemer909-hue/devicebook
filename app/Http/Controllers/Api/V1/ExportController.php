<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\DeviceColumns;
use App\Exports\ExportManager;
use App\Exports\ReportCenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Exports\ExportRequest;
use App\Http\Requests\Exports\ReportCenterRequest;
use App\Http\Resources\ExportRunResource;
use App\Models\ExportRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /** Wählbare Spalten (feste und die für den Benutzer sichtbaren dynamischen Felder) mit Überschriften. */
    public function columns(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ExportRun::class);
        $keys = DeviceColumns::available($request->user());

        return response()->json(['data' => collect(DeviceColumns::headers($keys))->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'field' => str_starts_with($key, 'field:')])->values()]);
    }

    public function storeDevices(ExportRequest $request, ExportManager $exports): JsonResponse
    {
        $this->authorize('create', ExportRun::class);
        $run = $exports->start($request->user(), (array) $request->validated('columns'), (array) ($request->validated('filters') ?? []));

        return (new ExportRunResource($run))->response()->setStatusCode(202);
    }

    /** Verlauf der eigenen Aufträge (Serviceleitung: alle des Mandanten); ein fehlgeschlagener Auftrag bleibt mit Fehlermeldung sichtbar. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ExportRun::class);
        $q = ExportRun::query()->orderByDesc('created_at')->orderByDesc('id')->limit(50);
        if (! $request->user()->hasPermission('devices.release')) {
            $q->where('created_by', $request->user()->id);
        }

        return ExportRunResource::collection($q->get());
    }

    public function storeReport(ReportCenterRequest $request, ReportCenter $center): JsonResponse
    {
        $this->authorize('create', ExportRun::class);
        $run = $center->start($request->user(), $request->validated('type'), $request->safe()->except('type'));

        return (new ExportRunResource($run))->response()->setStatusCode(202);
    }

    public function show(ExportRun $exportRun): ExportRunResource
    {
        $this->authorize('view', $exportRun);

        return new ExportRunResource($exportRun);
    }

    public function download(Request $request, ExportRun $exportRun, ExportManager $exports): StreamedResponse
    {
        $this->authorize('view', $exportRun);
        $path = $exports->download($request->user(), $exportRun);

        $zip = str_ends_with($path, '.zip');

        return Storage::disk('local')->download($path, ($exportRun->kind === 'devices' ? 'geraete' : $exportRun->kind).'-'.substr($exportRun->id, 0, 8).($zip ? '.zip' : '.csv'), ['Content-Type' => $zip ? 'application/zip' : 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}

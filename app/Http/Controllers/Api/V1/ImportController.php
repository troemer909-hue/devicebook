<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Imports\ImportMappingRequest;
use App\Http\Requests\Imports\ImportRunRequest;
use App\Http\Requests\Imports\ImportUploadRequest;
use App\Http\Resources\ImportRunResource;
use App\Imports\ImportManager;
use App\Imports\ImportTargets;
use App\Models\DeviceType;
use App\Models\ImportRun;
use App\Models\ImportTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ImportRun::class);

        return ImportRunResource::collection(ImportRun::query()->orderByDesc('created_at')->limit(50)->get());
    }

    public function store(ImportUploadRequest $request, ImportManager $imports): JsonResponse
    {
        $this->authorize('create', ImportRun::class);
        $run = $imports->upload($request->user(), $request->file('file'), $request->validated('organization_id'), $request->validated('device_type_id'));

        return (new ImportRunResource($run))->response()->setStatusCode(201);
    }

    public function show(ImportRun $importRun): ImportRunResource
    {
        $this->authorize('view', $importRun);

        return new ImportRunResource($importRun);
    }

    /** Zielfelder des Imports (feste Stammdaten und die Felder des Gerätetyps) für die Zuordnung. */
    public function targets(ImportRun $importRun): JsonResponse
    {
        $this->authorize('view', $importRun);
        $version = ImportTargets::version(DeviceType::query()->findOrFail($importRun->device_type_id));
        $fields = $version ? ImportTargets::fields($version) : [];

        return response()->json(['data' => [
            ...array_map(fn ($k) => ['key' => $k, 'field' => false, 'required' => $k === 'name'], ImportTargets::CORE),
            ...array_map(fn ($f) => ['key' => 'field:'.$f->key, 'field' => true, 'label' => $f->label, 'type' => $f->type->value, 'required' => (bool) $f->required], $fields),
        ]]);
    }

    public function mapping(ImportMappingRequest $request, ImportRun $importRun, ImportManager $imports): ImportRunResource
    {
        $this->authorize('update', $importRun);
        if ($request->filled('template_id')) {
            $template = ImportTemplate::query()->findOrFail($request->validated('template_id'));

            return new ImportRunResource($imports->applyTemplate($importRun, $template));
        }

        return new ImportRunResource($imports->saveMapping($request->user(), $importRun, (array) $request->validated('mapping'), $request->validated('save_as')));
    }

    public function run(ImportRunRequest $request, ImportRun $importRun, ImportManager $imports): JsonResponse
    {
        $this->authorize('update', $importRun);

        return (new ImportRunResource($imports->start($request->user(), $importRun, (bool) $request->validated('dry_run'))))->response()->setStatusCode(202);
    }

    public function cancel(ImportRun $importRun, ImportManager $imports): ImportRunResource
    {
        $this->authorize('update', $importRun);

        return new ImportRunResource($imports->cancel($importRun));
    }

    public function report(ImportRun $importRun, ImportManager $imports): StreamedResponse
    {
        $this->authorize('view', $importRun);
        $path = $imports->report(request()->user(), $importRun);

        return Storage::disk('local')->download($path, 'import-fehler-'.substr($importRun->id, 0, 8).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function templates(): JsonResponse
    {
        $this->authorize('viewAny', ImportTemplate::class);

        return response()->json(['data' => ImportTemplate::query()->orderBy('name')->get(['id', 'name', 'mapping'])]);
    }
}

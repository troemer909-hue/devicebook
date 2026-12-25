<?php

namespace App\Http\Controllers\Api\V1;

use App\Catalog\Migration\TypeMigrator;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\TypeMigrationRequest;
use App\Http\Resources\TypeMigrationRunResource;
use App\Models\DeviceTypeVersion;
use App\Models\TypeMigrationRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TypeMigrationController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', TypeMigrationRun::class);

        return TypeMigrationRunResource::collection(TypeMigrationRun::query()->latest()->limit(50)->get());
    }

    public function store(TypeMigrationRequest $request, DeviceTypeVersion $version, TypeMigrator $migrator): JsonResponse
    {
        $this->authorize('view', $version);
        $this->authorize('create', TypeMigrationRun::class);
        $run = $migrator->start($version, $request->validated('mode'), $request->validated('device_ids'), $request->user());

        return (new TypeMigrationRunResource($run))->response()->setStatusCode(202);
    }

    public function show(TypeMigrationRun $run): TypeMigrationRunResource
    {
        $this->authorize('view', $run);

        return new TypeMigrationRunResource($run);
    }

    /** Bericht als CSV (maschinenlesbar, Semikolon-getrennt für Tabellenprogramme im DACH-Raum). */
    public function export(TypeMigrationRun $run): StreamedResponse
    {
        $this->authorize('view', $run);

        return response()->streamDownload(function () use ($run) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['device_id', 'from_version_id', 'result', 'incomplete', 'missing_required', 'archived_fields'], ';');
            foreach ($run->report ?? [] as $r) {
                fputcsv($out, [
                    $r['device_id'], $r['from_version_id'], $r['result'], $r['incomplete'] ? 'yes' : 'no', implode(',', $r['missing_required']),
                    implode(',', array_map(fn ($a) => $a['key'].':'.$a['reason'], $r['archived'])),
                ], ';');
            }
            fclose($out);
        }, 'typmigration-'.$run->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

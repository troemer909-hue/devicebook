<?php

namespace App\Http\Controllers\Api\V1;

use App\Documents\DocumentManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\DocumentStoreRequest;
use App\Http\Requests\Documents\DocumentUpdateRequest;
use App\Http\Requests\Documents\DocumentVersionRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Device;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DocumentVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    /** Dokumente eines Geräts (Sichtbarkeit und Kundenzuordnung wirken über die Scopes und die Policy). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['device_id' => ['required', 'uuid']]);
        $device = Device::query()->findOrFail($request->query('device_id'));
        $this->authorize('view', $device);
        $ids = DocumentLink::query()->where('linkable_type', 'device')->where('linkable_id', $device->id)->pluck('document_id');

        return DocumentResource::collection(Document::query()->with('versions')->whereIn('id', $ids)->orderByDesc('created_at')->get());
    }

    public function store(DocumentStoreRequest $request, DocumentManager $documents): JsonResponse
    {
        $device = Device::query()->findOrFail($request->validated('device_id'));
        $this->authorize('view', $device);
        $version = $documents->create($request->user(), $device, $request->file('file'), $request->safe()->except(['file', 'device_id']));

        return $this->created($version->document()->with('versions')->first());
    }

    public function show(Document $deviceDocument): DocumentResource
    {
        $this->authorize('view', $deviceDocument);

        return new DocumentResource($deviceDocument->load('versions'));
    }

    public function update(DocumentUpdateRequest $request, Document $deviceDocument, DocumentManager $documents): DocumentResource
    {
        $this->authorize('update', $deviceDocument);

        return new DocumentResource($documents->update($request->user(), $deviceDocument, $request->validated())->load('versions'));
    }

    public function storeVersion(DocumentVersionRequest $request, DocumentManager $documents): JsonResponse
    {
        $document = Document::query()->findOrFail($request->validated('document_id'));
        $this->authorize('update', $document);
        $documents->addVersion($request->user(), $document, $request->file('file'), $request->validated('note'));

        return $this->created($document->refresh()->load('versions'));
    }

    /** Einziger Weg zur Datei: berechtigter Abruf mit Protokoll; die Datei liegt nie unter einer öffentlichen Adresse. */
    public function download(Request $request, DocumentVersion $docVersion, DocumentManager $documents): StreamedResponse
    {
        $document = $docVersion->document()->first() ?? abort(404);
        $this->authorize('view', $document);
        $file = $documents->download($request->user(), $docVersion, $request->boolean('inline'));

        return Storage::disk('local')->response($file['path'], $file['name'], [
            'Content-Type' => $file['mime'], 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], $file['inline'] ? 'inline' : 'attachment');
    }

    private function created(Document $document): JsonResponse
    {
        return (new DocumentResource($document))->response()->setStatusCode(201);
    }
}

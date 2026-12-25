<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Actions\Catalog\CatalogManager;
use App\Http\Requests\Catalog\CatalogRequest;
use App\Http\Resources\CatalogEntryResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Gemeinsame Abläufe der Katalogcontroller; die Fachlogik liegt in CatalogManager. */
trait HandlesCatalog
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    protected function listEntries(Request $request, CatalogManager $catalog): AnonymousResourceCollection
    {
        $this->authorize('viewAny', $this->model());
        $query = $catalog->visible($this->model())->orderBy('name');
        foreach (['manufacturer_id', 'parent_id'] as $filter) {
            if ($request->filled($filter) && (new ($this->model()))->isFillable($filter)) {
                $query->where($filter, $request->query($filter));
            }
        }

        return CatalogEntryResource::collection($query->get());
    }

    protected function showEntry(Model $entry): CatalogEntryResource
    {
        $this->authorize('view', $entry);

        return new CatalogEntryResource($entry);
    }

    protected function storeEntry(CatalogRequest $request, CatalogManager $catalog): JsonResponse
    {
        $this->authorize('create', $this->model());

        return (new CatalogEntryResource($catalog->create($this->model(), $request->validated())))->response()->setStatusCode(201);
    }

    protected function updateEntry(CatalogRequest $request, Model $entry, CatalogManager $catalog): CatalogEntryResource
    {
        $this->authorize('update', $entry);

        return new CatalogEntryResource($catalog->update($entry, $request->validated()));
    }

    protected function destroyEntry(Model $entry, CatalogManager $catalog): Response
    {
        $this->authorize('delete', $entry);
        $catalog->delete($entry);

        return response()->noContent();
    }

    protected function copyEntry(Model $entry, CatalogManager $catalog): JsonResponse
    {
        $this->authorize('copy', $entry);

        return (new CatalogEntryResource($catalog->copy($entry)))->response()->setStatusCode(201);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CatalogManager;
use App\Http\Controllers\Api\V1\Concerns\HandlesCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogRequest;
use App\Http\Resources\CatalogEntryResource;
use App\Models\Manufacturer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ManufacturerController extends Controller
{
    use HandlesCatalog;

    protected function model(): string
    {
        return Manufacturer::class;
    }

    public function index(Request $request, CatalogManager $catalog): AnonymousResourceCollection
    {
        return $this->listEntries($request, $catalog);
    }

    public function show(Manufacturer $manufacturer): CatalogEntryResource
    {
        return $this->showEntry($manufacturer);
    }

    public function store(CatalogRequest $request, CatalogManager $catalog): JsonResponse
    {
        return $this->storeEntry($request, $catalog);
    }

    public function update(CatalogRequest $request, Manufacturer $manufacturer, CatalogManager $catalog): CatalogEntryResource
    {
        return $this->updateEntry($request, $manufacturer, $catalog);
    }

    public function destroy(Manufacturer $manufacturer, CatalogManager $catalog): Response
    {
        return $this->destroyEntry($manufacturer, $catalog);
    }

    public function copy(Manufacturer $manufacturer, CatalogManager $catalog): JsonResponse
    {
        return $this->copyEntry($manufacturer, $catalog);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CatalogManager;
use App\Http\Controllers\Api\V1\Concerns\HandlesCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogRequest;
use App\Http\Resources\CatalogEntryResource;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class BrandController extends Controller
{
    use HandlesCatalog;

    protected function model(): string
    {
        return Brand::class;
    }

    public function index(Request $request, CatalogManager $catalog): AnonymousResourceCollection
    {
        return $this->listEntries($request, $catalog);
    }

    public function show(Brand $brand): CatalogEntryResource
    {
        return $this->showEntry($brand);
    }

    public function store(CatalogRequest $request, CatalogManager $catalog): JsonResponse
    {
        return $this->storeEntry($request, $catalog);
    }

    public function update(CatalogRequest $request, Brand $brand, CatalogManager $catalog): CatalogEntryResource
    {
        return $this->updateEntry($request, $brand, $catalog);
    }

    public function destroy(Brand $brand, CatalogManager $catalog): Response
    {
        return $this->destroyEntry($brand, $catalog);
    }

    public function copy(Brand $brand, CatalogManager $catalog): JsonResponse
    {
        return $this->copyEntry($brand, $catalog);
    }
}

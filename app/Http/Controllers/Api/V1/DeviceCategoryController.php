<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\CatalogManager;
use App\Http\Controllers\Api\V1\Concerns\HandlesCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogRequest;
use App\Http\Resources\CatalogEntryResource;
use App\Models\DeviceCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DeviceCategoryController extends Controller
{
    use HandlesCatalog;

    protected function model(): string
    {
        return DeviceCategory::class;
    }

    public function index(Request $request, CatalogManager $catalog): AnonymousResourceCollection
    {
        return $this->listEntries($request, $catalog);
    }

    public function show(DeviceCategory $category): CatalogEntryResource
    {
        return $this->showEntry($category);
    }

    public function store(CatalogRequest $request, CatalogManager $catalog): JsonResponse
    {
        return $this->storeEntry($request, $catalog);
    }

    public function update(CatalogRequest $request, DeviceCategory $category, CatalogManager $catalog): CatalogEntryResource
    {
        return $this->updateEntry($request, $category, $catalog);
    }

    public function destroy(DeviceCategory $category, CatalogManager $catalog): Response
    {
        return $this->destroyEntry($category, $catalog);
    }

    public function copy(DeviceCategory $category, CatalogManager $catalog): JsonResponse
    {
        return $this->copyEntry($category, $catalog);
    }
}

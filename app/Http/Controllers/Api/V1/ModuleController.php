<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\ModuleToggleRequest;
use App\Models\TenantModule;
use App\Modules\ModuleManager;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

class ModuleController extends Controller
{
    public function __construct(private readonly ModuleManager $modules, private readonly TenantContext $context) {}

    public function index(): JsonResponse
    {
        $this->authorize('viewAny', TenantModule::class);

        return response()->json(['data' => $this->modules->overview($this->context->tenantId())]);
    }

    public function enable(ModuleToggleRequest $request): JsonResponse
    {
        $this->authorize('create', TenantModule::class);
        $this->modules->enable($request->user(), $request->validated('module'));

        return response()->json(['data' => $this->modules->overview($this->context->tenantId())]);
    }

    public function disable(ModuleToggleRequest $request): JsonResponse
    {
        $this->authorize('create', TenantModule::class);
        $this->modules->disable($request->user(), $request->validated('module'));

        return $this->index();
    }
}

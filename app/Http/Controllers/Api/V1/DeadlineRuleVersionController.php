<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\DeadlineRuleManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\DeadlineRuleVersionRequest;
use App\Http\Resources\DeadlineRuleVersionResource;
use App\Models\DeadlineRuleVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DeadlineRuleVersionController extends Controller
{
    public function show(DeadlineRuleVersion $rule): DeadlineRuleVersionResource
    {
        $this->authorize('view', $rule);

        return new DeadlineRuleVersionResource($rule);
    }

    public function update(DeadlineRuleVersionRequest $request, DeadlineRuleVersion $rule, DeadlineRuleManager $rules): DeadlineRuleVersionResource
    {
        $this->authorize('update', $rule);

        return new DeadlineRuleVersionResource($rules->updateVersion($rule, $request->validated()));
    }

    public function destroy(DeadlineRuleVersion $rule, DeadlineRuleManager $rules): Response
    {
        $this->authorize('delete', $rule);
        $rules->deleteVersion($rule);

        return response()->noContent();
    }

    public function approve(Request $request, DeadlineRuleVersion $rule, DeadlineRuleManager $rules): DeadlineRuleVersionResource
    {
        $this->authorize('approve', $rule);

        return new DeadlineRuleVersionResource($rules->approve($rule, $request->user()));
    }

    public function withdraw(DeadlineRuleVersion $rule, DeadlineRuleManager $rules): DeadlineRuleVersionResource
    {
        $this->authorize('approve', $rule);

        return new DeadlineRuleVersionResource($rules->withdraw($rule));
    }
}

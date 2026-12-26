<?php

namespace App\Http\Controllers\Api\V1;

use App\Ai\TranslationManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\AiSettingsRequest;
use App\Http\Requests\Ai\TranslateRequest;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/** KI-Übersetzung auf Anforderung (DB-095) und ihre Einstellungen je Mandant. Die Regeln stehen im TranslationManager. */
class TranslationController extends Controller
{
    public function store(TranslateRequest $request, TranslationManager $translations): JsonResponse
    {
        $v = $request->validated();

        return response()->json(['data' => $translations->translate($request->user(), $v['source_type'], $v['source_id'], $v['field'], $v['target_language'])]);
    }

    public function settings(TranslationManager $translations, TenantContext $context): JsonResponse
    {
        return response()->json(['data' => $translations->state($context->tenantId()) + ['consent_notice' => __('ai.consent_notice')]]);
    }

    public function saveSettings(AiSettingsRequest $request, TranslationManager $translations): JsonResponse
    {
        return response()->json(['data' => $translations->configure($request->user(), (bool) $request->validated('enabled'), (bool) ($request->validated('consent') ?? false)) + ['consent_notice' => __('ai.consent_notice')]]);
    }
}

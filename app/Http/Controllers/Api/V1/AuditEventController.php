<?php

namespace App\Http\Controllers\Api\V1;

use App\Audit\AuditEvent;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\AuditEventFilterRequest;
use App\Http\Resources\AuditEventResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditEventController extends Controller
{
    private const EXPORT_LIMIT = 50000;

    public function index(AuditEventFilterRequest $request): AnonymousResourceCollection
    {
        $page = $request->eventsQuery()->paginate((int) $request->input('per_page', 25))->withQueryString();

        return AuditEventResource::collection($page)->additional([
            'event_types' => array_map(fn (AuditEventType $c) => ['value' => $c->value, 'label' => $c->label()], AuditEventType::cases()),
        ]);
    }

    /** CSV mit denselben Filtern; der Export wird selbst protokolliert (Konzept 17.5). */
    public function export(AuditEventFilterRequest $request, AuditLogger $audit): StreamedResponse|JsonResponse
    {
        $query = $request->eventsQuery();
        $total = (clone $query)->count();
        if ($total > self::EXPORT_LIMIT) {
            return response()->json(['message' => __('audit.export_too_large', ['max' => self::EXPORT_LIMIT])], 422);
        }
        $audit->record(AuditEventType::ExportCreated, null, ['kind' => 'audit_log', 'rows' => $total, 'filters' => $request->validated()]);

        $header = array_map(fn ($c) => __('audit.columns.'.$c), ['time', 'event', 'actor', 'subject_type', 'subject_id', 'ip', 'details']);

        return response()->streamDownload(function () use ($query, $header) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8-Kennung für Excel
            fputcsv($out, $header, ';');
            $query->reorder('id')->lazyById(500)->each(function (AuditEvent $e) use ($out) {
                fputcsv($out, array_map([$this, 'safe'], [
                    $e->created_at?->toIso8601String(), $e->label(), $e->actor, $e->subject_type, $e->subject_id, $e->ip,
                    $e->properties === null ? '' : json_encode($e->properties, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]), ';');
            });
            fclose($out);
        }, 'audit-log-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Schutz vor Formeleinschleusung in Tabellenprogrammen. */
    private function safe(?string $value): string
    {
        $value ??= '';

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}

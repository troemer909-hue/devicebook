<?php

namespace App\Reports;

use App\Models\Device;
use App\Models\MaintenanceTask;
use App\Models\Report;
use App\Models\ServiceAttachment;
use App\Models\ServiceMessage;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Abschlussbericht Service (DB-085): nur für abgeschlossene Vorgänge, deshalb unveränderlich; eine Korrektur ist ein neuer Vorgang
 * (Wiedereröffnung) mit eigenem Bericht. Enthält Anfrage, durchgeführte Arbeiten, Ergebnis und verknüpfte Protokolle, nie interne Nachrichten.
 * Der Bericht ist für den Betreiber sichtbar und erscheint als Anhang im Vorgang und in der Geräteakte.
 */
class ServiceReport implements ReportDefinition, StoresReportLinks
{
    public function subject(string $subjectId): ?Model
    {
        return ServiceRequest::query()->where('status', 'completed')->find($subjectId);
    }

    public function device(Model $subject): Device
    {
        /** @var ServiceRequest $subject */
        return Device::query()->findOrFail($subject->device_id);
    }

    public function defaultVisibility(): string
    {
        return 'customer_visible';
    }

    public function build(Model $subject, string $locale): ReportDocument
    {
        /** @var ServiceRequest $r */
        $r = $subject;
        $d = $this->device($r);
        $t = fn (string $key, array $replace = []) => __($key, $replace, $locale);
        $assignee = $r->assignee_id ? User::query()->whereKey($r->assignee_id)->value('name') : null;
        $orders = $r->workOrders;
        $tasks = MaintenanceTask::query()->where('service_request_id', $r->id)->orderBy('completed_on')->orderBy('id')->get();
        $sections = array_values(array_filter([
            ['heading' => $t('reports.service.request'), 'rows' => [[$t('reports.service.title'), $r->title]], 'text' => (string) $r->description],
            [
                'heading' => $t('reports.service.work_done'),
                'table' => [
                    'columns' => [$t('reports.service.date'), $t('reports.service.work'), $t('reports.service.minutes')],
                    'rows' => $orders->map(fn ($w) => [(string) $w->performed_on?->toDateString(), $w->work_done, (string) ($w->duration_minutes ?? '')])->all(),
                ],
            ],
            $tasks->isEmpty() ? null : [
                'heading' => $t('reports.service.linked'),
                'table' => [
                    'columns' => [$t('reports.kind'), $t('reports.task.title'), $t('reports.task.completed_on')],
                    'rows' => $tasks->map(fn (MaintenanceTask $x) => [$t('reports.service.kind_'.$x->kind), $x->title, (string) $x->completed_on?->toDateString()])->all(),
                ],
            ],
            ['heading' => $t('reports.service.result'), 'rows' => [[$t('reports.service.status'), $t('reports.service.completed')], [$t('reports.service.closed_on'), (string) $r->closed_at?->toDateString()]]],
            ['heading' => $t('reports.notice_heading'), 'text' => $t('reports.service.notice')],
        ]));

        return new ReportDocument(
            'service_report', $locale, $t('reports.service.title_doc').': '.$r->reference(), ($r->closed_at?->toDateString() ?? '1970-01-01').'T00:00:00+00:00',
            array_values(array_filter([
                [$t('reports.service.reference'), $r->reference()],
                [$t('reports.device'), $d->name],
                [$t('reports.serial_number'), (string) $d->serial_number],
                [$t('reports.organization'), (string) $d->organization?->name],
                [$t('reports.site'), (string) $d->site?->name],
                [$t('reports.service.priority'), $t('reports.service.prio_'.$r->priority)],
                [$t('reports.service.opened_on'), (string) $r->created_at?->toDateString()],
                [$t('reports.task.responsible'), (string) $assignee],
            ], fn ($f) => $f[1] !== '')),
            $sections, $t('reports.footer'), 'servicebericht-'.$r->id,
        );
    }

    /** Bericht im Vorgang auffindbar machen und den Betreiber informieren (einmal je Dokument). */
    public function stored(Model $subject, Report $report): void
    {
        /** @var ServiceRequest $r */
        $r = $subject;
        $exists = ServiceAttachment::query()->where('service_request_id', $r->id)->where('document_id', $report->document_id)->exists();
        if ($exists) {
            return;
        }
        ServiceAttachment::query()->create(['tenant_id' => $r->tenant_id, 'organization_id' => $r->organization_id, 'service_request_id' => $r->id, 'document_id' => $report->document_id, 'uploaded_by' => $report->created_by]);
        ServiceMessage::query()->create([
            'tenant_id' => $r->tenant_id, 'organization_id' => $r->organization_id, 'service_request_id' => $r->id, 'visibility' => 'customer',
            'body' => __('reports.service.feedback', [], $report->locale), 'author_id' => $report->created_by, 'author_name' => User::query()->whereKey($report->created_by)->value('name'), 'content_language' => $report->locale,
        ]);
    }
}

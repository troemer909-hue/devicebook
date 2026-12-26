<?php

namespace App\Reports;

use App\Models\MaintenanceTask;
use Illuminate\Database\Eloquent\Model;

/** Wartungsprotokoll (DB-074): Durchführung, Messwerte mit Einheit und Soll, Feststellungen, Messmittel, Fotos, verantwortliche Person. */
class MaintenanceReport extends TaskReport
{
    protected function kind(): string
    {
        return 'maintenance';
    }

    public function build(Model $subject, string $locale): ReportDocument
    {
        /** @var MaintenanceTask $task */
        $task = $subject;
        $d = $this->device($task);
        $results = (array) ($task->results ?? []);
        $sections = array_values(array_filter([
            [
                'heading' => __('reports.maintenance.outcome', [], $locale),
                'rows' => [[__('reports.maintenance.deviations', [], $locale), __($task->has_deviations ? 'reports.maintenance.deviations_yes' : 'reports.maintenance.deviations_no', [], $locale)]],
            ],
            $this->resultsSection($task, $results, $locale),
            $this->instrumentsSection($task, $locale),
            $this->photosSection($task, $results, $locale),
            $this->noteSection($task, $locale),
            ['heading' => __('reports.notice_heading', [], $locale), 'text' => __('reports.maintenance.notice', [], $locale)],
        ]));

        return new ReportDocument('maintenance_report', $locale, __('reports.maintenance.title', [], $locale).': '.$task->title, ($task->completed_on?->toDateString() ?? '1970-01-01').'T00:00:00+00:00',
            $this->facts($task, $d, $locale), $sections, __('reports.footer', [], $locale), 'wartungsprotokoll-'.$task->id);
    }
}

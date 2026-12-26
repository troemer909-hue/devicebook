<?php

namespace App\Reports;

use App\Models\Finding;
use App\Models\MaintenanceTask;
use App\Models\ResultVersion;
use Illuminate\Database\Eloquent\Model;

/**
 * Prüfprotokoll (DB-075): Ergebnis, Soll und Ist mit Quelle, Messmittel, Mängel und Folgemaßnahmen. Maßgeblich ist die jüngste Ergebnisfassung;
 * wird das Ergebnis korrigiert, entsteht ein neues Protokoll (neue Fassung des Dokuments), das auf die Korrektur und ihre Begründung hinweist.
 * Der Hinweistext folgt Konzept 11: keine automatische Sicherheitsfreigabe, kein pauschaler Rechtskonformitätsanspruch.
 */
class InspectionReport extends TaskReport
{
    protected function kind(): string
    {
        return 'inspection';
    }

    public function build(Model $subject, string $locale): ReportDocument
    {
        /** @var MaintenanceTask $task */
        $task = $subject;
        $d = $this->device($task);
        $t = fn (string $key, array $r = []) => __($key, $r, $locale);
        $version = ResultVersion::query()->where('maintenance_task_id', $task->id)->orderByDesc('version')->first();
        $result = $version?->result ?? $task->result;
        $results = (array) ($version?->results ?? $task->results ?? []);
        $facts = $this->facts($task, $d, $locale);
        $facts[] = [$t('reports.inspection.result'), $t('reports.results.'.$result)];
        if ($version) {
            $facts[] = [$t('reports.inspection.version'), (string) $version->version];
        }
        $outcome = [[$t('reports.inspection.result'), $t('reports.results.'.$result)], [$t('reports.maintenance.deviations'), $t($task->has_deviations ? 'reports.maintenance.deviations_yes' : 'reports.maintenance.deviations_no')]];
        if ($version && $version->version > 1) {
            $outcome[] = [$t('reports.inspection.correction_reason'), (string) $version->reason];
        }
        $sections = array_values(array_filter([
            ['heading' => $t('reports.maintenance.outcome'), 'rows' => $outcome],
            $this->resultsSection($task, $results, $locale),
            $this->instrumentsSection($task, $locale),
            $this->findingsSection($task, $locale),
            $this->photosSection($task, $results, $locale),
            $this->noteSection($task, $locale),
            ['heading' => $t('reports.notice_heading'), 'text' => $t('reports.inspection.notice')],
        ]));

        return new ReportDocument('inspection_report', $locale, $t('reports.inspection.title').': '.$task->title, ($version?->created_at ?? $task->completed_on)?->toIso8601String() ?? '1970-01-01T00:00:00+00:00',
            $facts, $sections, $t('reports.footer'), 'pruefprotokoll-'.$task->id.($version ? '-f'.$version->version : ''));
    }

    /** @return array<string, mixed>|null */
    private function findingsSection(MaintenanceTask $task, string $locale): ?array
    {
        $findings = Finding::query()->where('maintenance_task_id', $task->id)->orderBy('created_at')->orderBy('id')->get();
        if ($findings->isEmpty()) {
            return null;
        }
        $t = fn (string $key) => __($key, [], $locale);
        $rows = $findings->map(fn (Finding $f) => [
            $t('reports.severity.'.$f->severity), $f->description, $t('reports.finding_status.'.$f->status).($f->resolved_on ? ' ('.$f->resolved_on->toDateString().')' : ''), $f->follow_up_task_id ? $t('reports.yes') : $t('reports.no'),
        ])->all();

        return ['heading' => $t('reports.inspection.findings'), 'table' => ['columns' => [$t('reports.inspection.severity'), $t('reports.inspection.description'), $t('reports.inspection.status'), $t('reports.inspection.follow_up')], 'rows' => $rows]];
    }
}

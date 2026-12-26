<?php

namespace App\Reports;

use App\Models\Device;
use App\Models\DueDate;
use Illuminate\Database\Eloquent\Model;

/** Gerätedatenblatt: Stammdaten und Fristenübersicht eines Geräts zum Stichtag (heute). Zugleich das Referenzprotokoll der PDF-Engine. */
class DeviceSheetReport implements ReportDefinition
{
    public function subject(string $subjectId): ?Model
    {
        return Device::query()->with(['site', 'organization', 'type', 'manufacturer'])->find($subjectId);
    }

    public function device(Model $subject): Device
    {
        /** @var Device $subject */
        return $subject;
    }

    public function build(Model $subject, string $locale): ReportDocument
    {
        /** @var Device $d */
        $d = $subject;
        $t = fn (string $key, array $replace = []) => __($key, $replace, $locale);
        $today = now()->toDateString();
        $due = DueDate::query()->where('device_id', $d->id)->orderBy('due_on')->get();

        return new ReportDocument(
            type: 'device_sheet', locale: $locale, title: $t('reports.device_sheet.title').': '.$d->name, generatedAt: $today.'T00:00:00+00:00',
            facts: array_values(array_filter([
                [$t('reports.device'), $d->name],
                [$t('reports.serial_number'), (string) $d->serial_number],
                [$t('reports.inventory_number'), (string) $d->inventory_number],
                [$t('reports.device_type'), (string) $d->type?->name],
                [$t('reports.manufacturer'), (string) $d->manufacturer?->name],
                [$t('reports.organization'), (string) $d->organization?->name],
                [$t('reports.site'), (string) $d->site?->name],
                [$t('reports.commissioned_on'), (string) $d->commissioned_on?->toDateString()],
                [$t('reports.operating_status'), $t('reports.status.'.$d->operating_status->value)],
                [$t('reports.as_of'), $today],
            ], fn ($r) => $r[1] !== '')),
            sections: [[
                'heading' => $t('reports.device_sheet.deadlines'),
                'table' => [
                    'columns' => [$t('reports.kind'), $t('reports.due_on'), $t('reports.deadline_status')],
                    'rows' => $due->map(fn (DueDate $r) => [$t('reports.kinds.'.$r->kind), (string) $r->due_on?->toDateString(), $t('reports.deadline.'.$r->status)])->all(),
                ],
            ]],
            footer: $t('reports.footer'),
            filename: 'geraetedatenblatt-'.$d->id,
        );
    }
}

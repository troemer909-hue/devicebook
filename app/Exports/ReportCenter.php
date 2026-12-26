<?php

namespace App\Exports;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Jobs\GenerateReportCenterRun;
use App\Models\Device;
use App\Models\Document;
use App\Models\DocumentLink;
use App\Models\DueDate;
use App\Models\ExportRun;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Warranty;
use App\Warranty\WarrantyManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Berichtscenter (DB-093): Bestandsliste, Fristen, Service und Garantien als CSV sowie die Geräteakte als ZIP (auch gesammelt je Kundenorganisation,
 * z. B. bei Vertragsende). Jede Auswertung läuft immer als Job mit den Rechten der anfordernden Person: Sie sieht nur Geräte ihrer Kundenorganisationen
 * und Standorte, kundenseitig nie interne Inhalte (der Benutzer wird für die Dauer des Jobs als angemeldet gesetzt, damit dieselben Zugriffsfilter
 * wie im Request wirken). Die Datei liegt privat, ist zeitlich begrenzt abrufbar; Erstellung und Abruf stehen im Audit-Log.
 */
class ReportCenter
{
    public const TYPES = ['inventory', 'deadlines', 'service', 'warranties', 'device_file'];

    public function __construct(private readonly AuditLogger $audit, private readonly WarrantyManager $warranties) {}

    /** @param  array<string, mixed>  $params  organization_id?, device_id? (device_file), from?, to? (service) */
    public function start(User $user, string $type, array $params): ExportRun
    {
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['type' => __('reportcenter.unknown_type')]);
        }
        if ($type === 'device_file') {
            $count = $this->deviceFileDevices($user, $params)->count();
            if ($count === 0) {
                throw ValidationException::withMessages(['device_id' => __('reportcenter.no_devices')]);
            }
            if ($count > (int) config('exports.max_devices')) {
                throw ValidationException::withMessages(['organization_id' => __('reportcenter.too_many_devices', ['max' => config('exports.max_devices')])]);
            }
        }
        $run = ExportRun::query()->create([
            'tenant_id' => $user->effectiveTenantId(), 'created_by' => $user->id, 'created_by_name' => $user->name, 'kind' => $type, 'columns' => [], 'filters' => $params, 'status' => 'pending',
        ]);
        GenerateReportCenterRun::dispatch($run->id);

        return $run->refresh();
    }

    public function process(ExportRun $run): void
    {
        if (in_array($run->status, ['done', 'running'], true)) {
            return;
        }
        $user = User::query()->find($run->created_by);
        if ($user === null) {
            $run->update(['status' => 'failed', 'error' => __('exports.creator_missing')]);

            return;
        }
        $run->update(['status' => 'running']);
        $previous = Auth::user();
        Auth::setUser($user);
        app()->setLocale($user->locale->value);
        try {
            [$content, $ext, $rows] = $run->kind === 'device_file' ? $this->zip($user, $run->filters) : [$this->csv($this->rows($user, $run->kind, $run->filters)), 'csv', null];
            $path = 'exports/'.$run->tenant_id.'/'.$run->id.'.'.$ext;
            Storage::disk('local')->put($path, $content);
            $run->update(['status' => 'done', 'total' => $rows ?? max(0, substr_count($content, "\n") - 1), 'file_path' => $path, 'file_size' => strlen($content), 'expires_at' => now()->addHours((int) config('exports.retention_hours')), 'error' => null]);
            $this->audit->record(AuditEventType::ExportCreated, null, ['export' => $run->id, 'kind' => $run->kind], $user, $run->tenant_id);
        } catch (Throwable $e) {
            Log::error('reportcenter.failed', ['export' => $run->id, 'kind' => $run->kind, 'error' => $e::class]);
            $run->update(['status' => 'failed', 'error' => __('reportcenter.failed')]);
        } finally {
            $previous ? Auth::setUser($previous) : Auth::forgetGuards();
        }
    }

    /** @param  array<string, mixed>  $p */
    private function devices(User $user, array $p)
    {
        $q = Device::query()->visibleTo($user);
        if (! empty($p['organization_id'])) {
            $q->where('organization_id', $p['organization_id']);
        }

        return $q;
    }

    /** @param  array<string, mixed>  $p */
    private function deviceFileDevices(User $user, array $p)
    {
        $q = $this->devices($user, $p);
        if (! empty($p['device_id'])) {
            $q->whereKey($p['device_id']);
        } elseif (empty($p['organization_id'])) {
            $q->whereRaw('1 = 0'); // ohne Gerät oder Kundenorganisation nichts „alles“
        }

        return $q;
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array{0: array<int, string>, 1: array<int, array<int, string>>}
     */
    private function rows(User $user, string $type, array $p): array
    {
        $ids = $this->devices($user, $p)->select('devices.id');
        $names = fn (array $deviceIds) => Device::query()->whereIn('id', $deviceIds)->pluck('name', 'id');
        $t = fn (string $k) => __('reportcenter.col.'.$k);
        switch ($type) {
            case 'inventory':
                $rows = [];
                $status = DueDate::query()->whereIn('device_id', $ids)->get()->groupBy('device_id')->map(fn ($g) => $g->contains('status', 'overdue') ? 'overdue' : ($g->contains('status', 'soon') ? 'soon' : 'ok'));
                foreach ($this->devices($user, $p)->with(['organization', 'site'])->orderBy('name')->orderBy('id')->get() as $d) {
                    $rows[] = [$d->name, (string) $d->serial_number, (string) $d->organization?->name, (string) $d->site?->name, __('reportcenter.operating.'.$d->operating_status->value), __('reportcenter.deadline.'.($status[$d->id] ?? 'none'))];
                }

                return [[$t('device'), $t('serial'), $t('customer'), $t('site'), $t('operating_status'), $t('deadline_status')], $rows];
            case 'deadlines':
                $due = DueDate::query()->whereIn('device_id', $ids)->orderBy('due_on')->orderBy('id')->get();
                $n = $names($due->pluck('device_id')->all());

                return [[$t('device'), $t('kind'), $t('due_on'), $t('days'), $t('status')], $due->map(fn ($d) => [(string) ($n[$d->device_id] ?? ''), __('reportcenter.kind.'.$d->kind), (string) $d->due_on?->toDateString(), (string) $d->days_remaining, __('reportcenter.deadline.'.$d->status)])->all()];
            case 'service':
                $q = ServiceRequest::query()->whereIn('device_id', $ids)->orderBy('number');
                if (! empty($p['from'])) {
                    $q->where('created_at', '>=', $p['from']);
                }
                if (! empty($p['to'])) {
                    $q->where('created_at', '<=', $p['to'].' 23:59:59');
                }
                $reqs = $q->get();
                $n = $names($reqs->pluck('device_id')->all());

                return [[$t('reference'), $t('device'), $t('status'), $t('priority'), $t('opened'), $t('closed')], $reqs->map(fn ($r) => [$r->reference(), (string) ($n[$r->device_id] ?? ''), __('notifications.statuses.'.$r->status), $r->priority, $r->created_at->toDateString(), (string) $r->closed_at?->toDateString()])->all()];
            case 'warranties':
                $w = Warranty::query()->whereIn('device_id', $ids)->with('extensions')->orderBy('ends_on')->get();
                $n = $names($w->pluck('device_id')->all());

                return [[$t('device'), $t('provider'), $t('starts'), $t('ends'), $t('status')], $w->map(fn ($x) => [(string) ($n[$x->device_id] ?? ''), (string) $x->provider, $x->starts_on->toDateString(), $x->effectiveEnd(), __('reportcenter.deadline.'.$this->warranties->status($x)['status'])])->all()];
        }

        return [[], []];
    }

    /** @param  array{0: array<int, string>, 1: array<int, array<int, string>>}  $table */
    private function csv(array $table): string
    {
        $h = fopen('php://temp', 'w+b');
        fwrite($h, "\xEF\xBB\xBF");
        foreach ([$table[0], ...$table[1]] as $row) {
            fputcsv($h, array_map([$this, 'safe'], array_map('strval', $row)), ';', '"', '');
        }
        rewind($h);
        $content = (string) stream_get_contents($h);
        fclose($h);

        return $content;
    }

    /**
     * Geräteakte als ZIP: je Gerät ein Ordner mit Übersicht (CSV) und allen für die Person sichtbaren, freigegebenen (unbedenklich geprüften) Dokumenten.
     *
     * @param  array<string, mixed>  $p
     * @return array{0: string, 1: string, 2: int}
     */
    private function zip(User $user, array $p): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $count = 0;
        $skipped = [];
        $used = [];
        foreach ($this->deviceFileDevices($user, $p)->with(['organization', 'site'])->orderBy('name')->orderBy('id')->get() as $d) {
            $folder = $this->unique($this->slug($d->name.'-'.($d->serial_number ?: substr($d->id, 0, 8))), $used).'/';
            $zip->addEmptyDir(rtrim($folder, '/'));
            $facts = [[__('reportcenter.col.device'), $d->name], [__('reportcenter.col.serial'), (string) $d->serial_number], [__('reportcenter.col.customer'), (string) $d->organization?->name], [__('reportcenter.col.site'), (string) $d->site?->name], [__('reportcenter.col.operating_status'), __('reportcenter.operating.'.$d->operating_status->value)]];
            foreach (DueDate::query()->where('device_id', $d->id)->orderBy('due_on')->get() as $due) {
                $facts[] = [__('reportcenter.kind.'.$due->kind), (string) $due->due_on?->toDateString().' ('.__('reportcenter.deadline.'.$due->status).')'];
            }
            foreach (Warranty::query()->where('device_id', $d->id)->with('extensions')->get() as $w) {
                $facts[] = [__('reportcenter.kind.warranty'), $w->effectiveEnd().' ('.__('reportcenter.deadline.'.$this->warranties->status($w)['status']).')'];
            }
            $zip->addFromString($folder.__('reportcenter.overview_file').'.csv', $this->csv([[__('reportcenter.col.field'), __('reportcenter.col.value')], $facts]));
            $docIds = DocumentLink::query()->where('linkable_type', 'device')->where('linkable_id', $d->id)->pluck('document_id');
            foreach (Document::query()->whereIn('id', $docIds)->with(['versions'])->orderBy('title')->get() as $doc) {
                $v = $doc->versions->first(); // höchste Fassungsnummer
                if (! $v || ! $v->isDeliverable() || ! Storage::disk('local')->exists((string) $v->storage_path)) {
                    $skipped[] = $doc->title;

                    continue;
                }
                $zip->addFromString($folder.$this->unique($this->slug(pathinfo($doc->title, PATHINFO_FILENAME).'-v'.$v->version_no).'.'.pathinfo($v->original_name, PATHINFO_EXTENSION), $used, $folder), Storage::disk('local')->get($v->storage_path));
            }
            $count++;
        }
        if ($skipped !== []) {
            $zip->addFromString(__('reportcenter.skipped_file').'.txt', __('reportcenter.skipped_intro')."\n".implode("\n", array_map(fn ($t) => '- '.$t, $skipped))."\n");
        }
        $zip->close();
        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        return [$content, 'zip', $count];
    }

    /** @param  array<int, string>  $used */
    private function unique(string $name, array &$used, string $prefix = ''): string
    {
        $candidate = $name;
        for ($i = 2; in_array($prefix.$candidate, $used, true); $i++) {
            $candidate = preg_replace('/(\.[A-Za-z0-9]+)?$/', '-'.$i.'$1', $name, 1);
        }
        $used[] = $prefix.$candidate;

        return $candidate;
    }

    private function slug(string $s): string
    {
        $s = preg_replace('/[^\p{L}\p{N}._-]+/u', '-', $s) ?? '';

        return trim(mb_substr($s, 0, 80), '-.') ?: 'datei';
    }

    /** Schutz vor Formelinjektion in Tabellenprogrammen. */
    private function safe(string $cell): string
    {
        return preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }

    public function download(User $user, ExportRun $run): string
    {
        return app(ExportManager::class)->download($user, $run);
    }
}

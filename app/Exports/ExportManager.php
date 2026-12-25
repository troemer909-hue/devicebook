<?php

namespace App\Exports;

use App\Actions\Devices\DeviceSearch;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Jobs\GenerateDeviceExport;
use App\Models\ExportRun;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Geräte-Export als CSV (DB-060). Der Export läuft als Job mit den Rechten der anfordernden Person (nur sichtbare Geräte, nur sichtbare Felder),
 * die Datei liegt privat und ist 24 Stunden über die berechtigte Abruf-Route erreichbar; Erstellung und Abruf werden protokolliert.
 */
class ExportManager
{
    public function __construct(private readonly DeviceSearch $search, private readonly AuditLogger $audit) {}

    /**
     * @param  string[]  $columns
     * @param  array<string, mixed>  $filters
     */
    public function start(User $user, array $columns, array $filters): ExportRun
    {
        $columns = array_values(array_unique($columns));
        $unknown = array_diff($columns, DeviceColumns::available($user));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['columns' => __('exports.column_unknown', ['column' => reset($unknown)])]);
        }
        $total = $this->search->query($user, $filters)->count();
        if ($total > (int) config('exports.max_rows')) {
            throw ValidationException::withMessages(['filters' => __('exports.too_large', ['max' => config('exports.max_rows')])]);
        }
        $run = ExportRun::query()->create([
            'tenant_id' => $user->effectiveTenantId(), 'created_by' => $user->id, 'created_by_name' => $user->name, 'kind' => 'devices', 'columns' => $columns, 'filters' => $filters,
            'status' => 'pending', 'total' => $total,
        ]);
        GenerateDeviceExport::dispatch($run->id);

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
        app()->setLocale($user->locale->value);
        try {
            $h = fopen('php://temp', 'w+b');
            fwrite($h, "\xEF\xBB\xBF");
            fputcsv($h, array_map([$this, 'safe'], array_values(DeviceColumns::headers($run->columns))), ';', '"', '');
            $rows = 0;
            $this->search->query($user, $run->filters)->with(['organization', 'site', 'type', 'manufacturer', 'model'])->orderBy('name')->orderBy('id')->chunk(500, function ($devices) use ($h, $run, $user, &$rows) {
                foreach ($devices as $d) {
                    fputcsv($h, array_map(fn ($c) => $this->safe(DeviceColumns::value($d, $c, $user)), $run->columns), ';', '"', '');
                    $rows++;
                }
            });
            rewind($h);
            $content = (string) stream_get_contents($h);
            fclose($h);
            $path = 'exports/'.$run->tenant_id.'/'.$run->id.'.csv';
            Storage::disk('local')->put($path, $content);
            $run->update(['status' => 'done', 'total' => $rows, 'file_path' => $path, 'file_size' => strlen($content), 'expires_at' => now()->addHours((int) config('exports.retention_hours')), 'error' => null]);
            $this->audit->record(AuditEventType::ExportCreated, null, ['export' => $run->id, 'rows' => $rows, 'columns' => $run->columns], $user, $run->tenant_id);
        } catch (Throwable $e) {
            Log::error('export.failed', ['export' => $run->id, 'error' => $e->getMessage()]);
            $run->update(['status' => 'failed', 'error' => __('exports.failed')]);
        }
    }

    public function download(User $user, ExportRun $run): string
    {
        if ($run->status !== 'done' || $run->file_path === null) {
            throw new HttpException(404, __('exports.no_file'));
        }
        if ($run->isExpired() || ! Storage::disk('local')->exists($run->file_path)) {
            throw new HttpException(410, __('exports.expired'));
        }
        $this->audit->record(AuditEventType::ExportDownloaded, null, ['export' => $run->id], $user, $run->tenant_id);

        return $run->file_path;
    }

    public function removeExpiredFiles(): int
    {
        $n = 0;
        foreach (ExportRun::query()->whereNotNull('file_path')->where('expires_at', '<', now())->get() as $run) {
            Storage::disk('local')->delete($run->file_path);
            $run->update(['file_path' => null]);
            $n++;
        }

        return $n;
    }

    /** Schutz vor Formelinjektion in Tabellenprogrammen. */
    private function safe(string $cell): string
    {
        return preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }
}

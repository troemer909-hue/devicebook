<?php

namespace App\Imports;

use App\Actions\Devices\DeviceManager;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Models\DeviceType;
use App\Models\ImportRun;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Führt einen Import aus (Probelauf oder echt). Zeile für Zeile: Fehler einer Zeile stoppen den Lauf nicht, sondern landen im Bericht.
 * Im Probelauf wird jede Zeile in einer Transaktion durchgespielt und zurückgerollt; doppelte Seriennummern und Inventarnummern innerhalb
 * der Datei werden dabei trotzdem erkannt. Der Lauf kann zwischen zwei Zeilen abgebrochen werden.
 */
class ImportProcessor
{
    private const PROGRESS_EVERY = 25;

    private const SAMPLE_ERRORS = 50;

    public function __construct(private readonly DeviceManager $devices, private readonly AuditLogger $audit) {}

    public function run(ImportRun $run, bool $dry): void
    {
        if (! in_array($run->status, ['uploaded', 'dry_run_done', 'running'], true) || $run->mapping === null) {
            return;
        }
        $user = User::query()->find($run->created_by);
        if ($user === null) {
            $run->update(['status' => 'failed', 'error' => __('imports.creator_missing')]);

            return;
        }
        app()->setLocale($user->locale->value);
        $run->update(['status' => 'running', 'last_mode' => $dry ? 'dry' : 'real', 'processed' => 0, 'created_count' => 0, 'failed_count' => 0, 'error_sample' => null, 'error' => null]);
        $type = DeviceType::query()->findOrFail($run->device_type_id);
        $version = ImportTargets::version($type);
        if ($version === null) {
            $run->update(['status' => 'failed', 'error' => __('devices.type_version_unavailable')]);

            return;
        }
        $converter = new RowConverter($run->mapping, $run->columns, ImportTargets::fields($version), Site::query()->where('organization_id', $run->organization_id)->get(['id', 'name'])->mapWithKeys(fn ($s) => [mb_strtolower($s->name) => $s->id])->all());
        $path = Storage::disk('local')->path((string) $run->file_path);
        $report = fopen('php://temp', 'w+b');
        fwrite($report, "\xEF\xBB\xBF");
        fputcsv($report, [__('imports.report_line'), __('imports.report_message'), ...array_map([$this, 'safe'], $run->columns)], ';', '"', '');
        $created = 0;
        $failed = 0;
        $processed = 0;
        $sample = [];
        $seenSerial = [];
        $seenInventory = [];
        try {
            foreach (CsvFile::rows($path, $run->delimiter) as ['line' => $line, 'cells' => $cells]) {
                $processed++;
                [$data, $errors] = $converter->convert($cells);
                if ($errors === []) {
                    $errors = $this->duplicatesInFile($data, $seenSerial, $seenInventory);
                }
                if ($errors === []) {
                    $errors = $this->store($user, $run, $type->id, $data, $dry);
                }
                $errors === [] ? $created++ : $failed++;
                if ($errors !== []) {
                    fputcsv($report, [$line, implode(' | ', $errors), ...array_map([$this, 'safe'], $cells)], ';', '"', '');
                    if (count($sample) < self::SAMPLE_ERRORS) {
                        $sample[] = ['line' => $line, 'messages' => $errors];
                    }
                }
                if ($processed % self::PROGRESS_EVERY === 0) {
                    $run->update(['processed' => $processed, 'created_count' => $created, 'failed_count' => $failed]);
                    if (ImportRun::query()->whereKey($run->id)->value('status') === 'cancelled') {
                        $this->finish($run, $report, 'cancelled', $processed, $created, $failed, $sample);

                        return;
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
            $this->finish($run, $report, 'failed', $processed, $created, $failed, $sample, __('imports.run_failed'));

            return;
        }
        $this->finish($run, $report, $dry ? 'dry_run_done' : 'done', $processed, $created, $failed, $sample);
        if (! $dry) {
            $this->audit->record(AuditEventType::ExportCreated, $run, ['import' => $run->id, 'created' => $created, 'failed' => $failed], $user);
        }
    }

    /** @return string[] Fehlermeldungen */
    private function store(User $user, ImportRun $run, string $typeId, array $data, bool $dry): array
    {
        $payload = $data + ['organization_id' => $run->organization_id, 'device_type_id' => $typeId];
        try {
            if ($dry) {
                DB::beginTransaction();
                try {
                    $this->devices->create($user, $payload);
                } finally {
                    DB::rollBack();
                }
            } else {
                $this->devices->create($user, $payload);
            }
        } catch (ValidationException $e) {
            return array_values(array_unique(array_merge(...array_values($e->errors()))));
        }

        return [];
    }

    /** @return string[] */
    private function duplicatesInFile(array $data, array &$serials, array &$inventories): array
    {
        return [...$this->seen($data, 'serial_number', $serials), ...$this->seen($data, 'inventory_number', $inventories)];
    }

    /** @return string[] */
    private function seen(array $data, string $key, array &$seen): array
    {
        $v = $data[$key] ?? null;
        if ($v === null) {
            return [];
        }
        $norm = mb_strtolower((string) preg_replace('/[\s\-_.\/]+/', '', $v));
        if (isset($seen[$norm])) {
            return [__('imports.duplicate_in_file', ['value' => $v, 'name' => $seen[$norm]])];
        }
        $seen[$norm] = $data['name'] ?? '';

        return [];
    }

    /** @param  resource  $report */
    private function finish(ImportRun $run, $report, string $status, int $processed, int $created, int $failed, array $sample, ?string $error = null): void
    {
        rewind($report);
        $path = 'imports/'.$run->tenant_id.'/'.$run->id.'-report.csv';
        Storage::disk('local')->put($path, (string) stream_get_contents($report));
        fclose($report);
        $run->update(['status' => $status, 'processed' => $processed, 'created_count' => $created, 'failed_count' => $failed, 'error_sample' => $sample, 'report_path' => $path, 'error' => $error]);
    }

    /** Schutz vor Formelinjektion in Tabellenprogrammen. */
    private function safe(string $cell): string
    {
        return preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }
}

<?php

namespace App\Imports;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Jobs\RunDeviceImport;
use App\Models\DeviceType;
use App\Models\ImportRun;
use App\Models\ImportTemplate;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * CSV-Import (DB-058): Hochladen und Erkennen → Zuordnen (optional als Vorlage speichern) → Probelauf → Import → Fehlerbericht.
 * Die Datei wird beim Hochladen als UTF-8 normalisiert abgelegt (privat, nicht abrufbar); der Bericht der Fehlzeilen ist eine CSV mit den Originalwerten.
 */
class ImportManager
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function upload(User $user, UploadedFile $file, string $organizationId, string $typeId): ImportRun
    {
        $organization = Organization::query()->find($organizationId) ?? throw ValidationException::withMessages(['organization_id' => __('devices.organization_unknown')]);
        $type = DeviceType::query()->find($typeId) ?? throw ValidationException::withMessages(['device_type_id' => __('devices.type_unknown')]);
        $version = ImportTargets::version($type) ?? throw ValidationException::withMessages(['device_type_id' => __('devices.type_version_unavailable')]);
        if (! $file->isValid() || ($file->getSize() ?: 0) === 0) {
            throw ValidationException::withMessages(['file' => __('imports.file_empty')]);
        }
        if ($file->getSize() > (int) config('imports.max_size_kb') * 1024) {
            throw ValidationException::withMessages(['file' => __('imports.file_too_large', ['max' => round((int) config('imports.max_size_kb') / 1024)])]);
        }
        $raw = (string) file_get_contents($file->getRealPath());
        if (str_contains($raw, "\0")) {
            throw ValidationException::withMessages(['file' => __('imports.file_not_csv')]); // Binärdatei (z. B. XLSX) statt CSV
        }
        $norm = CsvFile::normalize($raw);
        $id = (string) Str::uuid();
        $path = 'imports/'.$organization->tenant_id.'/'.$id.'.csv';
        Storage::disk('local')->put($path, $norm['content']);
        $abs = Storage::disk('local')->path($path);
        $columns = CsvFile::header($abs, $norm['delimiter']);
        try {
            if ($columns === null || array_filter($columns, fn ($c) => $c !== '') === []) {
                throw ValidationException::withMessages(['file' => __('imports.no_header')]);
            }
            if (in_array('', $columns, true) || count(array_unique($columns)) !== count($columns)) {
                throw ValidationException::withMessages(['file' => __('imports.header_invalid')]);
            }
            $sample = [];
            $total = 0;
            foreach (CsvFile::rows($abs, $norm['delimiter']) as ['cells' => $cells]) {
                $total++;
                if ($total > (int) config('imports.max_rows')) {
                    throw ValidationException::withMessages(['file' => __('imports.too_many_rows', ['max' => config('imports.max_rows')])]);
                }
                if ($total <= 5) {
                    $sample[] = array_pad(array_slice($cells, 0, count($columns)), count($columns), '');
                }
            }
            if ($total === 0) {
                throw ValidationException::withMessages(['file' => __('imports.no_rows')]);
            }
        } catch (ValidationException $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return ImportRun::query()->create([
            'id' => $id, 'tenant_id' => $organization->tenant_id, 'organization_id' => $organization->id, 'device_type_id' => $type->id, 'created_by' => $user->id,
            'original_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255), 'file_path' => $path, 'source_encoding' => $norm['encoding'], 'delimiter' => $norm['delimiter'],
            'columns' => $columns, 'sample' => $sample, 'mapping' => ImportTargets::suggest($version, $columns), 'status' => 'uploaded', 'total_rows' => $total,
        ]);
    }

    /** @param  array<string, string>  $mapping */
    public function saveMapping(User $user, ImportRun $run, array $mapping, ?string $templateName): ImportRun
    {
        $this->assertOpen($run);
        $type = DeviceType::query()->findOrFail($run->device_type_id);
        $version = ImportTargets::version($type) ?? throw ValidationException::withMessages(['device_type_id' => __('devices.type_version_unavailable')]);
        $valid = ImportTargets::keys($version);
        $errors = [];
        foreach ($mapping as $target => $column) {
            if (! in_array($target, $valid, true)) {
                $errors['mapping'] = __('imports.target_unknown', ['target' => $target]);
            } elseif (! in_array($column, $run->columns, true)) {
                $errors['mapping'] = __('imports.column_unknown', ['column' => $column]);
            }
        }
        if (! isset($mapping['name'])) {
            $errors['mapping'] = __('imports.mapping_name_required');
        }
        if (count(array_unique($mapping)) !== count($mapping)) {
            $errors['mapping'] = __('imports.column_used_twice');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $run->update(['mapping' => $mapping, 'status' => 'uploaded']);
        if ($templateName !== null && trim($templateName) !== '') {
            $existing = ImportTemplate::query()->where('name', trim($templateName))->first();
            $existing ? $existing->update(['mapping' => $mapping]) : ImportTemplate::query()->create(['tenant_id' => $run->tenant_id, 'name' => trim($templateName), 'mapping' => $mapping, 'created_by' => $user->id]);
        }

        return $run->refresh();
    }

    /** Vorlage auf die Spalten dieser Datei anwenden: nur Zuordnungen, deren Spalte vorhanden ist. */
    public function applyTemplate(ImportRun $run, ImportTemplate $template): ImportRun
    {
        $this->assertOpen($run);
        $run->update(['mapping' => array_filter($template->mapping, fn ($col) => in_array($col, $run->columns, true))]);

        return $run->refresh();
    }

    public function start(User $user, ImportRun $run, bool $dry): ImportRun
    {
        if ($run->status === 'done') {
            throw new HttpException(409, __('imports.already_done'));
        }
        if ($run->status === 'running') {
            throw new HttpException(409, __('imports.running'));
        }
        if (! isset($run->mapping['name'])) {
            throw ValidationException::withMessages(['mapping' => __('imports.mapping_name_required')]);
        }
        $run->update(['status' => $run->status === 'cancelled' || $run->status === 'failed' ? 'uploaded' : $run->status]);
        RunDeviceImport::dispatch($run->id, $dry);

        return $run->refresh();
    }

    public function cancel(ImportRun $run): ImportRun
    {
        if (in_array($run->status, ['done', 'cancelled'], true)) {
            throw new HttpException(409, __('imports.cannot_cancel'));
        }
        $run->update(['status' => 'cancelled']);

        return $run->refresh();
    }

    public function report(User $user, ImportRun $run): string
    {
        if ($run->report_path === null || ! Storage::disk('local')->exists($run->report_path)) {
            throw new HttpException(404, __('imports.no_report'));
        }
        $this->audit->record(AuditEventType::ExportCreated, $run, ['import_report' => $run->id], $user);

        return $run->report_path;
    }

    private function assertOpen(ImportRun $run): void
    {
        if (in_array($run->status, ['running', 'done'], true)) {
            throw new HttpException(409, __($run->status === 'done' ? 'imports.already_done' : 'imports.running'));
        }
    }
}

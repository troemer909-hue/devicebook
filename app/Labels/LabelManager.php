<?php

namespace App\Labels;

use App\Actions\Devices\QrTokenManager;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Jobs\GenerateLabelBatch;
use App\Models\Device;
use App\Models\DeviceQrToken;
use App\Models\LabelBatch;
use App\Models\TenantSetting;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * QR-Etiketten (Konzept 8, DB-053). Das PDF enthält die Klartext-Token. Da nur der Hash gespeichert wird, bedeutet jeder Druck eine
 * Ausstellung: Geräte ohne aktiven Token erhalten einen; bei „reissue“ wird der bisherige Token ersetzt (altes Etikett wird ungültig),
 * bei „new_only“ werden Geräte mit aktivem Token übersprungen. Ausstellung und PDF entstehen in einer Transaktion: Scheitert die
 * Erzeugung, bleiben alle bisherigen Token unverändert.
 */
class LabelManager
{
    public function __construct(private readonly QrTokenManager $qr, private readonly LabelRenderer $renderer, private readonly AuditLogger $audit) {}

    /** @return array{layout: string, show_name: bool, show_serial: bool, show_site: bool, footer: ?string} */
    public function settings(): array
    {
        $stored = (array) (TenantSetting::query()->where('key', 'labels')->value('value') ?? []);

        return array_merge((array) config('labels.defaults'), array_intersect_key($stored, (array) config('labels.defaults')));
    }

    /** @param  array<string, mixed>  $data */
    public function saveSettings(array $data): array
    {
        $value = array_intersect_key($data, (array) config('labels.defaults'));
        $exists = TenantSetting::query()->where('key', 'labels')->exists();
        $exists ? TenantSetting::query()->where('key', 'labels')->update(['value' => json_encode($value)]) : TenantSetting::query()->create(['tenant_id' => app(TenantContext::class)->tenantId(), 'key' => 'labels', 'value' => $value]);

        return $this->settings();
    }

    /**
     * @param  string[]  $deviceIds
     * @param  array<string, mixed>  $input  layout?, mode?, show_name?, show_serial?, show_site?, footer?
     */
    public function start(User $user, array $deviceIds, array $input): LabelBatch
    {
        $deviceIds = array_values(array_unique($deviceIds));
        if (count($deviceIds) > (int) config('labels.max_batch')) {
            throw ValidationException::withMessages(['device_ids' => __('devices.labels_too_many', ['max' => config('labels.max_batch')])]);
        }
        if (Device::query()->visibleTo($user)->whereIn('id', $deviceIds)->count() !== count($deviceIds)) {
            throw ValidationException::withMessages(['device_ids' => __('devices.labels_unknown_device')]);
        }
        $options = array_merge($this->settings(), array_filter(array_intersect_key($input, (array) config('labels.defaults')), fn ($v) => $v !== null));
        $batch = LabelBatch::query()->create([
            'tenant_id' => $user->effectiveTenantId(), 'created_by' => $user->id, 'created_by_name' => $user->name, 'layout' => $options['layout'], 'mode' => $input['mode'] ?? 'new_only',
            'options' => $options, 'device_ids' => $deviceIds, 'status' => 'pending', 'total' => count($deviceIds),
        ]);
        GenerateLabelBatch::dispatch($batch->id);

        return $batch->refresh();
    }

    public function process(LabelBatch $batch): void
    {
        if (in_array($batch->status, ['done', 'running'], true)) {
            return; // idempotent: bereits erledigt
        }
        $batch->update(['status' => 'running']);
        try {
            [$pdf, $printed, $skipped] = DB::transaction(fn () => $this->build($batch));
            $path = null;
            if ($pdf !== null) {
                $path = 'labels/'.$batch->tenant_id.'/'.$batch->id.'.pdf';
                Storage::disk('local')->put($path, $pdf);
            }
            $batch->update([
                'status' => 'done', 'printed' => $printed, 'skipped' => $skipped, 'file_path' => $path, 'file_size' => $pdf === null ? null : strlen($pdf),
                'expires_at' => now()->addHours((int) config('labels.retention_hours')),
            ]);
        } catch (Throwable $e) {
            Log::error('labels.failed', ['batch' => $batch->id, 'error' => $e->getMessage()]);
            $batch->update(['status' => 'failed', 'error' => __('devices.labels_failed')]);
        }
    }

    /** @return array{0: ?string, 1: int, 2: list<array{device_id: string, reason: string}>} */
    private function build(LabelBatch $batch): array
    {
        $user = User::query()->find($batch->created_by);
        $labels = [];
        $skipped = [];
        $devices = Device::query()->with('site')->whereIn('id', $batch->device_ids)->orderBy('name')->get();
        foreach ($devices as $device) {
            if ($device->isDecommissioned()) {
                $skipped[] = ['device_id' => $device->id, 'reason' => 'decommissioned'];

                continue;
            }
            $active = DeviceQrToken::query()->where('device_id', $device->id)->where('status', 'active')->exists();
            if ($active && $batch->mode !== 'reissue') {
                $skipped[] = ['device_id' => $device->id, 'reason' => 'has_active_token'];

                continue;
            }
            [, $plain] = $active ? $this->qr->reissue($user, $device, __('devices.labels_reissue_reason')) : $this->qr->issue($user, $device);
            $labels[] = ['url' => url('/q/'.$plain), 'name' => $device->name, 'serial' => $device->serial_number, 'site' => $device->site?->name];
        }
        $pdf = $labels === [] ? null : $this->renderer->render($labels, $batch->options);
        if ($labels !== []) {
            $this->audit->record(AuditEventType::ExportCreated, null, ['labels' => count($labels), 'batch' => $batch->id], $user, $batch->tenant_id);
        }

        return [$pdf, count($labels), $skipped];
    }

    /** Pfad des PDFs, wenn der Auftrag fertig und nicht abgelaufen ist; protokolliert den Abruf. */
    public function download(User $user, LabelBatch $batch): string
    {
        if ($batch->status !== 'done' || $batch->file_path === null) {
            throw new HttpException(404, __('devices.labels_no_file'));
        }
        if ($batch->isExpired() || ! Storage::disk('local')->exists($batch->file_path)) {
            throw new HttpException(410, __('devices.labels_expired'));
        }
        $this->audit->record(AuditEventType::DocumentDownloaded, null, ['label_batch' => $batch->id], $user, $batch->tenant_id);

        return $batch->file_path;
    }

    /** Abgelaufene PDFs löschen (Befehl labels:purge). */
    public function removeExpiredFiles(): int
    {
        $n = 0;
        foreach (LabelBatch::query()->whereNotNull('file_path')->where('expires_at', '<', now())->get() as $batch) {
            Storage::disk('local')->delete($batch->file_path);
            $batch->update(['file_path' => null]);
            $n++;
        }

        return $n;
    }
}

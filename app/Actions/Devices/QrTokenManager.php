<?php

namespace App\Actions\Devices;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Models\Device;
use App\Models\DeviceQrToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * QR-Token (Konzept 8): 256 Bit Zufall, gespeichert nur als Hash. Die Auflösung gibt erst nach Anmeldung und Policy-Prüfung die Gerätekennung
 * heraus; unbekannte, deaktivierte, fremde und nicht berechtigte Token sind von außen nicht zu unterscheiden.
 */
class QrTokenManager
{
    public const TOKEN_PATTERN = '/^[A-Za-z0-9_-]{43}$/';

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{0: DeviceQrToken, 1: string} Datensatz und Klartext-Token (nur jetzt verfügbar) */
    public function issue(User $user, Device $device): array
    {
        if ($device->isDecommissioned()) {
            $this->fail('devices.decommissioned');
        }
        if (DeviceQrToken::query()->where('device_id', $device->id)->where('status', 'active')->exists()) {
            $this->fail('devices.qr_active_exists');
        }

        return DB::transaction(fn () => $this->create($user, $device));
    }

    /** Neuausstellung: den aktiven Token deaktivieren (z. B. Etikett verloren) und einen neuen ausgeben. */
    public function reissue(User $user, Device $device, string $reason): array
    {
        if ($device->isDecommissioned()) {
            $this->fail('devices.decommissioned');
        }

        return DB::transaction(function () use ($user, $device, $reason) {
            DeviceQrToken::query()->where('device_id', $device->id)->where('status', 'active')->get()->each(fn (DeviceQrToken $t) => $this->close($user, $t, $reason));

            return $this->create($user, $device);
        });
    }

    public function deactivate(User $user, DeviceQrToken $token, string $reason): DeviceQrToken
    {
        if (! $token->isActive()) {
            $this->fail('devices.qr_already_deactivated');
        }
        $this->close($user, $token, $reason);

        return $token->refresh();
    }

    /** Gerät zu einem Token, oder null (gleiche Antwort in jedem Fehlerfall). */
    public function resolve(User $user, string $plain): ?Device
    {
        if (! preg_match(self::TOKEN_PATTERN, $plain)) {
            return null;
        }
        $token = DeviceQrToken::query()->where('token_hash', $this->hash($plain))->where('status', 'active')->first();
        $device = $token?->device;

        return $device !== null && Gate::forUser($user)->allows('view', $device) ? $device : null;
    }

    public function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** @return array{0: DeviceQrToken, 1: string} */
    private function create(User $user, Device $device): array
    {
        $plain = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $token = DeviceQrToken::query()->create([
            'tenant_id' => $device->tenant_id, 'organization_id' => $device->organization_id, 'device_id' => $device->id, 'token_hash' => $this->hash($plain),
            'status' => 'active', 'issued_at' => now(), 'issued_by' => $user->id,
        ]);
        $this->audit->record(AuditEventType::QrIssued, $device, ['token_id' => $token->id]);

        return [$token, $plain];
    }

    private function close(User $user, DeviceQrToken $token, string $reason): void
    {
        $token->update(['status' => 'deactivated', 'deactivated_at' => now(), 'deactivated_by' => $user->id, 'deactivation_reason' => $reason]);
        $this->audit->record(AuditEventType::QrDeactivated, $token->device, ['token_id' => $token->id, 'reason' => $reason]);
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['device' => __($key)]);
    }
}

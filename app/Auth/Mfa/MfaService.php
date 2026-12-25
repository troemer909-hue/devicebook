<?php

namespace App\Auth\Mfa;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Models\MfaRecoveryCode;
use App\Models\User;
use App\Models\UserMfa;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Einrichtung, Prüfung, Wiederherstellung und Zurücksetzen des zweiten Faktors. */
class MfaService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function isEnabled(User $user): bool
    {
        return UserMfa::query()->whereKey($user->getKey())->whereNotNull('confirmed_at')->exists();
    }

    /** Beginnt die Einrichtung (ersetzt eine nicht bestätigte frühere). Gibt Daten für die Anzeige zurück. */
    public function begin(User $user): array
    {
        if ($this->isEnabled($user)) {
            throw new \LogicException('Zweiter Faktor ist bereits aktiv.');
        }
        $secret = Totp::generateSecret();
        UserMfa::query()->updateOrCreate(['user_id' => $user->getKey()], ['secret' => $secret, 'confirmed_at' => null, 'last_used_step' => null]);
        $uri = Totp::uri($secret, $user->email, (string) config('security.mfa.issuer'));

        return ['secret' => $secret, 'otpauth_uri' => $uri, 'qr_svg' => $this->qrSvg($uri)];
    }

    /** Bestätigt die Einrichtung mit einem gültigen Code und liefert die Wiederherstellungscodes (nur jetzt im Klartext). */
    public function confirm(User $user, string $code): ?array
    {
        $mfa = UserMfa::query()->find($user->getKey());
        if ($mfa === null || $mfa->confirmed_at !== null) {
            return null;
        }
        $step = Totp::verify($mfa->secret, $code);
        if ($step === null) {
            $this->audit->record(AuditEventType::MfaFailed, $user, ['phase' => 'setup'], $user);

            return null;
        }
        $mfa->forceFill(['confirmed_at' => now(), 'last_used_step' => $step])->save();
        $codes = $this->issueRecoveryCodes($user);
        $this->audit->record(AuditEventType::MfaEnabled, $user, [], $user);

        return $codes;
    }

    /** Prüft einen Code oder Wiederherstellungscode beim Anmelden. */
    public function verifyLogin(User $user, string $code): bool
    {
        $mfa = UserMfa::query()->whereKey($user->getKey())->whereNotNull('confirmed_at')->first();
        if ($mfa === null) {
            return false;
        }
        $step = Totp::verify($mfa->secret, $code, $mfa->last_used_step);
        if ($step !== null) {
            // bedingtes Update: ein zweiter paralleler Versuch mit demselben Code scheitert
            $changed = UserMfa::query()->whereKey($user->getKey())
                ->where(fn ($q) => $q->whereNull('last_used_step')->orWhere('last_used_step', '<', $step))
                ->update(['last_used_step' => $step]);

            return $changed === 1;
        }

        return $this->useRecoveryCode($user, $code);
    }

    /** @return string[] neue Codes im Klartext; die alten werden ungültig */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->issueRecoveryCodes($user);
        $this->audit->record(AuditEventType::MfaRecoveryRegenerated, $user, [], $user);

        return $codes;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return MfaRecoveryCode::query()->where('user_id', $user->getKey())->whereNull('used_at')->count();
    }

    public function disable(User $user, ?User $actor = null): void
    {
        DB::transaction(function () use ($user) {
            MfaRecoveryCode::query()->where('user_id', $user->getKey())->delete();
            UserMfa::query()->whereKey($user->getKey())->delete();
        });
        $this->audit->record($actor !== null && $actor->getKey() !== $user->getKey() ? AuditEventType::MfaReset : AuditEventType::MfaDisabled, $user, [], $actor ?? $user);
    }

    private function useRecoveryCode(User $user, string $input): bool
    {
        $normalized = $this->normalize($input);
        if (strlen($normalized) !== 10) {
            return false;
        }
        $used = MfaRecoveryCode::query()
            ->where('user_id', $user->getKey())
            ->where('code_hash', $this->hash($normalized))
            ->whereNull('used_at')
            ->update(['used_at' => now()]);
        if ($used === 1) {
            $this->audit->record(AuditEventType::MfaRecoveryUsed, $user, ['remaining' => $this->remainingRecoveryCodes($user)], $user);
        }

        return $used === 1;
    }

    /** @return string[] */
    private function issueRecoveryCodes(User $user): array
    {
        $plain = [];
        DB::transaction(function () use ($user, &$plain) {
            MfaRecoveryCode::query()->where('user_id', $user->getKey())->delete();
            for ($i = 0; $i < (int) config('security.mfa.recovery_codes'); $i++) {
                $raw = strtolower(Str::random(10));
                $raw = preg_replace('/[^a-z0-9]/', 'x', $raw);
                $plain[] = substr($raw, 0, 5).'-'.substr($raw, 5, 5);
                MfaRecoveryCode::query()->create(['user_id' => $user->getKey(), 'code_hash' => $this->hash($raw)]);
            }
        });

        return $plain;
    }

    private function normalize(string $code): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $code) ?? '');
    }

    private function hash(string $normalized): string
    {
        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    private function qrSvg(string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }
}

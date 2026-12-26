<?php

namespace App\Actions\Users;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Enums\SystemRole;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\TemporaryAccess;
use App\Models\User;
use App\Models\UserSession;
use App\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Zeitlich begrenzter Zugang externer Prüfer (DB-099): Einladung (wie jeder Benutzer, Rolle „Externer Prüfer“, genau eine Kundenorganisation, nur lesend),
 * Ablaufdatum (höchstens `security.temporary_access_max_days`), Widerruf. Mit Ablauf oder Widerruf wird der Benutzer gesperrt und seine Sitzungen enden;
 * unabhängig davon prüft die Middleware bei jeder Anfrage das Ablaufdatum, sodass der Zugang auch ohne Job genau zur Frist endet. Der Prüfer sieht
 * weder andere Kunden noch interne Inhalte (Rolle ohne `content.view_internal`).
 */
class TemporaryAccessManager
{
    public function __construct(private readonly CreateUser $create, private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    public function invite(User $actor, Organization $organization, string $name, string $email, Locale $locale, Carbon $expiresAt, ?string $purpose): TemporaryAccess
    {
        $max = now()->addDays((int) config('security.temporary_access_max_days', 90));
        if ($expiresAt->isPast() || $expiresAt->greaterThan($max)) {
            throw ValidationException::withMessages(['expires_at' => __('users.temporary_expiry_range', ['days' => config('security.temporary_access_max_days', 90)])]);
        }

        return DB::transaction(function () use ($actor, $organization, $name, $email, $locale, $expiresAt, $purpose) {
            $user = $this->create->handle($actor, $name, $email, $locale, SystemRole::ExternalInspector->value, OrganizationScope::Assigned, [$organization->id]);
            $access = TemporaryAccess::query()->create([
                'tenant_id' => $organization->tenant_id, 'organization_id' => $organization->id, 'user_id' => $user->id, 'invited_by' => $actor->id, 'purpose' => $purpose, 'expires_at' => $expiresAt,
            ]);
            $this->audit->record(AuditEventType::TemporaryAccessInvited, $access, ['organization' => $organization->id, 'expires_at' => $expiresAt->toIso8601String()], $actor);

            return $access;
        });
    }

    public function revoke(User $actor, TemporaryAccess $access, string $reason): TemporaryAccess
    {
        if ($access->revoked_at === null) {
            $access->forceFill(['revoked_at' => now(), 'revoked_by' => $actor->id, 'revoke_reason' => $reason])->save();
            $this->end($access);
            $this->audit->record(AuditEventType::TemporaryAccessRevoked, $access, [], $actor);
        }

        return $access->refresh();
    }

    /** Abgelaufene Zugänge beenden (Befehl `access:expire-temporary`). Läuft ohne Mandantenkontext. @return int Anzahl */
    public function expireDue(): int
    {
        $n = 0;
        $rows = $this->context->runAsSystem('temporary_access.expire', fn () => TemporaryAccess::query()->whereNull('ended_at')->where('expires_at', '<=', now())->get());
        foreach ($rows as $access) {
            $this->context->runAsSystem('temporary_access.expire', function () use ($access) {
                $this->end($access);
            });
            $n++;
        }

        return $n;
    }

    /** Gültig, solange nicht widerrufen und nicht abgelaufen. Ohne Zeile (kein Prüfer-Zugang) gilt der Benutzer als nicht betroffen. */
    public function validFor(User $user): bool
    {
        $access = TemporaryAccess::query()->where('user_id', $user->id)->first();

        return $access === null || $access->state() === 'active';
    }

    private function end(TemporaryAccess $access): void
    {
        $user = User::query()->find($access->user_id);
        if ($user && $user->status !== UserStatus::Disabled) {
            $user->update(['status' => UserStatus::Disabled]);
        }
        UserSession::query()->where('user_id', $access->user_id)->delete();
        $access->forceFill(['ended_at' => now()])->save();
    }
}

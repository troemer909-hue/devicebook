<?php

namespace App\Actions\Auth;

use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Enums\Locale;
use App\Enums\OrganizationScope;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserOrganization;
use App\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Legt einen eingeladenen Benutzer im aktuellen Mandanten an und sendet den Link zum Passwort setzen.
 * Der Aufruf braucht einen Mandantenkontext; die Berechtigung prüft der Aufrufer (Rollen: Issue RBAC).
 */
class InviteUser
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  string[]  $organizationIds */
    public function handle(
        string $name,
        string $email,
        Locale $locale = Locale::De,
        OrganizationScope $scope = OrganizationScope::Assigned,
        array $organizationIds = [],
    ): User {
        $user = User::create([
            'name' => $name,
            'email' => mb_strtolower(trim($email)),
            'password' => Hash::make(Str::random(48)),   // unbenutzbar, bis die Einladung angenommen wird
            'locale' => $locale,
            'status' => UserStatus::Invited,
            'organization_scope' => $scope,
        ]);
        foreach ($organizationIds as $organizationId) {
            UserOrganization::create(['user_id' => $user->id, 'organization_id' => $organizationId]);
        }

        $this->audit->record(AuditEventType::UserInvited, $user, ['organization_scope' => $scope->value, 'organizations' => $organizationIds]);

        $token = Password::broker()->createToken($user);
        $user->notify((new InvitationNotification($token))->locale($locale->value));

        return $user;
    }
}

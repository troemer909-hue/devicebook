<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\AttemptLogin;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Auth\Mfa\MfaService;
use App\Auth\Mfa\PendingLogin;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\MfaCodeRequest;
use App\Http\Requests\Auth\PasswordConfirmRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class MfaController extends Controller
{
    public function __construct(
        private readonly MfaService $mfa,
        private readonly PendingLogin $pending,
        private readonly AttemptLogin $login,
        private readonly AuditLogger $audit,
    ) {}

    /** Zweiter Schritt der Anmeldung: Code aus der App oder Wiederherstellungscode. */
    public function verify(MfaCodeRequest $request): JsonResponse
    {
        $user = $this->pending->mode() === PendingLogin::VERIFY ? $this->pending->user() : null;
        if ($user === null || $user->isLocked()) {
            return $this->invalid();
        }
        if (! $this->mfa->verifyLogin($user, $request->string('code'))) {
            $this->audit->record(AuditEventType::MfaFailed, $user, ['phase' => 'login'], $user);
            $this->login->registerFailure($user);
            $this->pending->registerFailure();

            return $this->invalid();
        }
        $this->pending->clear();
        $this->login->complete($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response();
    }

    /** Einrichtung beginnen: für Angemeldete oder für eine angefangene Anmeldung, die die Einrichtung verlangt. */
    public function setup(Request $request): JsonResponse
    {
        $user = $this->subject();
        if ($user === null) {
            return response()->json(['message' => __('auth.mfa_session_required')], 401);
        }
        if ($this->mfa->isEnabled($user)) {
            return response()->json(['message' => __('auth.mfa_already_enabled')], 409);
        }

        return response()->json($this->mfa->begin($user));
    }

    /** Einrichtung bestätigen; zeigt die Wiederherstellungscodes einmalig. */
    public function confirm(MfaCodeRequest $request): JsonResponse
    {
        $user = $this->subject();
        if ($user === null) {
            return response()->json(['message' => __('auth.mfa_session_required')], 401);
        }
        $codes = $this->mfa->confirm($user, $request->string('code'));
        if ($codes === null) {
            $this->pending->registerFailure();

            return $this->invalid();
        }
        $payload = ['recovery_codes' => $codes];
        if ($this->pending->mode() === PendingLogin::SETUP) {
            $this->pending->clear();
            $this->login->complete($user);
            $request->session()->regenerate();
            $payload['user'] = (new UserResource($user))->resolve();
        }

        return response()->json($payload);
    }

    public function regenerateRecoveryCodes(PasswordConfirmRequest $request): JsonResponse
    {
        $user = $request->user();
        if (! $this->mfa->isEnabled($user) || ! Hash::check($request->string('password'), $user->password)) {
            return response()->json(['message' => __('auth.mfa_confirm_failed')], 422);
        }

        return response()->json(['recovery_codes' => $this->mfa->regenerateRecoveryCodes($user)]);
    }

    /** Eigenen zweiten Faktor ausschalten (nur, wenn keine Rolle ihn verlangt). */
    public function disable(PasswordConfirmRequest $request): JsonResponse
    {
        $user = $request->user();
        if ($user->requiresMfa()) {
            return response()->json(['message' => __('auth.mfa_required_by_role')], 403);
        }
        if (! Hash::check($request->string('password'), $user->password)) {
            return response()->json(['message' => __('auth.mfa_confirm_failed')], 422);
        }
        $this->mfa->disable($user);

        return response()->json(null, 204);
    }

    /** Zurücksetzen durch einen Administrator (z. B. Gerät verloren); der Benutzer richtet ihn neu ein. */
    public function reset(Request $request, User $user): JsonResponse
    {
        $this->authorize('update', $user);
        $this->mfa->disable($user, $request->user());

        return response()->json(null, 204);
    }

    private function subject(): ?User
    {
        $authenticated = Auth::guard('web')->user();
        if ($authenticated instanceof User) {
            return $authenticated;
        }

        return $this->pending->mode() === PendingLogin::SETUP ? $this->pending->user() : null;
    }

    private function invalid(): JsonResponse
    {
        return response()->json(['message' => __('auth.mfa_invalid')], 422);
    }
}

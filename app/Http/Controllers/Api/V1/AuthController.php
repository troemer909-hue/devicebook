<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\AttemptLogin;
use App\Actions\Auth\ChangePassword;
use App\Actions\Auth\LoginOutcome;
use App\Actions\Auth\ResetUserPassword;
use App\Audit\AuditEventType;
use App\Audit\AuditLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;

class AuthController extends Controller
{
    public function login(LoginRequest $request, AttemptLogin $attempt): JsonResponse
    {
        $outcome = $attempt->attempt($request->string('email'), $request->string('password'));

        if ($outcome->status === LoginOutcome::FAILED) {
            return response()->json(['message' => __('auth.failed')], 422);
        }
        $request->session()->regenerate();

        return match ($outcome->status) {
            LoginOutcome::MFA_REQUIRED => response()->json(['mfa_required' => true]),
            LoginOutcome::MFA_SETUP_REQUIRED => response()->json(['mfa_setup_required' => true]),
            default => (new UserResource($outcome->user))->response(),
        };
    }

    public function logout(Request $request, AuditLogger $audit): JsonResponse
    {
        $audit->record(AuditEventType::Logout, $request->user());
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(null, 204);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        // Antwort immer gleich, unabhängig davon, ob die Adresse bekannt ist.
        Password::sendResetLink(['email' => mb_strtolower(trim($request->string('email')))]);

        return response()->json(['message' => __('auth.reset_sent')], 202);
    }

    public function resetPassword(ResetPasswordRequest $request, ResetUserPassword $reset): JsonResponse
    {
        $ok = $reset->handle($request->string('email'), $request->string('token'), $request->string('password'));

        if (! $ok) {
            return response()->json(['message' => __('auth.reset_failed')], 422);
        }

        return response()->json(['message' => __('auth.reset_ok')]);
    }

    public function changePassword(ChangePasswordRequest $request, ChangePassword $change): JsonResponse
    {
        $change->handle($request->user(), $request->string('password'), $request->hasSession() ? $request->session()->getId() : null);

        return response()->json(['message' => __('auth.password_changed')]);
    }
}

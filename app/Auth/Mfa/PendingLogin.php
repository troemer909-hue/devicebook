<?php

namespace App\Auth\Mfa;

use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;

/**
 * Angefangene Anmeldung: Passwort stimmt, zweiter Faktor fehlt noch. Der Benutzer ist in dieser Phase
 * NICHT angemeldet; nur die Sitzung merkt sich, für wen der zweite Faktor erwartet wird.
 */
class PendingLogin
{
    public const VERIFY = 'verify';

    public const SETUP = 'setup';

    /**
     * Die Sitzung wird erst bei Bedarf geholt: Der Controller (und damit diese Klasse) wird vor der Sitzungs-Middleware
     * erzeugt, ein im Konstruktor gehaltenes Objekt kann daher eine andere Instanz sein als die der Anfrage.
     */
    private function session(): Session
    {
        return request()->hasSession() ? request()->session() : app('session.store');
    }

    public function begin(User $user, string $mode): void
    {
        $this->session()->put('mfa_pending', ['user' => $user->getKey(), 'mode' => $mode, 'at' => now()->timestamp, 'attempts' => 0]);
    }

    /** @return array{user: string, mode: string, at: int, attempts: int}|null */
    private function data(): ?array
    {
        $d = $this->session()->get('mfa_pending');
        if (! is_array($d) || now()->timestamp - $d['at'] > (int) config('security.mfa.pending_minutes') * 60) {
            $this->clear();

            return null;
        }

        return $d;
    }

    public function mode(): ?string
    {
        return $this->data()['mode'] ?? null;
    }

    public function user(): ?User
    {
        $d = $this->data();
        if ($d === null) {
            return null;
        }
        /** @var StatefulGuard $guard */
        $guard = Auth::guard('web');

        return $guard->getProvider()->retrieveById($d['user']); // ohne Mandantenfilter, wie bei der Anmeldung
    }

    /** Zählt einen Fehlversuch; false = Grenze erreicht, Anmeldung verworfen. */
    public function registerFailure(): bool
    {
        $d = $this->data();
        if ($d === null) {
            return false;
        }
        $d['attempts']++;
        if ($d['attempts'] >= (int) config('security.mfa.max_attempts')) {
            $this->clear();

            return false;
        }
        $this->session()->put('mfa_pending', $d);

        return true;
    }

    public function clear(): void
    {
        $this->session()->forget('mfa_pending');
    }
}

<?php

namespace Tests\Concerns;

/** Simuliert einen SPA-Browser mit Cookie-Sitzung (Datenbank-Sitzungstreiber vorausgesetzt). */
trait SimulatesSpaBrowser
{
    /** @var array<string,string> Cookies der "Browser"-Sitzung */
    protected array $cookies = [];

    /** Simuliert die SPA: Cookies werden zwischen Anfragen mitgeführt. */
    /** Neuer Browser: alle Cookies verwerfen (auch die vom Test-Client gemerkten). */
    protected function newBrowser(): void
    {
        $this->cookies = [];
        $this->defaultCookies = [];
    }

    protected function call_api(string $method, string $uri, array $data = [])
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->forgetDrivers();
        $this->app->forgetInstance('session.store'); // wie ein neuer Browser-Request: nur Cookie, kein Speicher im Prozess
        $this->context()->clear();
        // Der Test-Client sendet Cookies bei JSON-Anfragen nur mit withCredentials().
        $request = $this->withHeaders(['Referer' => 'http://localhost', 'Origin' => 'http://localhost'])->withCredentials();
        foreach ($this->cookies as $name => $value) {
            $request = $request->withCookie($name, $value);
        }
        $response = $request->json($method, $uri, $data);
        $sessionCookie = $response->getCookie(config('session.cookie'));
        if ($sessionCookie !== null) {
            $this->cookies[config('session.cookie')] = $sessionCookie->getValue(); // entschlüsselt
        }

        return $response;
    }
}

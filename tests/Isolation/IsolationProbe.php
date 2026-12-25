<?php

namespace Tests\Isolation;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Testing\TestResponse;

/**
 * Probt eine Route mit Benutzern, die keinen Zugriff haben dürfen (anderer Mandant, anderer Kunde),
 * gegen echte IDs aus Mandant A / Kunde A. Erlaubt sind nur 401/403/404/422-Antworten ohne die Kennung der Fremddaten.
 */
final class IsolationProbe
{
    public const DENIED = [401, 403, 404, 422];

    /** @return string[] Schlüssel aller API-Routen, "METHODE uri" */
    public static function apiRoutes(): array
    {
        $keys = [];
        foreach (RouteFacade::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $keys[] = "$method {$route->uri()}";
            }
        }
        sort($keys);

        return $keys;
    }

    /** @return string[] */
    public static function parameterNames(Route $route): array
    {
        return $route->parameterNames();
    }

    /**
     * @param  callable(string $method, string $uri): TestResponse  $call  Aufruf als anzugreifender Benutzer
     * @param  array<string, string>  $foreignIds  Parametername → ID aus dem fremden Datenbestand
     * @param  string[]  $markers  Zeichenketten, die nie in der Antwort stehen dürfen (Namen/IDs der Fremddaten)
     * @return string[] Verstöße
     */
    public static function violations(Route $route, string $method, array $foreignIds, array $markers, callable $call, string $who): array
    {
        $uri = $route->uri();
        foreach ($foreignIds as $name => $id) {
            $uri = str_replace(['{'.$name.'}', '{'.$name.'?}'], $id, $uri);
        }
        $response = $call($method, '/'.$uri);
        $out = [];
        if (! in_array($response->getStatusCode(), self::DENIED, true)) {
            $out[] = "$who: $method /{$route->uri()} lieferte {$response->getStatusCode()} statt 401/403/404/422";
        }
        $body = (string) $response->getContent();
        foreach ($markers as $marker) {
            if ($marker !== '' && str_contains($body, $marker)) {
                $out[] = "$who: $method /{$route->uri()} verrät Fremddaten ($marker)";
            }
        }

        return $out;
    }
}

<?php

namespace Tests\Feature\Security;

use App\Logging\RedactLogContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Tests\TestCase;

class SecurityBaselineTest extends TestCase
{
    use RefreshDatabase;

    public function test_sicherheitsheader_auf_api_und_seite(): void
    {
        foreach (['/api/v1/health', '/'] as $uri) {
            $r = $this->get($uri, ['Accept' => 'application/json']);
            $r->assertHeader('X-Content-Type-Options', 'nosniff');
            $r->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $r->assertHeader('X-Frame-Options', 'DENY');
            $this->assertStringContainsString("frame-ancestors 'none'", $r->headers->get('Content-Security-Policy'));
            $this->assertStringContainsString("default-src 'self'", $r->headers->get('Content-Security-Policy'));
            $this->assertStringContainsString("script-src 'self'", $r->headers->get('Content-Security-Policy'));
            $this->assertStringNotContainsString("script-src 'self' 'unsafe", $r->headers->get('Content-Security-Policy'), 'keine Inline-Skripte');
            $this->assertStringContainsString("object-src 'none'", $r->headers->get('Content-Security-Policy'));
        }
        $this->get('/api/v1/health')->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_hsts_nur_ueber_https_und_wenn_aktiv(): void
    {
        config(['security.headers.hsts' => true]);
        $this->get('http://localhost/api/v1/health')->assertHeaderMissing('Strict-Transport-Security');
        $r = $this->get('https://localhost/api/v1/health');
        $this->assertStringContainsString('max-age=31536000', $r->headers->get('Strict-Transport-Security'));
        $this->assertStringContainsString('includeSubDomains', $r->headers->get('Strict-Transport-Security'));
        config(['security.headers.hsts' => false]);
        $this->get('https://localhost/api/v1/health')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_sitzungs_cookie_ist_httponly_und_samesite(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
        $cookie = $this->get('/sanctum/csrf-cookie')->getCookie('XSRF-TOKEN');
        $this->assertNotNull($cookie);
        $this->assertSame('lax', $cookie->getSameSite());
        // Produktion: secure standardmäßig an (Prüfung der Konfigurationsvorgabe)
        $this->assertStringContainsString("env('APP_ENV') === 'production'", file_get_contents(config_path('session.php')));
    }

    public function test_fremde_urspruenge_sind_nicht_erlaubt(): void
    {
        $r = $this->call('OPTIONS', '/api/v1/health', [], [], [], [
            'HTTP_ORIGIN' => 'https://fremd.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $this->assertNull($r->headers->get('Access-Control-Allow-Origin'));

        $r = $this->getJson('/api/v1/health', ['Origin' => 'https://fremd.example']);
        $this->assertNull($r->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_erlaubter_ursprung_nur_wenn_konfiguriert(): void
    {
        config(['cors.allowed_origins' => ['https://app.example']]);
        $r = $this->call('OPTIONS', '/api/v1/health', [], [], [], [
            'HTTP_ORIGIN' => 'https://app.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);
        $this->assertSame('https://app.example', $r->headers->get('Access-Control-Allow-Origin'));
        $this->assertSame('true', $r->headers->get('Access-Control-Allow-Credentials'));
    }

    public function test_fehlerantworten_enthalten_keine_internen_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/_test/boom', fn () => throw new \RuntimeException('Datenbankpasswort=geheim in /var/www/app'))->middleware('access:public');

        $r = $this->getJson('/api/_test/boom')->assertStatus(500);
        $body = $r->getContent();
        $this->assertStringNotContainsString('geheim', $body);
        $this->assertStringNotContainsString('/var/www', $body);
        $this->assertStringNotContainsString('trace', $body);
        $this->assertStringNotContainsString('RuntimeException', $body);

        $nf = $this->getJson('/api/v1/gibt-es-nicht')->assertNotFound();
        $this->assertStringNotContainsString('vendor/', $nf->getContent());
    }

    public function test_logging_ohne_geheimnisse(): void
    {
        $handler = new TestHandler;
        $logger = new Logger('test', [$handler], [new RedactLogContext]);
        $logger->log(Level::Error, 'Anmeldung', [
            'email' => 'a@example.test',
            'password' => 'GEHEIMNIS1',
            'nested' => ['api_token' => 'GEHEIMNIS2', 'ok' => 'sichtbar'],
            'Authorization' => 'Bearer GEHEIMNIS3',
        ]);
        $record = $handler->getRecords()[0];
        $dump = json_encode($record->context);
        $this->assertStringNotContainsString('GEHEIMNIS', $dump);
        $this->assertStringContainsString('sichtbar', $dump);
        $this->assertSame('[redacted]', $record->context['password']);
    }

    public function test_logkanaele_nutzen_die_bereinigung(): void
    {
        foreach (['single', 'daily', 'monthly'] as $channel) {
            $this->assertContains(RedactLogContext::class, config("logging.channels.$channel.tap"), $channel);
        }
    }

    public function test_ratenbegrenzung_login_ist_wirksam_und_konfigurierbar(): void
    {
        config(['security.rate_limits.login' => 3]);
        RateLimiter::clear('x');
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'falsch'])->assertStatus(422);
        }
        $r = $this->postJson('/api/v1/auth/login', ['email' => 'x@example.test', 'password' => 'falsch'])->assertStatus(429);
        $this->assertNotNull($r->headers->get('Retry-After'));
    }

    public function test_ratenbegrenzung_passwort_reset_und_allgemeine_api(): void
    {
        config(['security.rate_limits.password_reset' => 2]);
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/v1/auth/password/forgot', ['email' => 'x@example.test'])->assertStatus(202);
        }
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'x@example.test'])->assertStatus(429);

        Cache::flush(); // Zähler zurücksetzen
        config(['security.rate_limits.api' => 3]);
        for ($i = 0; $i < 3; $i++) {
            $this->getJson('/api/v1/health')->assertOk();
        }
        $this->getJson('/api/v1/health')->assertStatus(429);
    }

    public function test_qr_begrenzung_ist_definiert(): void
    {
        $this->assertNotNull(RateLimiter::limiter('qr'));
        $this->assertSame(30, RateLimiter::limiter('qr')(request())->maxAttempts);
    }

    public function test_sicherheitspruefung_der_umgebung(): void
    {
        $this->assertSame(1, Artisan::call('security:check'), 'Testumgebung ist bewusst nicht produktionssicher');
        config([
            'app.debug' => false, 'app.url' => 'https://devicebook.example', 'session.secure' => true,
            'security.headers.hsts' => true, 'queue.default' => 'database', 'mail.default' => 'smtp',
        ]);
        $this->assertSame(0, Artisan::call('security:check'), Artisan::output());
        config(['app.debug' => true]);
        $this->assertSame(1, Artisan::call('security:check'));
        $this->assertStringContainsString('[FEHLT] APP_DEBUG', Artisan::output());
    }
}

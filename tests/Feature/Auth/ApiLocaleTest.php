<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenancy;
use Tests\TestCase;

/** API-Fehlermeldungen erscheinen in der Sprache des Benutzers bzw. des Accept-Language-Headers (DB-030). */
class ApiLocaleTest extends TestCase
{
    use InteractsWithTenancy, RefreshDatabase;

    public function test_validierungsfehler_je_accept_language(): void
    {
        $expected = ['de' => 'ist erforderlich', 'en' => 'is required', 'ru' => 'обязательно', 'tr' => 'zorunludur'];
        foreach ($expected as $locale => $needle) {
            $msg = $this->withHeaders(['Accept-Language' => $locale])->postJson('/api/v1/auth/login', [])->assertStatus(422)->json('errors.email.0');
            $this->assertStringContainsString($needle, $msg, $locale);
            $this->assertStringNotContainsString('validation.', $msg);
        }
    }

    public function test_feldnamen_sind_uebersetzt(): void
    {
        $msg = $this->withHeaders(['Accept-Language' => 'en'])->postJson('/api/v1/auth/login', [])->json('errors.email.0');
        $this->assertStringContainsString('email address', $msg);
    }

    public function test_benutzersprache_schlaegt_den_header(): void
    {
        $this->actingAsSystem();
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create(['tenant_id' => $tenant->id, 'locale' => 'ru']);
        $this->context()->leaveSystem();
        $this->context()->clear();

        $this->actingAs($user, 'web')->withHeaders(['Accept-Language' => 'en'])
            ->postJson('/api/v1/auth/password/change', [])->assertStatus(422);
        $msg = $this->actingAs($user, 'web')->withHeaders(['Accept-Language' => 'en'])
            ->postJson('/api/v1/auth/password/change', [])->json('errors.password.0')
            ?? $this->actingAs($user, 'web')->postJson('/api/v1/auth/password/change', [])->json('message');
        $this->assertMatchesRegularExpression('/[а-я]/u', (string) $msg, 'Meldung in Benutzersprache (ru)');
    }
}

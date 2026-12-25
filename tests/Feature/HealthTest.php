<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_api_health_liefert_status_ok(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('app', 'DeviceBook');
    }

    public function test_unbekannter_api_pfad_liefert_json_404(): void
    {
        $this->getJson('/api/v1/gibt-es-nicht')->assertNotFound();
    }
}

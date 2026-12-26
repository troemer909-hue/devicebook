<?php

namespace Tests\Support;

use App\Integrations\Bizzify\BizzifyClient;
use App\Integrations\Bizzify\BizzifyUnavailable;

/** Test-Adapter für Bizzify: feste Antworten, Fehler schaltbar, jeder Aufruf wird festgehalten. */
class FakeBizzifyClient implements BizzifyClient
{
    /** @var array<int, array{id: string, name: string}> */
    public array $contacts = [];

    /** @var array<int, array<string, ?string>> */
    public array $serials = [];

    /** @var array<int, array<string, mixed>> */
    public array $feedback = [];

    public bool $down = false;

    public function contacts(string $query): array
    {
        $this->check();

        return $this->contacts;
    }

    public function serialNumbers(): array
    {
        $this->check();

        return $this->serials;
    }

    public function sendServiceFeedback(array $payload): string
    {
        $this->check();
        $this->feedback[] = $payload;

        return 'fb-'.count($this->feedback);
    }

    private function check(): void
    {
        if ($this->down) {
            throw new BizzifyUnavailable('unreachable');
        }
    }
}

<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;
use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/** Als `tap` an Log-Kanäle gehängt: Werte geheimer Felder gelangen nie ins Log (Konzept 17.5). */
class RedactLogContext implements ProcessorInterface
{
    private const NEEDLES = ['password', 'passwort', 'token', 'secret', 'authorization', 'cookie', 'recovery', 'otp', 'api_key', 'apikey', 'credential'];

    public function __invoke(mixed $logger = null): mixed
    {
        // Als Tap: Prozessor am Kanal anmelden. Als Prozessor: Datensatz bereinigen.
        if ($logger instanceof LogRecord) {
            return $logger->with(context: $this->scrub($logger->context), extra: $this->scrub($logger->extra));
        }
        $monolog = $logger instanceof Logger ? $logger->getLogger() : $logger;
        if ($monolog instanceof Monolog) {
            $monolog->pushProcessor($this);
        }

        return null;
    }

    /** @param  array<mixed>  $data */
    private function scrub(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSecret($key)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->scrub($value);
            }
        }

        return $data;
    }

    private function isSecret(string $key): bool
    {
        $key = mb_strtolower($key);
        foreach (self::NEEDLES as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }
}

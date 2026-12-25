<?php

namespace App\Console\Commands;

use App\Models\MailLog;
use Illuminate\Console\Command;

class MailLogList extends Command
{
    protected $signature = 'mail:log {--failed : nur fehlgeschlagene} {--limit=50}';

    protected $description = 'Versandprotokoll der E-Mails anzeigen (ohne Adressen und Inhalte)';

    public function handle(): int
    {
        $rows = MailLog::query()
            ->when($this->option('failed'), fn ($q) => $q->where('status', 'failed'))
            ->orderByDesc('id')->limit((int) $this->option('limit'))->get();
        $this->table(['Zeit', 'Vorlage', 'Sprache', 'Status', 'Fehler'], $rows->map(fn (MailLog $r) => [
            $r->created_at, $r->template, $r->locale ?? '-', $r->status, $r->error ?? '',
        ])->all());

        return self::SUCCESS;
    }
}

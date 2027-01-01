<?php

namespace App\Console\Commands;

use App\Models\AuditEvent;
use Illuminate\Console\Command;

class PruneAuditEvents extends Command
{
    protected $signature = 'audit:prune';

    protected $description = 'Delete lines of the audit trail older than '.AuditEvent::KEEP_DAYS.' days (card 7113)';

    public function handle(): int
    {
        $deleted = AuditEvent::where('created_at', '<', now()->subDays(AuditEvent::KEEP_DAYS))->delete();

        $this->info("Deleted {$deleted} line(s).");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\AuditEvent;
use Illuminate\Console\Command;

class ListAuditEvents extends Command
{
    protected $signature = 'audit:list
        {--user= : Only what this account id did or what was done to it}
        {--event= : Only events that start with this, such as admin. or sign-in}
        {--days=7 : How far back}
        {--limit=100 : The newest so many}';

    protected $description = 'Show the audit trail: what admins did and what happened to accounts (card 7113)';

    public function handle(): int
    {
        $user = $this->option('user');
        $event = $this->option('event');

        $rows = AuditEvent::query()
            ->where('created_at', '>=', now()->subDays((int) $this->option('days')))
            ->when($user !== null, fn ($query) => $query->where(fn ($query) => $query->where('user_id', (int) $user)->orWhere('actor_id', (int) $user)))
            ->when($event !== null, fn ($query) => $query->where('event', 'like', addcslashes((string) $event, '%_\\').'%'))
            ->orderByDesc('id')
            ->limit((int) $this->option('limit'))
            ->get();

        $this->table(['When (UTC)', 'Event', 'Account', 'By admin', 'Subject', 'Details'], $rows->map(fn (AuditEvent $row): array => [
            $row->created_at->utc()->format('Y-m-d H:i:s'),
            $row->event,
            $row->user_id,
            $row->actor_id,
            $row->subject,
            $row->details === null ? '' : json_encode($row->details),
        ])->all());

        return self::SUCCESS;
    }
}

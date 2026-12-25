<?php

namespace App\Console\Commands;

use App\Services\AccountDeletionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class EraseClosedAccounts extends Command
{
    protected $signature = 'accounts:erase-closed';

    protected $description = 'Erase accounts that their owners closed '.AccountDeletionService::GRACE_DAYS.' days ago (card 6697)';

    public function handle(AccountDeletionService $accounts): int
    {
        $erased = 0;
        $failed = 0;

        foreach ($accounts->due() as $id) {
            try {
                $erased += $accounts->erase($id) ? 1 : 0;
            } catch (Throwable $e) {
                // One that fails must not keep the others; it is tried again tomorrow.
                $failed++;
                report($e);
            }
        }

        if ($erased > 0) {
            Log::info('Closed accounts erased', ['count' => $erased]);
        }
        $this->info("Erased {$erased} closed account(s), {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}

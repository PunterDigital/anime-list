<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * For once, by hand: never put this in the schedule, a migration or the deploy script.
 */
class EraseOldDeletedAccounts extends Command
{
    protected $signature = 'accounts:erase-old-deleted
        {--erase= : Erase them for good. Give the number of accounts that the list shows}';

    protected $description = 'List the accounts an admin deleted before '.AccountDeletionService::OLD_DELETED_BEFORE.', and erase them when asked to (card 7108)';

    public function handle(AccountDeletionService $accounts): int
    {
        $users = $accounts->oldDeleted();
        $count = $users->count();

        $this->table(['Account', 'Username', 'Deleted (UTC)', 'Titles on the list'], $users->map(fn (User $user): array => [
            $user->id,
            $user->username,
            $user->deleted_at->utc()->format('Y-m-d H:i'),
            $user->anime_list_count,
        ])->all());
        $this->info("{$count} account(s) that an admin deleted before ".AccountDeletionService::OLD_DELETED_BEFORE.'.');

        $erase = $this->option('erase');
        if ($erase === null) {
            $this->info('Nothing was erased. To erase exactly these for good: php artisan accounts:erase-old-deleted --erase='.$count);

            return self::SUCCESS;
        }
        if ($erase !== (string) $count) {
            $this->error("Nothing was erased: the list has {$count} account(s), not \"{$erase}\". Read it again first.");

            return self::FAILURE;
        }

        $erased = [];
        $failed = 0;
        foreach ($users as $user) {
            try {
                if ($accounts->eraseOldDeleted($user->id)) {
                    $erased[] = $user->id;
                }
            } catch (Throwable $e) {
                $failed++;
                report($e);
            }
        }

        if ($erased !== []) {
            Log::info('Old deleted accounts erased', ['accounts' => $erased]);
        }
        $this->info('Erased '.count($erased)." account(s), {$failed} failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}

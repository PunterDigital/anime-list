<?php

namespace App\Console\Commands;

use App\Services\CloseTitleSearch;
use Illuminate\Console\Command;

/** Card 6680: the title words that "Did you mean ...?" chooses from. */
class RefreshSearchWords extends Command
{
    protected $signature = 'search:refresh-words';

    protected $description = 'Collect the words of all listable titles for search suggestions';

    public function handle(CloseTitleSearch $search): int
    {
        $words = $search->refreshWords();
        $this->info(array_sum(array_map(count(...), $words)).' words');

        return self::SUCCESS;
    }
}

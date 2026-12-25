<?php

namespace App\Services;

use App\Models\Anime;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * "Did you mean ...?" for a search that found nothing (card 6680).
 *
 * MySQL can't look words up by likeness without another service, so the words of all titles are
 * kept in the cache, per word length, with the anime that have them. The search takes the
 * closest words and the anime that have one for each, so it never reads the whole table.
 */
class CloseTitleSearch
{
    /** Shorter words have too many neighbours: "no" and "of" are left out of the second search. */
    private const MIN_LENGTH = 4;

    private const MAX_LENGTH = 24;

    private const CANDIDATES = 20;

    /** The most popular anime kept per word; only words like "season" have more. */
    private const ANIME_PER_WORD = 300;

    /** search:refresh-words renews the list every day; this outlives one missed run. */
    private const TTL = 60 * 60 * 50;

    /** @return array{query: string, anime: Collection<int, Anime>}|null */
    public function find(string $text, int $limit = 5): ?array
    {
        $words = array_slice(array_unique(array_filter(explode(' ', Anime::normalizeSearchText($text)))), 0, 6);
        $long = array_filter($words, fn (string $word) => strlen($word) >= self::MIN_LENGTH && strlen($word) <= self::MAX_LENGTH && $this->isLatin($word));
        if ($long === []) {
            return null;
        }

        // One wrong letter first. Two only when that finds nothing, or "friern" would lead to
        // the more popular "friends".
        foreach ([1, 2] as $distance) {
            $groups = array_map(fn (string $word) => $this->near($word, $distance), array_combine($long, $long));
            $ids = null;
            foreach ($groups as $group) {
                $having = array_flip(explode(',', implode(',', $group)));
                $ids = $ids === null ? $having : array_intersect_key($ids, $having);
            }
            unset($ids['']);
            if (! $ids) {
                continue;
            }

            $anime = Anime::query()->safeForWork()->visible()->whereKey(array_keys($ids))
                ->orderByDesc('popularity')->orderBy('id')->limit($limit)->get();
            if ($anime->isNotEmpty()) {
                return ['query' => $this->corrected($words, $groups, (string) $anime->first()->search_text), 'anime' => $anime];
            }
        }

        return null;
    }

    /**
     * The search as it should have been typed, for the best match.
     *
     * @param  array<string>  $words
     * @param  array<array<string, string>>  $groups
     */
    private function corrected(array $words, array $groups, string $searchText): string
    {
        $fixed = [];
        foreach ($words as $word) {
            foreach (isset($groups[$word]) ? array_keys($groups[$word]) : [$word] as $candidate) {
                $candidate = (string) $candidate;
                if (str_contains($searchText, $candidate)) {
                    $fixed[] = $candidate;
                    break;
                }
            }
        }

        return implode(' ', $fixed);
    }

    /**
     * Title words at most `$distance` typing mistakes away, closest first, with their anime ids.
     *
     * @return array<string, string>
     */
    private function near(string $word, int $distance): array
    {
        $length = strlen($word);
        // Two mistakes in a short word make another word.
        $distance = $length < 6 ? 1 : $distance;

        $found = [];
        $ids = [];
        foreach ($this->words(range(max(self::MIN_LENGTH, $length - $distance), min(self::MAX_LENGTH, $length + $distance))) as $list) {
            // A word that titles have needs no correcting, unless nothing else worked.
            if ($distance === 1 && isset($list[$word])) {
                return [$word => $list[$word]];
            }
            foreach ($list as $candidate => $anime) {
                $candidate = (string) $candidate;
                $mistakes = levenshtein($word, $candidate);
                if ($mistakes === 2 && $this->isSwap($word, $candidate)) {
                    $mistakes = 1;
                }
                if ($mistakes <= $distance) {
                    $found[$candidate] = $mistakes;
                    $ids[$candidate] = $anime;
                }
            }
        }
        asort($found);

        return array_replace(array_slice($found, 0, self::CANDIDATES, true), array_intersect_key($ids, array_slice($found, 0, self::CANDIDATES, true)));
    }

    /** "naurto": two letters that changed places are one mistake. */
    private function isSwap(string $a, string $b): bool
    {
        if (strlen($a) !== strlen($b)) {
            return false;
        }
        $at = strspn($a ^ $b, "\0");

        return substr($a, $at, 2) === strrev(substr($b, $at, 2)) && substr($a, $at + 2) === substr($b, $at + 2);
    }

    private function isLatin(string $word): bool
    {
        return preg_match('/^[a-z0-9]+$/', $word) === 1;
    }

    /**
     * @param  list<int>  $lengths
     * @return list<array<string, string>> word => ids of the anime with it, "12,7"
     */
    private function words(array $lengths): array
    {
        $lists = Cache::many(array_map(self::key(...), $lengths));
        if (in_array(null, $lists, true)) {
            $all = $this->refreshWords();

            return array_map(fn (int $length) => $all[$length], $lengths);
        }

        return array_values($lists);
    }

    /** @return array<int, array<string, string>> */
    public function refreshWords(): array
    {
        $words = array_fill(self::MIN_LENGTH, self::MAX_LENGTH - self::MIN_LENGTH + 1, []);

        // Most popular first, so a word keeps its best known anime.
        $titles = Anime::query()->safeForWork()->visible()->toBase()->select(['id', 'search_text'])->orderByDesc('popularity')->cursor();
        foreach ($titles as $anime) {
            foreach (array_unique(explode(' ', (string) $anime->search_text)) as $word) {
                $length = strlen($word);
                if (isset($words[$length]) && ! ctype_digit($word) && $this->isLatin($word) && count($words[$length][$word] ?? []) < self::ANIME_PER_WORD) {
                    $words[$length][$word][] = $anime->id;
                }
            }
        }
        // One string per word: a fifth of the size, and quicker to read back.
        $words = array_map(fn (array $list) => array_map(fn (array $ids) => implode(',', $ids), $list), $words);

        Cache::putMany(collect($words)->mapWithKeys(fn (array $list, int $length) => [self::key($length) => $list])->all(), self::TTL);

        return $words;
    }

    private static function key(int $length): string
    {
        return "search:words:v1:{$length}";
    }
}

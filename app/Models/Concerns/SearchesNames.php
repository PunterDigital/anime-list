<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait SearchesNames
{
    /** @return list<string> the columns that hold a name */
    abstract protected function nameColumns(): array;

    /** Every word of the search, in any order: "Hanazawa Kana" is Kana Hanazawa (card 6680). */
    public function scopeSearchName(Builder $query, string $search): Builder
    {
        $words = array_slice(preg_split('/[\s,]+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 10);
        foreach ($words as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(function (Builder $q) use ($like) {
                foreach ($this->nameColumns() as $column) {
                    $q->orWhere($column, 'like', $like);
                }
            });
        }

        return $query;
    }
}

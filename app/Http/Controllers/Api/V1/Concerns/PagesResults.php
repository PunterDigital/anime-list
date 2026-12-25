<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/**
 * Lists come in pages of `per_page`, with the same `total` and `meta` as /api/v1/list.
 * A page past the end is an empty one, not a redirect as on the site.
 */
trait PagesResults
{
    /** @return array<string, list<string>> */
    protected function pageRules(int $max = 100): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', "max:{$max}"],
        ];
    }

    protected function perPage(Request $request, int $default = 24): int
    {
        return $request->integer('per_page') ?: $default;
    }

    /**
     * @param  array<int, mixed>  $data
     * @return array{data: array<int, mixed>, total: int, meta: array{current_page: int, last_page: int, per_page: int}}
     */
    protected function pageOf(LengthAwarePaginator $page, array $data): array
    {
        return [
            'data' => $data,
            'total' => $page->total(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
            ],
        ];
    }
}

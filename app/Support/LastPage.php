<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Exceptions\HttpResponseException;

final class LastPage
{
    /** ?page=99999 used to say that nothing was found (card 6693): go to the last page that exists. */
    public static function orRedirect(LengthAwarePaginator $paginator): void
    {
        if ($paginator->currentPage() > $paginator->lastPage()) {
            throw new HttpResponseException(redirect()->to($paginator->url($paginator->lastPage())));
        }
    }
}

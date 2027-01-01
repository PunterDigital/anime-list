<?php

namespace App\Casts;

use App\Support\AniListValue;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A colour as #rrggbb, or null (card 7156). It ends up in a style.
 *
 * @implements CastsAttributes<string|null, mixed>
 */
class HexColor implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return AniListValue::color($value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return AniListValue::color($value);
    }
}

<?php

namespace App\Casts;

use App\Support\AniListValue;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * An http(s) address that ends up in a link, or null (card 7156).
 *
 * @implements CastsAttributes<string|null, mixed>
 */
class WebAddress implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return AniListValue::url($value, 1024);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return AniListValue::url($value, 1024);
    }
}

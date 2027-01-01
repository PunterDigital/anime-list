<?php

namespace App\Http\Requests\Api\V1;

use App\Support\NewApiToken;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IssueTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:120'],
            // Left out, the token can read and change the list, as before card 7145.
            'abilities' => ['sometimes', 'array', 'min:1', 'max:2'],
            'abilities.*' => ['string', Rule::in(NewApiToken::ABILITIES)],
        ];
    }
}

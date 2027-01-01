<?php

namespace App\Http\Requests;

use App\Support\NewApiToken;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateApiTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'abilities' => ['required', 'array', 'min:1', 'max:2'],
            'abilities.*' => ['string', Rule::in(NewApiToken::ABILITIES)],
        ];
    }
}

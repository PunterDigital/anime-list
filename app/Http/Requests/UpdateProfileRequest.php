<?php

namespace App\Http\Requests;

use App\Support\EmailProof;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower($this->input('email'))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'username' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[a-zA-Z0-9_-]+$/',
                Rule::unique('users')->ignore($this->user()->id),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                // With confirming on (card 7150) the form doesn't say who has an account: the owner of the address hears it by email.
                ...(EmailProof::on() ? [] : [Rule::unique('users')->ignore($this->user()->id)]),
            ],
            // A new email address needs the current password (card 5529).
            'current_password' => [
                'bail',
                Rule::requiredIf(fn () => $this->changesEmail()),
                'nullable',
                'string',
                'current_password',
            ],
            'bio' => ['nullable', 'string', 'max:1000'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'avatar_url' => ['nullable', 'url:https', 'max:2048'],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.required' => 'Enter your current password to change your email address.',
        ];
    }

    public function changesEmail(): bool
    {
        // Anything but text is refused by the rules for the email itself.
        $email = $this->input('email');

        return mb_strtolower(trim(is_string($email) ? $email : '')) !== mb_strtolower((string) $this->user()->email);
    }
}

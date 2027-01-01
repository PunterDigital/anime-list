<?php

namespace App\Http\Requests;

use App\Rules\ValidTurnstileToken;
use App\Services\TurnstileVerifier;
use App\Support\EmailProof;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class StoreContactMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Without a working captcha, signed-out visitors can't send anything (card 7134). */
    protected function prepareForValidation(): void
    {
        if ($this->requiresCaptcha() && ! app(TurnstileVerifier::class)->isConfigured()) {
            Log::error('The contact form is closed for signed-out visitors: the Turnstile keys are missing, or they are the test keys.');

            throw ValidationException::withMessages([
                'turnstile_token' => $this->user() === null
                    ? 'The contact form is closed for signed-out visitors right now. Please sign in to send a message.'
                    : 'Please confirm your email address to send a message.',
            ]);
        }
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            // Honeypot: a hidden field real visitors never fill in.
            'website' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->requiresCaptcha()) {
            $rules['turnstile_token'] = ['required', 'string', new ValidTurnstileToken($this->ip())];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'turnstile_token.required' => 'Please complete the captcha check.',
        ];
    }

    /**
     * For visitors, and for a new account that hasn't confirmed its email address yet (card 7150).
     */
    public function requiresCaptcha(): bool
    {
        return $this->user() === null || EmailProof::isMissing($this->user());
    }

    public function isHoneypotTripped(): bool
    {
        return trim((string) $this->input('website', '')) !== '';
    }
}

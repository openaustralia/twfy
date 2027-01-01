<?php

namespace OpenAustralia\TWFY\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use OpenAustralia\TWFY\EmailDomains\DomainChecks;

/**
 * The form for joining the site.
 */
class JoinRequest extends FormRequest
{
    public const EMAIL_TAKEN = 'Someone has already joined with this email address';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            // People don't all have a first and a last name, so either one is enough.
            'first_name' => ['required_without:last_name', 'nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email'), $this->domainAllowed(...)],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
            'news' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'first_name.required_without' => 'Enter a first name or a last name',
            'email.required' => 'Enter your email address',
            'email.email' => 'Enter an email address like name@example.com',
            'email.unique' => self::EMAIL_TAKEN,
            'password.required' => 'Enter a password',
            'password.confirmed' => "The passwords don't match",
            'news.required' => 'Choose whether we can email you our news',
            'news.boolean' => 'Choose whether we can email you our news',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['first_name' => 'first name', 'last_name' => 'last name', 'email' => 'email address'];
    }

    /**
     * Where a form with mistakes goes back to, whatever the browser sent as its referrer.
     */
    protected function getRedirectUrl(): string
    {
        return route('join').'/?pg=join';
    }

    /**
     * Refuses an address at a disposable or no-mailbox domain.
     */
    private function domainAllowed(string $attribute, mixed $value, \Closure $fail): void
    {
        if ($refusal = DomainChecks::refuse((string) $value)) {
            $fail($refusal);
        }
    }
}

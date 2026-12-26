<?php

namespace OpenAustralia\TWFY\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenAustralia\TWFY\EmailDomains\DomainChecks;
use OpenAustralia\TWFY\Models\Member;

/**
 * A request for an email alert: a person, a word or phrase, or both, and an email address unless signed in.
 */
class AlertRequest extends FormRequest
{
    public const KINDS = ['person', 'word', 'both'];

    /**
     * @return array<string, list<mixed>>
     *                                    Rules for each field. Someone signed in gets alerts at their account's address, so gives none.
     */
    public function rules(): array
    {
        $email = $this->user() !== null ? [] : ['required', 'string', 'max:255', 'email', $this->allowedDomain(...)];

        // Only the form's script sends a kind. Without it, either box is enough.
        $kind = $this->input('kind');
        $needsPerson = in_array($kind, ['person', 'both'], true);
        $needsWord = in_array($kind, ['word', 'both'], true);

        return [
            'email' => $email,
            'kind' => ['nullable', Rule::in(self::KINDS)],
            // ALERT::add() drops a keyword of 0, leaving an alert about nothing.
            'keyword' => [$needsWord ? 'required' : 'nullable', 'string', 'max:255', ...($kind === null ? ['required_without:pid'] : []), 'not_in:0'],
            'pid' => [$needsPerson ? 'required' : 'nullable', 'integer', Rule::exists(Member::class, 'person_id')],
            'r' => ['nullable', 'in:1'],
        ];
    }

    /**
     * @return array<string, string>
     *                               The messages people see.
     */
    public function messages(): array
    {
        return [
            'email.required' => 'Please enter your email address',
            'email.email' => 'Please enter a valid email address',
            'pid.required' => 'Please choose a person from the list',
            'keyword.required' => 'Please enter a word or phrase',
            'keyword.required_without' => 'Please choose a person, enter a word or phrase, or both',
            'keyword.not_in' => 'Please enter a different word or phrase',
            'pid.integer' => 'Please choose a valid person',
            'pid.exists' => 'Please choose a valid person',
        ];
    }

    /**
     * The address the alert goes to.
     */
    public function email(): string
    {
        return $this->user()?->email ?? trim((string) $this->input('email'));
    }

    /**
     * Refuses an address at a disposable or no-mailbox domain.
     */
    private function allowedDomain(string $attribute, mixed $value, \Closure $fail): void
    {
        $refusal = DomainChecks::refuse(trim((string) $value));
        if ($refusal) {
            $fail($refusal);
        }
    }
}

<?php

namespace OpenAustralia\TWFY\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use OpenAustralia\TWFY\Models\ApiKey;

/**
 * The form for making a new API key.
 */
class CreateApiKeyRequest extends FormRequest {

    /**
     * Where a form with mistakes goes back to, whatever the browser sent as its referrer.
     */
    protected $redirectRoute = 'account.api-keys.index';

    /**
     * Anyone signed in may make a key.
     */
    public function authorize(): bool {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<mixed>>
     *   The rules for each field.
     */
    public function rules(): array {
        return [
            'name' => ['required', 'string', 'max:' . ApiKey::NAME_MAX],
            'expires_in' => ['required', 'integer', Rule::in(ApiKey::EXPIRY_DAYS)],
            'commercial' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     *   What each failure says, in plain words.
     */
    public function messages(): array {
        return [
            'name.required' => 'Give the key a name',
            'name.max' => 'Use a name of ' . ApiKey::NAME_MAX . ' characters or fewer',
            'expires_in.required' => 'Choose when the key expires',
            'expires_in.integer' => 'Choose when the key expires',
            'expires_in.in' => 'Choose when the key expires',
            'commercial.required' => 'Choose whether the key is for commercial use',
            'commercial.boolean' => 'Choose whether the key is for commercial use',
            'reason.required' => "Tell us what you'll use the key for",
            'reason.max' => 'Use 2,000 characters or fewer',
        ];
    }

}

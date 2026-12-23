<?php

namespace OpenAustralia\TWFY\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use OpenAustralia\TWFY\Models\ApiKey;

/**
 * The form for renaming one of your API keys.
 */
class RenameApiKeyRequest extends FormRequest {

    /**
     * Anyone signed in may rename their own keys. The controller finds the key among theirs.
     */
    public function authorize(): bool {
        return $this->user() !== null;
    }

    /**
     * Where a form with mistakes goes back to: the key's own page.
     */
    protected function getRedirectUrl(): string {
        return route('account.api-keys.edit', ['apiKey' => (int) $this->route('apiKey')], false);
    }

    /**
     * @return array<string, list<mixed>>
     *   The rules for each field.
     */
    public function rules(): array {
        return [
            'name' => ['required', 'string', 'max:' . ApiKey::NAME_MAX],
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
        ];
    }

}

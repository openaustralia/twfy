<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use OpenAustralia\TWFY\Account\ApiKeyUsage;
use OpenAustralia\TWFY\Http\Requests\CreateApiKeyRequest;
use OpenAustralia\TWFY\Http\Requests\RenameApiKeyRequest;
use OpenAustralia\TWFY\Models\ApiKey;

/**
 * Someone's own API keys: seeing them and their use, making, renaming and deleting them.
 */
class AccountApiKeyController {

    /**
     * The signed-in user's keys, newest first, with the form for a new one.
     */
    public function index(Request $request): View {
        $keys = $request->user()->apiKeys()->notDeleted()->orderByDesc('id')->get();

        return view('account.api-keys.index', [
            'page' => 'accountapikeys',
            'keys' => $keys,
            'usage' => ApiKeyUsage::for($keys->pluck('api_key')->all()),
            'expiryDays' => ApiKey::EXPIRY_DAYS,
        ]);
    }

    /**
     * Makes a key.
     */
    public function store(CreateApiKeyRequest $request): RedirectResponse {
        $input = $request->validated();
        $key = ApiKey::issue((int) $request->user()->user_id, $input['name'], (bool) $input['commercial'], $input['reason'], (int) $input['expires_in']);

        return redirect()->route('account.api-keys.index')
          ->with('status', "Your new key, {$key->name}, is ready. It expires on {$key->expiry()->format('j F Y')}.")
          ->with('newKeyId', $key->id);
    }

    /**
     * One key's page, for renaming or deleting it.
     */
    public function edit(Request $request, int $apiKey): View {
        $key = $this->own($request, $apiKey);

        return view('account.api-keys.edit', [
            'page' => 'accountapikeys',
            'key' => $key,
            'usage' => ApiKeyUsage::for([$key->api_key])[$key->api_key],
        ]);
    }

    /**
     * Renames a key.
     */
    public function update(RenameApiKeyRequest $request, int $apiKey): RedirectResponse {
        $key = $this->own($request, $apiKey);
        $key->update(['name' => $request->validated()['name']]);

        return redirect()->route('account.api-keys.index')->with('status', "You've renamed the key to {$key->name}.");
    }

    /**
     * Deletes a key, which stops it working at once.
     */
    public function destroy(Request $request, int $apiKey): RedirectResponse {
        $key = $this->own($request, $apiKey);
        $key->softDelete();

        $name = $key->name ?? 'the key';
        return redirect()->route('account.api-keys.index')->with('status', "You've deleted $name. It no longer works.");
    }

    /**
     * One of the signed-in user's keys that is not deleted, or a 404 for anyone else's.
     */
    private function own(Request $request, int $apiKey): ApiKey {
        return $request->user()->apiKeys()->notDeleted()->findOrFail($apiKey);
    }

}

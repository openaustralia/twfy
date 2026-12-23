<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Old links to a single speech, as /debate/?id=, which the House debate pages now show on its own.
 */
class OldSpeechLinkController {

    /**
     * Sends the speech to /debates/?id=, or answers 404 without one.
     */
    public function __invoke(Request $request): RedirectResponse {
        $id = $request->query('id');
        abort_unless(is_string($id) && $id !== '', 404);

        return redirect(url('debates') . '/?' . http_build_query(['id' => $id]), 301);
    }

}

<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use OpenAustralia\TWFY\Auth\LoginResponse;
use OpenAustralia\TWFY\Http\Visitor;
use OpenAustralia\TWFY\Pages\GlossaryUrls;
use Symfony\Component\HttpFoundation\Response;

/**
 * What is left of the old /user/ pages: signing out, changing postcode, and the prompt to sign in.
 */
class UserPagesController {

    /**
     * Signs out, then goes back to the page the link came from, or the home page.
     */
    public function logout(Request $request): RedirectResponse {
        // Also for someone deleted while signed in, whom Auth::check() no longer counts.
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->to(LoginResponse::destination($request));
    }

    /**
     * The postcode form, or with ?forget=t, forgets the electorate kept in the cookie.
     */
    public function changePostcode(Request $request, Visitor $visitor): View|Response {
        if ($request->query('forget') === 't') {
            return $visitor->forgetElectorate(redirect()->to(route('user.changepc') . '/'));
        }
        return view('members.lookup', ['page' => 'userchangepc', 'heading' => 'Change your postcode', 'error' => null, 'postcode' => '']);
    }

    /**
     * Sends a signed-out visitor who wants to suggest a glossary term to sign in, then back to the term.
     */
    public function prompt(Request $request): RedirectResponse {
        $ret = (string) $request->query('ret');
        if ($ret === '' || !LoginResponse::isSafeRedirectUrl($ret)) {
            $term = (string) $request->query('g');
            $ret = GlossaryUrls::add() . ($term !== '' ? '?' . http_build_query(['g' => $term]) : '');
        }
        return redirect()->route('login', ['ret' => $ret]);
    }

}

<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use OpenAustralia\TWFY\Account\LegacyUserPage;
use OpenAustralia\TWFY\EmailDomains\DomainChecks;
use OpenAustralia\TWFY\Http\Requests\JoinRequest;
use OpenAustralia\TWFY\Models\User;

/**
 * Joining the site, at /user/?pg=join.
 */
class JoinController
{
    /**
     * The form, or what joining did. Any other old /user/ address goes to the page that replaced it.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $pg = $request->query('pg');
        if ($pg !== 'join') {
            return redirect()->away(WEBPATH.LegacyUserPage::destination(is_string($pg) ? $pg : '', $request->query('u')), 301);
        }

        $joined = $request->session()->get('joined');
        if (is_array($joined)) {
            return view('account.joined', ['page' => 'userjoin'] + $joined);
        }

        return $request->user() !== null
            ? redirect()->route('account.show')
            : view('account.join', ['page' => 'userjoin']);
    }

    /**
     * Adds the person, and emails the link they confirm their address with before they can sign in.
     */
    public function store(JoinRequest $request): RedirectResponse
    {
        $input = $request->validated();

        try {
            $user = User::create([
                'firstname' => $input['first_name'] ?? '',
                'lastname' => $input['last_name'] ?? '',
                'email' => $input['email'],
                'constituency' => '',
                'password' => User::hashPassword($input['password']),
                'optin' => $input['news'],
                'status' => 'User',
                'registrationtime' => gmdate('Y-m-d H:i:s'),
                'registrationip' => ip_address(),
                'deleted' => false,
                'confirmed' => false,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Someone took the address after JoinRequest checked it, such as by pressing Join twice.
            return redirect()->away(WEBPATH.'user/?pg=join')
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['email' => JoinRequest::EMAIL_TAKEN]);
        }
        DomainChecks::checkSignUp($user->email);

        return redirect()->away(WEBPATH.'user/?pg=join')->with('joined', ['email' => $user->email, 'sent' => $user->sendConfirmationEmail()]);
    }
}

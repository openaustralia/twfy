<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use OpenAustralia\TWFY\Http\Visitor;
use OpenAustralia\TWFY\Models\User;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/**
 * The link in the email to someone who has just joined. Following it only asks, as mail scanners and link previews
 * follow links too; pressing the button confirms the address and signs them in.
 */
class ConfirmAccountController
{
    /**
     * Asks before confirming.
     */
    public function ask(Request $request): BaseResponse
    {
        $token = $request->route('token') ?? $request->query('t');
        $user = User::forConfirmationToken($token);

        return match (true) {
            $user === null => $this->failed(),
            $user->confirmed => $this->alreadyConfirmed($request),
            default => response(view('account.confirm', ['page' => 'userconfirm', 'token' => $token, 'email' => $user->email])),
        };
    }

    /**
     * Confirms the address and signs the person in. The link does this once, so an old email can't sign anyone in.
     */
    public function act(Request $request, Visitor $visitor): BaseResponse
    {
        $user = User::forConfirmationToken($request->input('t'));
        if ($user === null) {
            return $this->failed();
        }
        if ($user->confirmed) {
            return $this->alreadyConfirmed($request);
        }

        $user->update(['confirmed' => true]);
        Auth::login($user);

        // An electorate chosen before signing in would hide the account's own.
        return $visitor->forgetElectorate(
            redirect()->route('account.show')->with('status', "Welcome to OpenAustralia.org.au. Your email address is confirmed and you're signed in.")
        );
    }

    /**
     * For a link that has done its job.
     */
    private function alreadyConfirmed(Request $request): RedirectResponse
    {
        return $request->user() !== null
            ? redirect()->route('account.show')
            : redirect()->route('login')->with('status', 'Your email address is already confirmed. Please log in.');
    }

    /**
     * For a link whose token names nobody.
     */
    private function failed(): Response
    {
        return response(view('account.confirm-failed', ['page' => 'userconfirmfailed']), 400);
    }
}

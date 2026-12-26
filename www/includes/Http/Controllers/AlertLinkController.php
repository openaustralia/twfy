<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use OpenAustralia\TWFY\Alerts\Criteria;
use OpenAustralia\TWFY\Alerts\Suggestions;
use OpenAustralia\TWFY\Models\Alert;
use OpenAustralia\TWFY\Models\Member;

/**
 * The links in alert emails, which confirm, stop, restart or unsubscribe. Following a link only asks, as mail
 * scanners and link previews follow links too; the change happens when the page's button is pressed. The alert's
 * token in the link is what allows the change, so there is no session or CSRF token, and a mail app's one-click
 * unsubscribe (RFC 8058) can post straight to the unsubscribe address.
 */
class AlertLinkController
{
    /**
     * The legacy page names, for the layout's title, of what each link asks and what it did.
     */
    private const PAGES = [
        'confirm' => ['alertconfirm', 'alertconfirmsucceeded'],
        'delete' => ['alertdelete', 'alertdeletesucceeded'],
        'undelete' => ['alertundelete', 'alertundeletesucceeded'],
        'unsubscribe' => ['alertunsubscribeconfirm', 'alertunsubscribesucceeded'],
    ];

    /**
     * Asks before making the change.
     */
    public function ask(Request $request): Response
    {
        $action = $request->route('action');
        $alert = Alert::forToken($request->route('token') ?? $request->query('t'));
        if ($alert === null) {
            return $this->failed($action);
        }

        return response(view('alert.link', [
            'page' => self::PAGES[$action][0],
            'action' => $action,
            'token' => $alert->token,
            'criteria' => Criteria::of($alert),
        ]));
    }

    /**
     * Makes the change, then says what happened.
     */
    public function act(Request $request): Response
    {
        $action = $request->route('action');
        $alert = Alert::forToken($request->input('t'));
        if ($alert === null) {
            return $this->failed($action);
        }

        match ($action) {
            'confirm', 'undelete' => $alert->fill(['confirmed' => true, 'deleted' => false])->save(),
            'delete' => $alert->fill(['deleted' => true])->save(),
            'unsubscribe' => Alert::query()->where('email', $alert->email)->where('deleted', false)->update(['deleted' => true]),
        };

        $personId = $alert->personId();

        return response(view('alert.link-done', [
            'page' => self::PAGES[$action][1],
            'action' => $action,
            'token' => $alert->token,
            'criteria' => Criteria::of($alert),
            'advert' => $personId !== null ? 'word' : 'person',
            'suggestions' => $action === 'confirm' && $personId !== null ? Suggestions::for($alert->email, $personId)->map(fn (Member $member): array => [
                'name' => $member->full_name,
                'pid' => $member->person_id,
            ])->all() : [],
        ]));
    }

    /**
     * The friendly error, for a link whose token names no alert.
     */
    private function failed(string $action): Response
    {
        return response(view('alert.link-failed', ['page' => 'alert'.$action.'failed']), 400);
    }
}

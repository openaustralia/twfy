<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use OpenAustralia\TWFY\Alerts\Suggestions;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Http\Requests\AlertRequest;
use OpenAustralia\TWFY\Models\Member;

/**
 * Asking for an email alert. Links from profiles and searches only fill in the form, so nobody is subscribed by
 * following a link: the alert starts when the form is posted.
 */
class AlertController
{
    /**
     * The form, or what the last request did.
     */
    public function create(Request $request): View
    {
        $result = $request->session()->get('alert_result');
        if (is_array($result)) {
            return view('alert.result', ['page' => 'alertwelcome'] + $result);
        }

        $only = $request->query('only') === '1';
        $pid = (string) $request->query('pid', '');
        $person = ctype_digit($pid) ? $this->latestTerm((int) $pid) : null;
        $keyword = trim(strip_tags((string) $request->query('keyword', '')));

        $representatives = $this->sitting(House::Representatives);
        $senators = $this->sitting(House::Senate);

        return view('alert.create', [
            'page' => 'alert',
            'signedIn' => $request->user() !== null,
            'confirming' => $only && ($person !== null || $keyword !== ''),
            'person' => $person,
            'keyword' => $keyword,
            'kind' => $this->kind($request, $person !== null, $keyword !== ''),
            'recommended' => $request->query('r') === '1',
            'representatives' => $representatives,
            'senators' => $senators,
            'people' => $this->choices($representatives, House::Representatives)->concat($this->choices($senators, House::Senate))->all(),
        ]);
    }

    /**
     * Which kind of alert the form starts on: the one they last chose, or the one the link fills in.
     */
    private function kind(Request $request, bool $hasPerson, bool $hasKeyword): string
    {
        $chosen = $request->old('kind');

        return match (true) {
            in_array($chosen, AlertRequest::KINDS, true) => $chosen,
            $hasPerson && $hasKeyword => 'both',
            $hasKeyword => 'word',
            default => 'person',
        };
    }

    /**
     * Adds the alert, at once for someone signed in, or once they confirm their address for anyone else.
     */
    public function store(AlertRequest $request): RedirectResponse
    {
        $email = $request->email();
        $personId = $request->filled('pid') ? (int) $request->input('pid') : null;
        $keyword = trim((string) $request->input('keyword', ''));
        $confirm = $request->user() === null;

        $details = ['email' => $email, 'pid' => $personId ?? '', 'keyword' => $keyword, 'recommended' => $request->input('r') === '1' ? 1 : 0];
        $outcome = (new \ALERT)->add($details, $confirm);
        $person = $personId !== null ? $this->latestTerm($personId) : null;

        // The address ends in a slash, as Apache would answer /alert with a redirect.
        return redirect()->to(route('alert.create').'/')->with('alert_result', [
            'outcome' => match (true) {
                $outcome === -2 => 'existing',
                $outcome > 0 && $confirm => 'confirming',
                $outcome > 0 => 'added',
                default => 'failed',
            },
            'criteria' => $this->criteria($person, $keyword),
            'advert' => $person !== null ? 'word' : 'person',
            'suggestions' => $person !== null ? Suggestions::for($confirm ? null : $email, $personId)->map(fn (Member $member): array => [
                'name' => $member->full_name,
                'pid' => $member->person_id,
            ])->all() : [],
        ]);
    }

    /**
     * What the alert is about, as "Jane Example mentions 'budget'", or null when it is about nothing known.
     */
    private function criteria(?Member $person, string $keyword): ?string
    {
        return match (true) {
            $person !== null && $keyword !== '' => $person->full_name." mentions '$keyword'",
            $person !== null => $person->full_name.' contributes',
            $keyword !== '' => "'$keyword' is mentioned",
            default => null,
        };
    }

    /**
     * What the person autocomplete shows for each member of a house.
     *
     * @param  Collection<int, Member>  $members
     *                                            Their terms.
     * @param  House  $house
     *                        The house they sit in.
     * @return Collection<int, array<string, int|string|null>>
     *                                                         One entry a person.
     */
    private function choices(Collection $members, House $house): Collection
    {
        return $members->map(fn (Member $member): array => [
            'id' => $member->person_id,
            'name' => $member->full_name,
            'place' => $member->display_constituency,
            'house' => $house->title(),
            'party' => $member->party_name,
            'photo' => $member->avatar_url,
            'initials' => $member->initials,
        ]);
    }

    /**
     * Someone's latest term, or null when there is nobody with that person_id.
     */
    private function latestTerm(int $personId): ?Member
    {
        return Member::query()->where('person_id', $personId)->orderByDesc('entered_house')->first();
    }

    /**
     * The members of a house now, by last name.
     *
     * @return Collection<int, Member>
     *                                 Their terms.
     */
    private function sitting(House $house): Collection
    {
        return Member::query()->inHouse($house)->sitting()->orderBy('last_name')->orderBy('first_name')->get();
    }
}

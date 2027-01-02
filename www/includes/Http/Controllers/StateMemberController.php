<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Http\CsvDownload;
use OpenAustralia\TWFY\Http\HouseTheme;
use OpenAustralia\TWFY\Http\Requests\MemberListRequest;
use OpenAustralia\TWFY\Models\Hansard;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Parliament\MemberProfile;
use OpenAustralia\TWFY\Parliament\OtherParliaments;
use OpenAustralia\TWFY\Parliament\Person;
use OpenAustralia\TWFY\Parliament\ServiceHistory;
use OpenAustralia\TWFY\Parliament\SpeakingRecord;
use OpenAustralia\TWFY\Parliament\StateChamber;
use OpenAustralia\TWFY\States\MemberSpeeches;
use OpenAustralia\TWFY\States\StateMembers;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The members of a state parliament: a list for each chamber, and a profile and feed for each member.
 */
class StateMemberController
{
    /**
     * The members now sitting in one chamber, which can be searched, filtered by party and sorted, as a page or, with
     * ?f=csv, as a spreadsheet.
     */
    public function index(MemberListRequest $request, State $parliament, StateChamber $chamber): View|StreamedResponse
    {
        $order = $request->order();
        $members = Member::sittingList($chamber, $order, $request->search(), $request->party());

        if ($request->wantsCsv()) {
            return CsvDownload::response(
                $parliament->value.'-'.$chamber->slug().'-members.csv',
                ['Person ID', 'Name', 'Party', 'Electorate'],
                $members->map(fn (Member $member): array => [$member->person_id, ucfirst($member->full_name), $member->party_label, $member->display_constituency]),
            );
        }

        return view('states.members', [
            'page' => 'states',
            'house' => $chamber,
            'theme' => HouseTheme::for($chamber),
            'members' => $members,
            'order' => $order,
            'search' => $request->search(),
            'party' => $request->party(),
            'parties' => Member::sittingParties($chamber),
            'filters' => $request->filters(),
            'orderParameters' => $request->orderParameters(),
        ]);
    }

    /**
     * One member's profile, with their latest speeches.
     */
    public function show(State $parliament, Person $stateMember): View
    {
        $house = $stateMember->latest()->memberHouse();
        $profile = new MemberProfile($stateMember);
        $stateId = StateMembers::stateIdOfMember($parliament, $stateMember->latest()->member_id);
        $feed = $parliament->hasDebates() ? route('states.member.feed', [$parliament->value, $stateId], false) : null;
        // Photos are filed by person id, so someone who was in the Australian Parliament too has theirs here.
        [$photo] = find_profile_image($stateMember->id);
        $speeches = $feed === null ? collect() : MemberSpeeches::for($stateMember);
        // With nothing said, the house's first loaded day may explain why.
        $earliest = $feed !== null && $speeches->isEmpty() ? Hansard::where('major', $house->major())->min('hdate') : null;

        return view('states.member', [
            'page' => 'states',
            // The legacy layout prints the title as it is, and builds the feed's link from a path with no leading slash.
            'metadata' => ['subtitle' => e($profile->pageTitle()), 'rss' => $feed === null ? null : ltrim($feed, '/')],
            'profile' => $profile,
            'history' => new ServiceHistory(Person::find($stateMember->id)),
            'person' => $stateMember,
            'house' => $house,
            'theme' => HouseTheme::for($house),
            'photo' => $photo,
            'speaking' => $feed === null ? [] : SpeakingRecord::for($stateMember),
            'links' => [
                ...OtherParliaments::for($stateMember, $parliament),
                // The ACT's and the Northern Territory's members have no page of their own to link to.
                ...($parliament->parliamentUrl($stateId) === null ? [] : [
                    ['url' => $parliament->parliamentUrl($stateId), 'text' => $parliament->parliamentName().' web page for '.$profile->name(), 'source' => null],
                ]),
            ],
            'feed' => $feed,
            // The breadcrumbs lead back instead.
            'back' => null,
            'speeches' => $speeches,
            'earliest' => $earliest === null ? null : Carbon::parse($earliest)->format(MemberProfile::LONG_DATE),
        ]);
    }

    /**
     * One member's latest speeches as an RSS feed.
     */
    public function feed(State $parliament, Person $stateMember): Response
    {
        $items = MemberSpeeches::for($stateMember, 20)->map(fn (array $speech): array => [
            'title' => $speech['title'],
            'extract' => $speech['extract'],
            // url() on the whole path would drop the slash before its query.
            'link' => url('/').$speech['url'],
            'published' => Carbon::parse($speech['iso'].' '.($speech['time'] ?: '00:00:00'), $parliament->timeZone())->toRfc2822String(),
        ]);
        $xml = view('states.feed', [
            'title' => (new MemberProfile($stateMember))->name()."'s recent appearances (OpenAustralia.org)",
            'link' => url($stateMember->latest()->profile_url),
            'self' => url(route('states.member.feed', [$parliament->value, StateMembers::stateIdOfMember($parliament, $stateMember->latest()->member_id)], false)),
            'items' => $items,
        ])->render();

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }
}

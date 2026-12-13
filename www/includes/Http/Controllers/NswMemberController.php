<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use OpenAustralia\TWFY\Enums\State;
use OpenAustralia\TWFY\Http\CsvDownload;
use OpenAustralia\TWFY\Http\HouseTheme;
use OpenAustralia\TWFY\Http\Requests\MemberListRequest;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\NswImport\NswChamber;
use OpenAustralia\TWFY\NswImport\NswMembers;
use OpenAustralia\TWFY\Parliament\MemberProfile;
use OpenAustralia\TWFY\Parliament\OtherParliaments;
use OpenAustralia\TWFY\Parliament\Person;
use OpenAustralia\TWFY\Parliament\ServiceHistory;
use OpenAustralia\TWFY\Parliament\SpeakingRecord;
use OpenAustralia\TWFY\States\MemberSpeeches;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The members of the NSW Parliament: a list for each chamber, and a profile and feed for each member.
 */
class NswMemberController {

    /**
     * The members now sitting in one chamber, which can be searched, filtered by party and sorted, as a page or, with
     * ?f=csv, as a spreadsheet.
     */
    public function index(MemberListRequest $request, NswChamber $chamber): View|StreamedResponse {
        $order = $request->order();
        $members = Member::sittingList($chamber, $order, $request->search(), $request->party());

        if ($request->wantsCsv()) {
            return CsvDownload::response(
                'nsw-' . $chamber->slug() . '-members.csv',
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
    public function show(Person $nswMember): View {
        $house = $nswMember->latest()->memberHouse();
        $profile = new MemberProfile($nswMember);
        $feed = route('states.nsw.member.feed', NswMembers::nswIdOfMember($nswMember->latest()->member_id), false);
        // Photos are filed by person id, so someone who was in the Australian Parliament too has theirs here.
        [$photo] = find_rep_image($nswMember->id);

        return view('states.member', [
            'page' => 'states',
            // The legacy layout prints the title as it is, and builds the feed's link from a path with no leading slash.
            'metadata' => ['subtitle' => e($profile->pageTitle()), 'rss' => ltrim($feed, '/')],
            'profile' => $profile,
            'history' => new ServiceHistory(Person::find($nswMember->id)),
            'person' => $nswMember,
            'house' => $house,
            'theme' => HouseTheme::for($house),
            'photo' => $photo,
            'speaking' => SpeakingRecord::for($nswMember),
            'links' => [
                ...OtherParliaments::for($nswMember, State::NewSouthWales),
                ['url' => NswMembers::parliamentUrl(NswMembers::nswIdOfMember($nswMember->latest()->member_id)), 'text' => 'NSW Parliament web page for ' . $profile->name(), 'source' => null],
            ],
            'feed' => $feed,
            'back' => ['url' => route('states.nsw.members', $house->slug(), false), 'label' => 'All ' . $house->title() . ' members'],
            'speeches' => MemberSpeeches::for($nswMember),
        ]);
    }

    /**
     * One member's latest speeches as an RSS feed.
     */
    public function feed(Person $nswMember): Response {
        $items = MemberSpeeches::for($nswMember, 20)->map(fn (array $speech): array => [
            'title' => $speech['title'],
            'extract' => $speech['extract'],
            'link' => url($speech['url']),
            'published' => Carbon::parse($speech['iso'] . ' ' . ($speech['time'] ?: '00:00:00'), 'Australia/Sydney')->toRfc2822String(),
        ]);
        $xml = view('states.feed', [
            'title' => (new MemberProfile($nswMember))->name() . "'s recent appearances (OpenAustralia.org)",
            'link' => url($nswMember->latest()->profile_url),
            'self' => url(route('states.nsw.member.feed', NswMembers::nswIdOfMember($nswMember->latest()->member_id), false)),
            'items' => $items,
        ])->render();

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

}

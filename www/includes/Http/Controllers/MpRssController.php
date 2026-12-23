<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Http\Request;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Http\Visitor;
use OpenAustralia\TWFY\Models\Member;
use OpenAustralia\TWFY\Models\PostcodeLookup;
use Symfony\Component\HttpFoundation\Response;

/**
 * Old links to a Representative's RSS feed by postcode, at /rss/?pc=.
 */
class MpRssController {

    public function __construct(private readonly Visitor $visitor) {
    }

    /**
     * Sends a postcode in one electorate to its Representative's feed, and remembers the electorate. Any other postcode
     * goes to the member lookup, which asks which electorate, or says what is wrong.
     */
    public function __invoke(Request $request): Response {
        $postcode = preg_replace('/[^a-z0-9 ]/i', '', (string) $request->query('pc', ''));
        abort_if($postcode === '', 404);

        $electorates = PostcodeLookup::electoratesFor(str_replace(' ', '', $postcode));
        $member = $electorates->count() === 1 ? Member::latestInElectorate($electorates->first(), House::Representatives) : null;
        if ($member === null) {
            return redirect()->away(WEBPATH . 'mp/?' . http_build_query(['pc' => $postcode]));
        }

        return $this->visitor->rememberElectorate($member->constituency, redirect()->away(WEBPATH . 'rss/mp/' . $member->person_id . '.rdf'));
    }

}

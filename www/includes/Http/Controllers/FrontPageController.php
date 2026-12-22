<?php

namespace OpenAustralia\TWFY\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use OpenAustralia\TWFY\Enums\House;
use OpenAustralia\TWFY\Front\LatestActivity;
use OpenAustralia\TWFY\Http\Visitor;
use OpenAustralia\TWFY\Models\Member;

include_once __DIR__ . '/../../easyparliament/FrontPageView.php';

/**
 * The front page: search, the visitor's Representative, and the latest sitting day in each house.
 */
class FrontPageController {

    /**
     * The front page. ?keyword=, from an alert email's link, fills in the search box and the alert card.
     */
    public function __invoke(Request $request, Visitor $visitor, LatestActivity $activity): View {
        global $PAGE, $SEARCHLOG;

        $keyword = $request->query('keyword');
        $keyword = is_string($keyword) ? $keyword : '';

        return view('front.index', [
            'page' => 'home',
            'recessMessage' => $PAGE->recess_message(),
            'searchUrl' => (new \URL('search'))->generate(),
            'keyword' => $keyword,
            'popularSearchesLabel' => \FrontPageView::popularSearchesLabel($SEARCHLOG->popular_recent(10)),
            'mpBlock' => \FrontPageView::mpBlock($this->representative($visitor), (new \URL('yourmp'))->generate(), (new \URL('userchangepc'))->generate()),
            'hansardUrl' => (new \URL('hansard'))->generate('none'),
            'emailAlertUrl' => \FrontPageView::emailAlertUrl($keyword),
            'emailAlertText' => \FrontPageView::emailAlertText($keyword),
            'columns' => array_values(array_filter([
                $activity->column(1, 'House of Representatives', 'text-green-700'),
                $activity->column(101, 'Senate', 'text-red-700'),
            ])),
            'aboutUrl' => (new \URL('about'))->generate(),
        ]);
    }

    /**
     * The visitor's Representative, as FrontPageView::mpBlock() wants it, or null if they haven't given an electorate.
     *
     * @return array{first_name: string, last_name: string, still_in_house: bool}|null
     *   Their name, and whether they still sit.
     */
    private function representative(Visitor $visitor): ?array {
        $member = $visitor->member(House::Representatives);

        return $member === null ? null : [
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'still_in_house' => $member->left_house->toDateString() === Member::NO_END_DATE,
        ];
    }

}

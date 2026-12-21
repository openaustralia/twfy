<?php

namespace OpenAustralia\TWFY\Front;

use OpenAustralia\TWFY\Models\Hansard;

include_once __DIR__ . '/../easyparliament/FrontPageView.php';
include_once __DIR__ . '/../easyparliament/HansardSpeechView.php';

/**
 * "Latest Activity in Australian Parliament" on the front page: the top-level sections of a chamber's most recent
 * sitting day, start of the day first.
 */
class LatestActivity {

    private const MAX_ITEMS = 10;

    private const MAX_SPEAKERS = 1;

    private const MAX_TOPICS = 5;

    /**
     * One chamber's column, or null if it has no sitting day.
     *
     * Each column has its own date, as the House and the Senate don't always sit on the same days.
     *
     * @param int $major
     *   The Hansard major: 1 for the House, 101 for the Senate.
     * @param string $chamberName
     *   The column's heading.
     * @param string $iconColorClass
     *   The chamber's colour for the icon: green benches for the House, red for the Senate.
     *
     * @return array<string, mixed>|null
     *   What front.latest-activity-column needs.
     */
    public function column(int $major, string $chamberName, string $iconColorClass): ?array {
        global $hansardmajors;

        $list = $major == 101 ? new \LORDSDEBATELIST() : new \DEBATELIST();
        $recent = $list->most_recent_day();
        if (!isset($recent['hdate'])) {
            return null;
        }

        $dayUrl = new \URL($hansardmajors[$major]['page_all']);
        $dayUrl->insert(['d' => $recent['hdate']]);

        return [
            'chamberName' => $chamberName,
            'iconColorClass' => $iconColorClass,
            'date' => format_date($recent['hdate'], SHORTDATEFORMAT),
            'items' => $this->items($list, $major, $recent['hdate']),
            'dayUrl' => $dayUrl->generate('none'),
            'viewAllLabel' => $major == 101 ? 'the Senate' : 'the House',
        ];
    }

    /**
     * The first few top-level sections of one major on one date, each with its topics and first speaker.
     *
     * A section's heading ("Bills", "Committees") is a label. Each topic links to its own page, and each speaker
     * to where they first speak in that section.
     *
     * @param \DEBATELIST $list
     *   The chamber's list, whose _get_speaker() caches each speaker for the day.
     * @param int $major
     *   The Hansard major.
     * @param string $date
     *   The sitting day, as YYYY-MM-DD.
     *
     * @return list<array<string, mixed>>
     *   The items, as FrontPageView::buildActivityItem() gives them.
     */
    private function items(\DEBATELIST $list, int $major, string $date): array {
        global $hansardmajors;

        $items = [];
        $q = parlDBQuery('SELECT hansard.epobject_id, body FROM hansard, epobject
                WHERE hansard.epobject_id = epobject.epobject_id AND section_id=0
                AND hdate=?
                AND major=' . intval($major) . '
                ORDER BY hpos ASC LIMIT ' . intval(self::MAX_ITEMS), $date);

        $listUrl = new \URL($hansardmajors[$major]['page_all']);
        // The Senate reads its gid back as ?gid=, not ?id= (dbtypes.php's gidvar).
        $gidvar = $hansardmajors[$major]['gidvar'];

        for ($i = 0; $i < $q->rows(); $i++) {
            $sectionId = $q->field($i, 'epobject_id');

            $topicsQ = parlDBQuery('SELECT epobject.body, hansard.gid FROM hansard, epobject
                    WHERE hansard.epobject_id = epobject.epobject_id
                    AND hansard.section_id=' . intval($sectionId) . '
                    AND hansard.htype=11
                    ORDER BY hansard.hpos ASC');
            $subsections = [];
            for ($t = 0; $t < $topicsQ->rows(); $t++) {
                $topicUrl = clone $listUrl;
                $topicUrl->insert([$gidvar => fix_gid_from_db($topicsQ->field($t, 'gid'))]);
                $subsections[] = ['title' => $topicsQ->field($t, 'body'), 'url' => $topicUrl->generate('none')];
            }
            $topics = \FrontPageView::summarizeTopics($subsections, self::MAX_TOPICS);

            // Every speech in hpos order, so the first one kept for each speaker is their first.
            $speechRows = Hansard::query()
              ->join('hansard as sub', 'hansard.subsection_id', '=', 'sub.epobject_id')
              ->where('hansard.section_id', $sectionId)
              ->where('hansard.htype', 12)
              ->where('hansard.speaker_id', '!=', 0)
              ->orderBy('hansard.hpos')
              ->get(['hansard.speaker_id', 'hansard.gid as speech_gid', 'sub.gid as subsection_gid'])
              ->toArray();
            $firstSpeechBySpeaker = \FrontPageView::firstSpeechBySpeaker($speechRows);

            $speakers = [];
            foreach (array_slice(array_keys($firstSpeechBySpeaker), 0, self::MAX_SPEAKERS) as $speakerId) {
                $speakerData = $list->_get_speaker($speakerId, $date);
                if (empty($speakerData)) {
                    continue;
                }
                $entry = \HansardSpeechView::speakerEntry($speakerData);
                $firstSpeech = $firstSpeechBySpeaker[$speakerId];
                $speechUrl = clone $listUrl;
                $speechUrl->insert([$gidvar => fix_gid_from_db($firstSpeech['subsection_gid'])]);
                $entry->firstSpeechUrl = $speechUrl->generate('none') . '#g' . gid_to_anchor(fix_gid_from_db($firstSpeech['speech_gid']));
                $speakers[] = $entry;
            }
            $items[] = \FrontPageView::buildActivityItem($q->field($i, 'body'), $speakers, count($firstSpeechBySpeaker), $topics);
        }

        return $items;
    }

}

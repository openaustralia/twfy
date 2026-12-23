<?php

/**
 * @file
 * Speaker and speech-body helpers for the front page's speaker chips and the
 * debate pages' speech text.
 */

/**
 *
 */
class HansardSpeechView {

    /**
     * The name/initials/url/avatar/description fields for one raw $speaker array
     * (the shape HANSARDLIST::_get_speaker() returns), as a HansardSpeakerRosterEntry.
     */
    public static function speakerEntry(array $speaker): HansardSpeakerRosterEntry {
        $entry = new HansardSpeakerRosterEntry();
        $entry->name = ucfirst(member_full_name(
            $speaker['house'],
            $speaker['title'],
            $speaker['first_name'],
            $speaker['last_name'],
            $speaker['constituency']
        ));
        // From first_name/last_name directly, not by splitting $name's words - that
        // string can start with a title ("Senator Penny Allman-Payne"), which would
        // wrongly give "SP" instead of "PA".
        $entry->initials = self::initials($speaker['first_name'], $speaker['last_name']);
        $entry->url = $speaker['url'];
        $entry->description = self::speakerDescription($speaker);

        // The large image, which stays sharp scaled down into a small circle.
        [$image] = find_rep_image($speaker['person_id'], false);
        $entry->avatarUrl = $image;

        return $entry;
    }

    /**
     * Every caller treats this return value as already-escaped and echoes it raw,
     * so htmlentities() has
     * to cover the whole assembled string in one pass, not just $speaker['party'],
     * or a "&"/"<" in $speaker['constituency'] or $speaker['office'][0]['pretty']
     * reaches the page unescaped.
     *
     * html_entity_decode() first: moffice.position sometimes already contains a
     * named entity (eg "Minister for Veterans&rsquo; Affairs" - 7 rows in
     * db/seeds/data/moffice.csv, confirmed the same in the live DB), which
     * prettify_office() (utility.php) passes through unchanged into
     * $speaker['office'][0]['pretty']. htmlentities() alone would then double-
     * escape it to "&amp;rsquo;", rendering literally instead of a curly
     * apostrophe. Decoding first makes this correct either
     * way: a no-op on plain text, and exactly-once escaping on pre-encoded text.
     */
    private static function speakerDescription(array $speaker): string {
        $desc = '';
        // HANSARDLIST::_get_speaker() already translates the raw member.party code
        // (SPK/CWM/DCWM/PRES/DPRES) into one of these via dbtypes.php's $parties
        // before $speaker ever reaches here - hyphenated, not spaced, and
        // Deputy-President wasn't checked for at all before this fix (so a Deputy
        // President's constituency was shown when it shouldn't have been, same as
        // every other chair role - Sentry only caught the Deputy Speaker case).
        $chairRoles = ['Speaker', 'Deputy-Speaker', 'President', 'Deputy-President'];
        if (!in_array($speaker['party'], $chairRoles) && $speaker['constituency']) {
            $desc .= $speaker['constituency'] . ', ';
        }
        $desc .= $speaker['party'];
        // isset() alone isn't enough - _get_speaker() only ever appends to
        // 'office', never sets it to [], but a caller building $speaker by hand
        // (eg a test fixture) could still pass an empty array through.
        if (!empty($speaker['office'])) {
            $desc .= ', ' . $speaker['office'][0]['pretty'];
        }
        return htmlentities(html_entity_decode($desc));
    }

    /**
     * Two-letter avatar-fallback initials (eg "PA" for Penny Allman-Payne), matching
     * the mockup's own placeholder avatars ("https://placehold.co/48x48/.../?text=LT"
     * for Lidia Thorpe) - falls back to whichever of first/last name is present when
     * only one is, and to '' when neither is (so callers can treat an empty string as
     * "nothing to show" the same way they'd treat null).
     *
     * $firstName/$lastName carry no type hints here - member.first_name/last_name
     * are nullable columns (db/schema.sql), and a real row can hand this function a
     * null. A string type hint would fatal with a TypeError instead of just
     * producing a blank initial - Sentry finding on #227.
     */
    public static function initials($firstName, $lastName): string {
        $initials = mb_substr((string) $firstName, 0, 1) . mb_substr((string) $lastName, 0, 1);
        return mb_strtoupper($initials);
    }

    /**
     * cleanBody() marks up moved motions, adds nofollow to links, spaces out
     * adjacent paragraphs and strips stray self-closed <i/> tags.
     *
     * Some hansard bodies contain a literal, empty "<i/>" between two real <i>...</i>
     * phrases (an artifact of the parser's XML-to-HTML conversion, likely a collapsed
     * empty <phrase italics="yes"> - see eg senate 2026-08-19.164, "Civil penalty
     * provision" / "Exception" definitions). HTML doesn't treat "<i/>" as self-closing
     * - browsers read it as an ordinary opening <i> with no matching close, which then
     * swallows every paragraph after it into one giant italic run for the rest of the
     * page.
     */
    public static function cleanBody(?string $body): string {
        $body ??= '';
        $body = str_replace('pwmotiontext="moved"', 'class="moved"', $body);
        $body = str_replace('<a href="h', '<a rel="nofollow" href="h', $body);
        $body = str_replace('<i/>', '', $body);
        return str_replace('</p><p', '</p> <p', $body);
    }

}

/**
 * One speaker, as HansardSpeechView::speakerEntry() gives them.
 */
class HansardSpeakerRosterEntry {
    public string $name;
    public ?string $initials = null;
    public ?string $url = null;
    public ?string $avatarUrl = null;
    public ?string $description = null;
    // Where this speaker first speaks in the front page's "Latest Activity" item,
    // unlike $url, their own profile page.
    public ?string $firstSpeechUrl = null;

}

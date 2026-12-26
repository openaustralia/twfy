<?php

/**
 * @file
 * Search helper functions for search page widgets.
 */

use Illuminate\Database\Eloquent\Builder;
use OpenAustralia\TWFY\Features\UserFeatures;
use OpenAustralia\TWFY\Models\Member;

/**
 * Escape text and highlight occurrences of the search term.
 *
 * @param  string  $text
 *                        Raw text to display.
 * @param  string  $searchterm
 *                              User search term.
 * @return string
 *                Escaped HTML with matched terms wrapped in highlight markup.
 */
function highlighted_html(string $text, string $searchterm): string
{
    $escaped_text = htmlentities($text);
    if ($searchterm === '') {
        return $escaped_text;
    }

    $escaped_searchterm = htmlentities($searchterm);
    $pattern = '/'.preg_quote($escaped_searchterm, '/').'/i';

    return preg_replace($pattern, '<span class="hi">$0</span>', $escaped_text);
}

/**
 * Render constituency/postcode matches.
 *
 * @param  array<string, mixed>  $args
 *                                      Search arguments.
 * @return false|null
 *                    Returns false on missing search input; otherwise null.
 */
function find_constituency(array $args)
{
    // We see if the user is searching for a postcode or constituency.
    global $PAGE;
    $db = getParlDB();

    if ($args['s'] != '') {
        $searchterm = $args['s'];
    } else {
        $PAGE->error_message('No search string');

        return false;
    }

    $constituencies = [];
    $constituency = '';
    $validpostcode = false;

    if (validate_postcode($searchterm)) {
        // Looks like a postcode - can we find the constituency?
        $constituencies = postcode_to_constituency($searchterm);
        if ($constituencies == '') {
            $constituencies = [];
        } else {
            $validpostcode = true;
        }
        if (! is_array($constituencies)) {
            $constituencies = [$constituencies];
        }
    }

    if ($constituencies == [] && $searchterm) {
        // No luck so far - let's see if they're searching for a constituency.
        $try = strtolower($searchterm);
        if (normalise_constituency_name($try)) {
            $constituency = normalise_constituency_name($try);
        } else {
            $q = $db->query(
                'SELECT DISTINCT
                    (SELECT name FROM constituency WHERE cons_id = o.cons_id AND main_name) AS name
                FROM constituency AS o WHERE name LIKE ?
                AND from_date <= DATE(NOW()) AND DATE(NOW()) <= to_date',
                "%$try%"
            );
            for ($n = 0; $n < $q->rows(); $n++) {
                $constituencies[] = $q->field($n, 'name');
            }
        }
    }

    if (count($constituencies) == 1) {
        $constituency = $constituencies[0];
    }

    if ($constituency != '') {
        // Got a match, display....
        $MEMBER = new \MEMBER(['constituency' => $constituency]);
        $URL = new URL('mp');
        if ($MEMBER->valid) {
            $URL->insert(['m' => $MEMBER->member_id()]);
            echo '<h3>MP for '.highlighted_html($constituency, $searchterm);
            if ($validpostcode) {
                // Display the postcode the user searched for.
                echo ' ('.htmlentities(strtoupper($args['s'])).')';
            }
            echo '</h3>';
            echo '<p><a href="'.htmlentities($URL->generate()).'"><strong>'.htmlentities($MEMBER->first_name()).' '.htmlentities($MEMBER->last_name())."</strong></a>\n                    (".htmlentities($MEMBER->party()).')</p>';
        }

    } elseif (count($constituencies)) {
        echo "<h3>MPs in constituencies matching '".htmlentities($searchterm)."'</h3><ul>";
        foreach ($constituencies as $constituency) {
            $MEMBER = new \MEMBER(['constituency' => $constituency]);
            $URL = new URL('mp');
            if ($MEMBER->valid) {
                $URL->insert(['m' => $MEMBER->member_id()]);
            }
            echo '<li><a href="'.htmlentities($URL->generate()).'"><strong>'.htmlentities($MEMBER->first_name()).' '.htmlentities($MEMBER->last_name()).'</strong></a>';
            echo '('.highlighted_html($constituency, $searchterm).', '.htmlentities($MEMBER->party()).')</li>';
        }
        echo '</ul>';
    }
}

/**
 * Render member matches for the search term.
 *
 * @param  array<string, mixed>  $args
 *                                      Search arguments.
 * @return false|null
 *                    Returns false on missing search input; otherwise null.
 */
function find_members(array $args)
{
    // Maybe there'll be a better place to put this at some point...
    global $PAGE, $parties;

    if ($args['s'] != '') {
        // $args['s'] should have been tidied up by the time we get here.
        // eg, by doing filter_user_input($s, 'strict');
        $searchstring = $args['s'];
    } else {
        $PAGE->error_message('No search string');

        return false;
    }

    $searchwords = explode(' ', preg_replace('#[^a-z ]#i', '', $searchstring));
    $params = [];

    // Clean up searchwords and handle special cases.
    $cleaned_words = [];
    foreach ($searchwords as $searchword) {
        $word = htmlentities($searchword);
        if (! strcasecmp($searchword, 'Opik')) {
            $word = '&Ouml;pik';
        }
        if (! empty($word)) {
            $cleaned_words[] = $word;
        }
    }
    $searchwords = $cleaned_words;

    // Pairs of patterns for the first and last names. A single word can be either name.
    if (count($searchwords) == 1) {
        $pairs = [[$searchwords[0], null], [null, $searchwords[0]]];
    } elseif (count($searchwords) == 2) {
        // We don't do anything special if there are more than two search words.
        // And here we're assuming the user's put the names in the right order.
        $pairs = [[$searchwords[0], $searchwords[1]], [$searchwords[1], $searchwords[0]]];
    } else {
        $pairs = [["$searchwords[0] $searchwords[1]", $searchwords[2]], [$searchwords[0], "$searchwords[1] $searchwords[2]"]];
    }

    $terms = Member::query()
        ->where(function (Builder $query) use ($pairs): void {
            foreach ($pairs as [$first, $last]) {
                $query->orWhere(function (Builder $both) use ($first, $last): void {
                    if ($first !== null) {
                        $both->where('first_name', 'like', "%$first%");
                    }
                    if ($last !== null) {
                        $both->where('last_name', 'like', "%$last%");
                    }
                });
            }
        })
        ->orderBy('last_name')
        ->orderBy('first_name')
        ->orderBy('person_id')
        ->orderByDesc('entered_house')
        ->get();
    if (! UserFeatures::enabledForCurrentUser(UserFeatures::STATE_PARLIAMENTS)) {
        $terms = $terms->reject(fn (Member $term): bool => $term->memberHouse()->state() !== null);
    }

    if ($terms->isNotEmpty()) {

        $URL1 = new URL('mp');
        $URL2 = new URL('peer');
        $members = [];

        // One result for each person, headed by their federal term if they have one, with a link to each state they
        // sat in too. Their state profiles are left out while the State parliaments feature is off for the visitor.
        foreach ($terms->groupBy('person_id') as $own) {
            $term = $own->first(fn (Member $each): bool => $each->memberHouse()->state() === null) ?? $own->first();
            $former = $term->isSitting() ? '' : 'formerly ';
            if ($term->house == 1) {
                $URL1->insert(['pid' => $term->person_id]);
                $s = '<a href="'.htmlentities($URL1->generate()).'"><strong>';
                $s .= htmlentities($term->first_name).' '.htmlentities($term->last_name).'</strong></a> ('.$former.htmlentities($term->constituency).', ';
            } elseif ($term->house == 2) {
                $URL2->insert(['pid' => $term->person_id]);
                $s = '<a href="'.htmlentities($URL2->generate()).'"><strong>';
                $s .= htmlentities(member_full_name($term->house, $term->title, $term->first_name, $term->last_name, $term->constituency));
                $s .= '</strong></a> (';
            } else {
                $s = '<a href="'.htmlentities($term->profile_url).'"><strong>'.htmlentities($term->full_name).'</strong></a> (';
                $s .= $former.htmlentities($term->constituency ?: $term->memberHouse()->title()).', ';
            }
            $party = $term->party;
            if (isset($parties[$party])) {
                $party = $parties[$party];
            }
            $s .= htmlentities($party).')';
            // The search index holds only federal speeches, so a state member's speeches are on their profile.
            $MOREURL = new URL('search');
            $MOREURL->insert(['pid' => $term->person_id, 'pop' => 1, 's' => null]);
            $more = $term->memberHouse()->state() === null ? $MOREURL->generate() : $term->profile_url.'#hansard';
            $s .= ' - <a href="'.htmlentities($more).'">View recent appearances</a>';
            $elsewhere = $own->reject(fn (Member $each): bool => $each->memberHouse()->state() === $term->memberHouse()->state())
                ->unique(fn (Member $each): string => $each->memberHouse()->state()->value);
            foreach ($elsewhere as $other) {
                $s .= ' - also in the <a href="'.htmlentities($other->profile_url).'">'.htmlentities($other->memberHouse()->state()->title()).' Parliament</a>';
            }
            $members[] = $s;
        }
        echo '<div id="people_results">';
        echo "<h3>Representatives matching '".htmlentities($searchstring)."'</h3>";
        echo '<ul>';
        echo '<li>'.implode("</li>\n\t<li>", $members).'</li>';
        echo '</ul>';
        echo '</div>';
    }

    // We don't display anything if there were no matches.

}

/**
 * Render links to glossary entries that match the search term.
 *
 * @param  array<string, mixed>  $args
 *                                      Search arguments.
 */
function find_glossary_items(array $args): void
{

    $searchterm = $args['s'];
    $GLOSSARY = new GLOSSARY($args);

    if (isset($GLOSSARY->num_search_matches) && $GLOSSARY->num_search_matches >= 1) {

        // Got a match(es), display....
        $URL = new URL('glossary');
        $URL->insert(['gl' => '']);

        echo '<h3>Matching glossary terms:</h3>';
        echo '<p>';
        $n = 1;
        foreach ($GLOSSARY->search_matches as $glossary_id => $term) {
            $URL->update(['gl' => $glossary_id]);
            echo '<a href="'.htmlentities($URL->generate()).'"><strong>'.htmlentities($term['title']).'</strong></a>';
            if ($n < $GLOSSARY->num_search_matches) {
                echo ', ';
            }
            $n++;
        }
        echo '</p>';
    }
}

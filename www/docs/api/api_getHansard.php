<?php

/**
 * @file
 */

include_once __DIR__.'/../../includes/easyparliament/member.php';

function api_getHansard_front()
{
    ?>
    <p class="!text-lg !text-slate-900">Fetch all Hansard.</p>

    <h4>Arguments</h4>
    <p>Note you can only supply <strong>one</strong> of the following at present.</p>
    <dl>
        <dt>search</dt>
        <dd>Fetch the data that contain this term.</dd>
        <dt>person</dt>
        <dd>Fetch the data by a particular person ID, either a <kbd>person_id</kbd> or a permanent <kbd>person_guid</kbd>.</dd>
        <dt>order (optional, when using search or person, defaults to date)</dt>
        <dd><kbd>d</kbd> for date, <kbd>r</kbd> for relevance, <kbd>p</kbd> for counts by speaker.
        Speaker counts ignore <kbd>page</kbd> and <kbd>num</kbd>. If nothing matches, the JSON response is <kbd>{}</kbd>.</dd>
        <dt>page (optional, when using search or person)</dt>
        <dd>Page number, starting at 1.</dd>
        <dt>num (optional, when using search or person)</dt>
        <dd>Results per page, up to 1,000. Omit this parameter or use 0 for the default of 20.</dd>
    </dl>

    <h4>Proof (draft) Hansard</h4>
    <p>Each item has a <kbd>proof</kbd> field. It is <kbd>true</kbd> when the Parliament had not yet published the final text when we fetched it, so the text may differ from the final version.
    It is <kbd>false</kbd> when the text was final when we fetched it, and <kbd>null</kbd> when we do not know.
    In XML output, <kbd>proof</kbd> contains <kbd>true</kbd> or <kbd>false</kbd>, and is empty when we do not know.</p>

    <?php
}

function api_getHansard_search($s)
{
    _api_getHansard_search([
        's' => $s,
        'pid' => get_http_var('person'),
    ]);
}

function api_getHansard_person($pid)
{
    _api_getHansard_search([
        'pid' => $pid,
    ]);
}

function _api_getHansard_date($type, $d)
{
    $args = ['date' => $d];
    $LIST = _api_getListObject($type);
    // Validation can print a message before the template sets the HTTP status.
    ob_start();
    try {
        $LIST->display('date', $args, 'api');
    } finally {
        ob_end_flush();
    }
}

function _api_getHansard_year($type, $y)
{
    $args = ['year' => $y];
    $LIST = _api_getListObject($type);
    $LIST->display('calendar', $args, 'api');
}

function _api_getHansard_search($array)
{
    $search = isset($array['s']) ? trim($array['s']) : '';
    $pid = api_person_id(trim($array['pid']));
    if ($pid === null) {
        api_error('Unknown person ID', 404);

        return;
    }
    $type = $array['type'] ?? '';
    $search = filter_user_input($search, 'strict');
    if ($pid) {
        $search .= ($search ? ' ' : '').'speaker:'.$pid;
    }
    if ($type) {
        $search .= ' section:'.$type;
    }

    $o = get_http_var('order');
    if ($o == 'p') {
        try {
            $data = search_by_usage($search);
        } catch (Exception $e) {
            \Sentry\captureException($e);
            api_error('Hansard search is unavailable', 500);

            return;
        }
        _api_getHansard_speaker_counts($data);

        return;
    }

    // Xapian requires an integer page size, even for a numeric query string.
    $num = get_http_var('num');
    if ($num !== '' && (! is_string($num) || ! ctype_digit($num))) {
        api_error('num must be a non-negative integer');

        return;
    }
    $size = min((int) $num ?: HANSARDLIST::DEFAULT_SEARCH_PAGE_SIZE, HANSARDLIST::MAX_SEARCH_PAGE_SIZE);
    $pagenum = get_http_var('page');
    if ($pagenum !== '') {
        if (! is_string($pagenum) || ! ctype_digit($pagenum) || (int) $pagenum < 1) {
            api_error('page must be a positive integer');

            return;
        }
        if (((int) $pagenum - 1) * $size > HANSARDLIST::MAX_SEARCH_OFFSET) {
            api_error('Page offset is too large');

            return;
        }
    }

    global $SEARCHENGINE;
    $SEARCHENGINE = new SEARCHENGINE($search);
    $args = [
        's' => $search,
        'p' => $pagenum,
        'num' => $size,
        'pop' => 1,
        'o' => ($o == 'd' || $o == 'r') ? $o : 'd',
    ];
    $LIST = new HANSARDLIST;
    $LIST->display('search', $args, 'api');
}

/**
 * The search helper reports an empty result as a special error.
 */
function _api_getHansard_speaker_counts(array $data): void
{
    if (isset($data['error'])) {
        if ($data['error'] === 'No results') {
            api_output([]);
        } else {
            api_error($data['error'], 500);
        }

        return;
    }

    $out = [];
    foreach ($data['speakers'] as $pid => $s) {
        $out[$pid] = [
            'house' => $s['house'],
            'name' => $s['name'],
            'party' => $s['party'],
            'count' => $s['count'],
            'mindate' => substr($s['pmindate'], 0, 7),
            'maxdate' => substr($s['pmaxdate'], 0, 7),
        ];
    }
    api_output($out);
}

function _api_getHansard_gid($type, $gid)
{
    $args = ['gid' => $gid];
    $LIST = _api_getListObject($type);

    return $LIST->display('gid', $args, 'api');
}

function _api_getHansard_department($type, $dept)
{
    $args = ['department' => $dept];
    $LIST = _api_getListObject($type);
    $LIST->display('department', $args, 'api');
}

function _api_getListObject($type)
{
    eval('$list = new '.strtoupper($type).'LIST;');

    return $list;
}

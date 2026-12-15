<?php

/**
 * @file
 */

include_once __DIR__ . "/../../includes/easyparliament/member.php";

/**
 *
 */
function api_getHansard_front() {
    ?>
    <p><big>Fetch all Hansard.</big></p>

    <h4>Arguments</h4>
    <p>Note you can only supply <strong>one</strong> of the following at present.</p>
    <dl>
        <dt>search</dt>
        <dd>Fetch the data that contain this term.</dd>
        <dt>person</dt>
        <dd>Fetch the data by a particular person ID.</dd>
        <dt>order (optional, when using search or person, defaults to date)</dt>
        <dd><kbd>d</kbd> for date ordering, <kbd>r</kbd> for relevance ordering, <kbd>p</kbd> for use by person.</dd>
        <dt>page (optional, when using search or person)</dt>
        <dd>Page of results to return.</dd>
        <dt>num (optional, when using search or person)</dt>
        <dd>Number of results to return.</dd>
    </dl>

    <h4>Proof (draft) Hansard</h4>
    <p>Each item has a <kbd>proof</kbd> field. It is <kbd>true</kbd> when the Parliament had not yet published the final text when we fetched it, so the text may differ from the final version.
    It is <kbd>false</kbd> when the text was final when we fetched it, and <kbd>null</kbd> when we do not know.
    In XML output, <kbd>proof</kbd> contains <kbd>true</kbd> or <kbd>false</kbd>, and is empty when we do not know.</p>

    <?php
}

/**
 *
 */
function api_getHansard_search($s) {
    _api_getHansard_search([
        's' => $s,
        'pid' => get_http_var('person')
    ]);
}

/**
 *
 */
function api_getHansard_person($pid) {
    _api_getHansard_search([
        'pid' => $pid
    ]);
}

/**
 *
 */
function _api_getHansard_date($type, $d) {
    // Check the date as display() does, so a bad one gets an API error, not the site's HTML error page.
    if (!preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $d, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        api_error('Invalid date format');
        return;
    }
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

/**
 *
 */
function _api_getHansard_year($type, $y) {
    $args = ['year' => $y];
    $LIST = _api_getListObject($type);
    $LIST->display('calendar', $args, 'api');
}

/**
 *
 */
function _api_getHansard_search($array) {
    $search = isset($array['s']) ? trim($array['s']) : '';
    $pid = trim($array['pid']);
    $type = $array['type'] ?? '';
    $search = filter_user_input($search, 'strict');
    if ($pid) {
        $search .= ($search ? ' ' : '') . 'speaker:' . $pid;
    }
    if ($type) {
        $search .= " section:" . $type;
    }

    $o = get_http_var('order');
    if ($o == 'p') {
        $data = search_by_usage($search);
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
        return;
    }

    global $SEARCHENGINE;
    $SEARCHENGINE = new SEARCHENGINE($search);
    // $query_desc_short = $SEARCHENGINE->query_description_short();
    $pagenum = get_http_var('page');
    $args = [
        's' => $search,
        'p' => $pagenum,
        'num' => get_http_var('num'),
        'pop' => 1,
        'o' => ($o == 'd' || $o == 'r') ? $o : 'd',
    ];
    $LIST = new HANSARDLIST();
    $LIST->display('search', $args, 'api');
}

/**
 *
 */
function _api_getHansard_gid($type, $gid) {
    $args = ['gid' => $gid];
    $LIST = _api_getListObject($type);
    return $LIST->display('gid', $args, 'api');
}

/**
 *
 */
function _api_getHansard_department($type, $dept) {
    $args = ['department' => $dept];
    $LIST = _api_getListObject($type);
    $LIST->display('department', $args, 'api');
}

/**
 *
 */
function _api_getListObject($type) {
    eval('$list = new ' . strtoupper($type) . 'LIST;');
    return $list;
}

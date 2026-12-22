<?php

/**
 * @file
 */

/**
 *
 */
function api_getSenator_front() {
    ?>
    <p><big>Fetch a particular Senator.</big></p>

    <h4>Arguments</h4>
    <dl>
        <dt>id (required)</dt>
        <dd>If you know the person ID for the Senator you want, this will return data for that person.</dd>
    </dl>

    <?php
}

/**
 *
 */
function _api_getSenator_row($row) {
    global $parties;
    $row['full_name'] = member_full_name(
        $row['house'],
        $row['title'],
        $row['first_name'],
        $row['last_name'],
        $row['constituency']
    );
    if (isset($parties[$row['party']])) {
        $row['party'] = $parties[$row['party']];
    }
    $row = array_map(fn ($value): string => html_entity_decode((string) $value), $row);
    return $row;
}

/**
 *
 */
function api_getSenator_id(int $id) {

    $q = parlDBQuery("SELECT * from member
		WHERE house=2 AND person_id = ?
		ORDER BY left_house DESC", $id);
    if ($q->rows()) {
        $output = [];
        $last_mod = 0;
        for ($i = 0; $i < $q->rows(); $i++) {
            $out = _api_getSenator_row($q->row($i));
            $output[] = $out;
            $time = strtotime($q->field($i, 'lastupdate'));
            if ($time > $last_mod) {
                $last_mod = $time;
            }
        }
        api_output($output, $last_mod);
    } else {
        api_error('Unknown person ID', 404);
    }
}

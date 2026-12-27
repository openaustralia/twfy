<?php

/**
 * @file
 */

/**
 *
 */
function api_getConstituency_front() {
    ?>
    <p class="!text-lg !text-slate-900">Fetch an electoral division.</p>

    <h4>Arguments</h4>
    <dl>
        <dt>postcode</dt>
        <dd>Fetch the electoral division for a given postcode.</dd>
    </dl>

    <h4>Example Response</h4>
    <pre>{ name : "Macquarie" }</pre>
    <h4>Error Codes</h4>
    <p></p>

    <?php
}

/**
 *
 */
function api_getconstituency_postcode($pc) {
    $pc = preg_replace('#[^0-9]#i', '', $pc);
    if (is_postcode($pc)) {
        $constituency = postcode_to_constituency($pc);
        if ($constituency == 'CONNECTION_TIMED_OUT') {
            api_error('Connection timed out', 500);
        } elseif ($constituency) {
            $output['name'] = html_entity_decode($constituency);
            api_output($output);
        } else {
            api_error('Unknown postcode', 404);
        }
    } else {
        api_error('Invalid postcode');
    }
}

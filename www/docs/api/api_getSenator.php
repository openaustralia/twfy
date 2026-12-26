<?php

/**
 * @file
 */

use OpenAustralia\TWFY\Enums\House;

include_once 'api_getMP.php';

/**
 *
 */
function api_getSenator_front() {
    ?>
    <p class="!text-lg !text-slate-900">Fetch a particular Senator.</p>

    <h4>Arguments</h4>
    <dl>
        <dt>id (required)</dt>
        <dd>If you know the person ID for the Senator you want, this will return data for that person.</dd>
    </dl>

    <?php
}

/**
 * Every Senate term of one person, latest first.
 */
function api_getSenator_id(int $id): void {
    _api_getMP_person(House::Senate, $id);
}

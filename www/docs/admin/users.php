<?php

/**
 * @file
 * Every user and their role.
 */

include_once __DIR__.'/../../includes/easyparliament/init.php';

use OpenAustralia\TWFY\Admin\UsersController;

(new UsersController)->index();

<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$users = $DB->get_records('user', ['deleted' => 0]);
foreach ($users as $u) {
    echo $u->id . ': ' . $u->username . ' (' . $u->email . ')' . PHP_EOL;
}


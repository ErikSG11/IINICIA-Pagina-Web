<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$roles = $DB->get_records('role');
foreach ($roles as $r) {
    echo "ID: " . $r->id . " | Shortname: " . $r->shortname . " | Name: " . $r->name . PHP_EOL;
}


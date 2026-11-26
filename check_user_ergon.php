<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$cols = $DB->get_columns('iinicia_solicitudes');
echo "COLUMNS IN iinicia_solicitudes:" . PHP_EOL;
foreach ($cols as $name => $c) {
    echo " -> $name (" . $c->type . ")" . PHP_EOL;
}

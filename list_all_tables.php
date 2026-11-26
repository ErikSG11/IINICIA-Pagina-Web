<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$tables = $DB->get_tables();
$iinicia_tables = [];
foreach ($tables as $t) {
    if (strpos($t, 'iinicia') !== false) {
        $iinicia_tables[] = $t;
    }
}
echo "Tablas personalizadas IINICIA en MariaDB:" . PHP_EOL;
print_r($iinicia_tables);

echo "Total tablas en BD: " . count($tables) . PHP_EOL;


<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

global $DB;

try {
    $DB->execute("ALTER TABLE {iinicia_solicitudes} ADD COLUMN IF NOT EXISTS document_name VARCHAR(255) DEFAULT NULL");
    $DB->execute("ALTER TABLE {iinicia_solicitudes} ADD COLUMN IF NOT EXISTS document_url VARCHAR(500) DEFAULT NULL");
    echo "¡Columnas document_name y document_url agregadas con éxito a iinicia_solicitudes!" . PHP_EOL;
} catch (\Throwable $e) {
    echo "Error: " . $e->getMessage() . PHP_EOL;
}

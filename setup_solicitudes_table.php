<?php
define('CLI_SCRIPT', true);
require('/var/www/html/public/config.php');

$sql = "CREATE TABLE IF NOT EXISTS {iinicia_solicitudes} (
    id BIGINT(10) AUTO_INCREMENT PRIMARY KEY,
    fullname VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    password VARCHAR(255) NOT NULL,
    requested_role VARCHAR(50) NOT NULL,
    status VARCHAR(50) DEFAULT 'pendiente',
    timecreated BIGINT(10) NOT NULL,
    timemodified BIGINT(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$DB->execute($sql);
echo "SUCCESS: Table mdl_iinicia_solicitudes created successfully.\n";

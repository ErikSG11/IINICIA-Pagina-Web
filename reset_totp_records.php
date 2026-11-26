<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
$DB->delete_records('tool_mfa', ['factor' => 'totp']);
echo "Cleaned test records successfully." . PHP_EOL;


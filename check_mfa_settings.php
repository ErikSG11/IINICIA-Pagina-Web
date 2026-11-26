<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$settings = [
    'tool_mfa' => get_config('tool_mfa'),
    'factor_totp' => get_config('factor_totp'),
    'factor_role' => get_config('factor_role'),
    'factor_email' => get_config('factor_email'),
];

print_r($settings);


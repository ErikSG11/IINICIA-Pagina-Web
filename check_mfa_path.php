<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$pm = core_plugin_manager::instance();
$info = $pm->get_plugin_info('tool_mfa');
echo "tool_mfa Path: " . $info->rootdir . PHP_EOL;
$totp_info = $pm->get_plugin_info('factor_totp');
echo "factor_totp Path: " . $totp_info->rootdir . PHP_EOL;

// Check settings for tool_mfa
$mfa_settings = get_config('tool_mfa');
print_r($mfa_settings);


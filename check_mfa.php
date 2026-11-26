<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

echo "Moodle release: " . $CFG->release . PHP_EOL;
echo "Moodle version: " . $CFG->version . PHP_EOL;

$tool_plugins = core_plugin_manager::instance()->get_plugins_of_type('tool');
echo "tool_mfa present? " . (isset($tool_plugins['mfa']) ? 'YES' : 'NO') . PHP_EOL;

$factor_plugins = core_plugin_manager::instance()->get_plugins_of_type('factor');
echo "factor plugins: " . implode(', ', array_keys($factor_plugins)) . PHP_EOL;

// Check current config for mfa
$mfa_enabled = get_config('tool_mfa', 'enabled');
echo "tool_mfa enabled? " . ($mfa_enabled ? 'YES' : 'NO') . PHP_EOL;

// Check factor_totp config
$totp_enabled = get_config('factor_totp', 'enabled');
echo "factor_totp enabled? " . ($totp_enabled ? 'YES' : 'NO') . PHP_EOL;


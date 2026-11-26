<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$factors = \tool_mfa\plugininfo\factor::get_factors();
foreach ($factors as $factor) {
    echo "Factor: " . $factor->name . " | Enabled: " . ($factor->is_enabled() ? 'YES' : 'NO') . " | Weight: " . $factor->get_weight() . PHP_EOL;
}


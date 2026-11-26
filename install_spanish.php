<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/componentlib.class.php');

echo "=== Installing Spanish Language Packs ===\n";

$installer = new lang_installer(['es', 'es_mx']);
$results = $installer->run();
print_r($results);

// Set default language to Spanish
set_config('lang', 'es');

// Also update language settings:
// 1. Force site language so all users see Spanish by default
set_config('langmenu', 1); // allow language menu
set_config('autolang', 0); // do not auto detect browser language if it prefers en

// Update all existing users in the database to Spanish
$DB->execute("UPDATE {user} SET lang = 'es' WHERE deleted = 0");
echo "All users updated to 'es'\n";

// Purge caches
purge_all_caches();
echo "Caches purged successfully. Moodle is now 100% Spanish!\n";


<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$admin = $DB->get_record('user', ['username' => 'admin']);
$prof = $DB->get_record('user', ['username' => 'profesor']);
$stud = $DB->get_record('user', ['username' => 'estudiante']);

// Test with roles 2,3,4,5
set_config('roles', '2,3,4,5', 'factor_role');
$factor_role = \tool_mfa\plugininfo\factor::get_factor('role');

\core\session\manager::init_empty_session();
\core\session\manager::set_user($admin);
echo "Admin state: " . $factor_role->get_state() . PHP_EOL;

\core\session\manager::init_empty_session();
\core\session\manager::set_user($prof);
echo "Profesor state: " . $factor_role->get_state() . PHP_EOL;

\core\session\manager::init_empty_session();
\core\session\manager::set_user($stud);
echo "Estudiante state: " . $factor_role->get_state() . PHP_EOL;


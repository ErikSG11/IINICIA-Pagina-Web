<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

$prof = $DB->get_record('user', ['username' => 'profesor']);
$stud = $DB->get_record('user', ['username' => 'estudiante']);
$admin = $DB->get_record('user', ['username' => 'admin']);

echo "Profesor system roles: " . PHP_EOL;
$syscon = context_system::instance();
print_r(get_user_roles($syscon, $prof->id));

echo "Profesor all role assignments: " . PHP_EOL;
$ras = $DB->get_records('role_assignments', ['userid' => $prof->id]);
foreach ($ras as $ra) {
    $r = $DB->get_record('role', ['id' => $ra->roleid]);
    echo "Role: " . $r->shortname . " (id " . $r->id . ") in context " . $ra->contextid . PHP_EOL;
}

echo "Estudiante all role assignments: " . PHP_EOL;
$ras = $DB->get_records('role_assignments', ['userid' => $stud->id]);
foreach ($ras as $ra) {
    $r = $DB->get_record('role', ['id' => $ra->roleid]);
    echo "Role: " . $r->shortname . " (id " . $r->id . ") in context " . $ra->contextid . PHP_EOL;
}


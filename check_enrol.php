<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/enrollib.php');

$prof = $DB->get_record('user', ['username' => 'profesor']);
\core\session\manager::init_empty_session();
\core\session\manager::set_user($prof);
$course = $DB->get_record('course', ['id' => 2]);
$context = context_course::instance($course->id);
$manual = enrol_get_plugin('manual');
$instance = $DB->get_record('enrol', ['courseid' => 2, 'enrol' => 'manual']);

echo "User: " . $prof->username . " (id " . $prof->id . ")\n";
echo "Can manual enrol? " . ($manual->can_enrol($instance) ? "YES" : "NO") . "\n";

// Check if enrolling works directly
$st = $DB->get_record('user', ['username' => 'estudiante']);
echo "Student id: " . $st->id . "\n";
echo "Is student enrolled? " . (is_enrolled($context, $st->id) ? "YES" : "NO") . "\n";


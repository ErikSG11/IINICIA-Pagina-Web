<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/enrollib.php');

$course = $DB->get_record('course', ['id' => 2]);
$context = context_course::instance($course->id);
$student = $DB->get_record('user', ['username' => 'estudiante']);
$manual = enrol_get_plugin('manual');
$instances = enrol_get_instances($course->id, true);
$manual_instance = null;
foreach ($instances as $inst) {
    if ($inst->enrol === 'manual') {
        $manual_instance = $inst;
        break;
    }
}

// 1. Unenrol student
$manual->unenrol_user($manual_instance, $student->id);
echo "Student unenrolled. Enrolled? " . (is_enrolled($context, $student->id) ? 'YES' : 'NO') . PHP_EOL;


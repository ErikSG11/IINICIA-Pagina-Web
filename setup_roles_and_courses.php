<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/user/lib.php');

global $DB, $CFG;

echo "--- 1. CREANDO O VERIFICANDO CURSO PROPEDÉUTICO ---" . PHP_EOL;
$prop_course = $DB->get_record('course', ['shortname' => 'PROP-2026']);
if (!$prop_course) {
    $cdata = new stdClass();
    $cdata->fullname = 'Curso Propedéutico y Admisión 2026';
    $cdata->shortname = 'PROP-2026';
    $cdata->idnumber = 'PROP2026';
    $cdata->summary = 'Curso de preparación propedéutica, inducción institucional y guía para aspirantes de nuevo ingreso a IINICIA.';
    $cdata->summaryformat = FORMAT_HTML;
    $cdata->category = 1;
    $cdata->format = 'topics';
    $cdata->numsections = 3;
    $cdata->startdate = time();
    $cdata->visible = 1;
    $prop_course = create_course($cdata);
    echo "¡Curso Propedéutico creado con ID: {$prop_course->id}!" . PHP_EOL;
} else {
    echo "Curso Propedéutico ya existe con ID: {$prop_course->id}" . PHP_EOL;
}

echo "--- 2. CREANDO USUARIOS DEMO PARA LOS 5 ROLES ---" . PHP_EOL;

$demo_users = [
    [
        'username' => 'admin_demo',
        'email' => 'admin@iinicia.org',
        'firstname' => 'Administrador',
        'lastname' => 'General',
        'password' => 'admin123',
        'role' => 'admin',
        'roleid' => 1
    ],
    [
        'username' => 'coordinador_demo',
        'email' => 'coordinador@iinicia.org',
        'firstname' => 'Ing. Laura',
        'lastname' => 'Morales',
        'password' => 'coordinador123',
        'role' => 'coordinador',
        'roleid' => 2 // Manager / Coordinador
    ],
    [
        'username' => 'profesor_demo',
        'email' => 'profesor@iinicia.org',
        'firstname' => 'Dr. Roberto',
        'lastname' => 'Méndez',
        'password' => 'profesor123',
        'role' => 'maestro',
        'roleid' => 3 // Editing teacher
    ],
    [
        'username' => 'estudiante_demo',
        'email' => 'estudiante@iinicia.org',
        'firstname' => 'Erik',
        'lastname' => 'Sánchez Mendoza',
        'password' => '12345678',
        'role' => 'alumno',
        'roleid' => 5 // Student
    ],
    [
        'username' => 'aspirante_demo',
        'email' => 'aspirante@iinicia.org',
        'firstname' => 'Carlos',
        'lastname' => 'Ruiz',
        'password' => 'aspirante123',
        'role' => 'aspirante',
        'roleid' => 5 // Student (restricted to propedeutico)
    ]
];

$syscontext = context_system::instance();

foreach ($demo_users as $du) {
    $existing = $DB->get_record('user', ['email' => $du['email'], 'deleted' => 0]);
    if (!$existing) {
        $u = new stdClass();
        $u->auth = 'manual';
        $u->confirmed = 1;
        $u->mnethostid = $CFG->mnet_localhost_id;
        $u->username = $du['username'];
        $u->firstname = $du['firstname'];
        $u->lastname = $du['lastname'];
        $u->email = $du['email'];
        $u->password = hash_internal_user_password($du['password']);
        $u->lang = 'es';
        $u->timecreated = time();
        $u->timemodified = time();
        $uid = user_create_user($u, false, false);
        echo "Usuario {$du['email']} creado con ID: $uid" . PHP_EOL;
    } else {
        $uid = $existing->id;
        $existing->password = hash_internal_user_password($du['password']);
        $DB->update_record('user', $existing);
        echo "Usuario {$du['email']} actualizado (ID: $uid)" . PHP_EOL;
    }

    // Registrar en iinicia_solicitudes como aprobado
    $sol = $DB->get_record('iinicia_solicitudes', ['email' => $du['email']]);
    if (!$sol) {
        $sol_rec = new stdClass();
        $sol_rec->fullname = $du['firstname'] . ' ' . $du['lastname'];
        $sol_rec->email = $du['email'];
        $sol_rec->password = hash_internal_user_password($du['password']);
        $sol_rec->requested_role = $du['role'];
        $sol_rec->status = 'aprobado';
        $sol_rec->timecreated = time();
        $sol_rec->timemodified = time();
        $DB->insert_record('iinicia_solicitudes', $sol_rec);
    } else {
        $DB->set_field('iinicia_solicitudes', 'requested_role', $du['role'], ['id' => $sol->id]);
        $DB->set_field('iinicia_solicitudes', 'status', 'aprobado', ['id' => $sol->id]);
    }

    // Asignar rol a nivel sistema
    if ($du['role'] === 'admin') {
        role_assign(1, $uid, $syscontext->id);
    } else if ($du['role'] === 'coordinador') {
        role_assign(2, $uid, $syscontext->id);
    }
}

echo "--- ¡CONFIGURACIÓN DE LOS 5 ROLES COMPLETADA CON ÉXITO! ---" . PHP_EOL;

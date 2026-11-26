<?php
define('CLI_SCRIPT', true);
require('/var/www/html/public/config.php');

$now = time();
$requests = [
    [
        'fullname' => 'Sofía Ramírez Herrera',
        'email' => 'sofia.ramirez@iinicia.org',
        'password' => hash_internal_user_password('Estudiante123!'),
        'requested_role' => 'alumno',
        'status' => 'pendiente',
        'timecreated' => $now - 3600,
        'timemodified' => $now - 3600
    ],
    [
        'fullname' => 'Ing. Carlos Mendoza Silva',
        'email' => 'carlos.mendoza@iinicia.org',
        'password' => hash_internal_user_password('Profesor123!'),
        'requested_role' => 'maestro',
        'status' => 'pendiente',
        'timecreated' => $now - 1800,
        'timemodified' => $now - 1800
    ]
];

foreach ($requests as $r) {
    if (!$DB->record_exists('iinicia_solicitudes', ['email' => $r['email'], 'status' => 'pendiente'])) {
        $DB->insert_record('iinicia_solicitudes', (object)$r);
        echo "Inserted solicitud for: {$r['fullname']}\n";
    }
}
echo "Pending solicitudes prepared!\n";


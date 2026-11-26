<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require('/var/www/html/public/iinicia_supabase.php');

echo "--- EXPORTING COURSES TO SUPABASE ---" . PHP_EOL;

// 1. Cursos
$courses = $DB->get_records_select('course', 'id > 1');
foreach ($courses as $c) {
    // Buscar profesor asignado
    $context = context_course::instance($c->id);
    $teachers = get_role_users(3, $context); // 3 = editingteacher
    if (empty($teachers)) {
        $teachers = get_role_users(2, $context); // o maestro
    }
    $tname = 'Profesor Asignado';
    $temail = 'profesor@iinicia.org';
    if (!empty($teachers)) {
        $t = reset($teachers);
        $tname = fullname($t);
        $temail = $t->email;
    }

    $palette = ['#4f46e5', '#0284c7', '#0d9488', '#16a34a', '#d97706', '#dc2626', '#9333ea'];
    $color = $palette[$c->id % count($palette)];

    $payload = [
        'moodle_id' => $c->id,
        'fullname' => $c->fullname,
        'shortname' => $c->shortname,
        'summary' => strip_tags($c->summary ?? ''),
        'teacher_name' => $tname,
        'teacher_email' => $temail,
        'color' => $color
    ];

    $res = iinicia_supabase_request('cursos', 'POST', $payload);
    echo "Curso [{$c->id}] {$c->fullname} -> Supabase Code: " . $res['code'] . PHP_EOL;
}

// 2. Publicaciones existentes
if ($DB->get_manager()->table_exists('iinicia_posts')) {
    $posts = $DB->get_records('iinicia_posts');
    foreach ($posts as $p) {
        $u = $DB->get_record('user', ['id' => $p->userid]);
        $payload = [
            'course_id' => $p->courseid,
            'parent_id' => $p->parentid,
            'channel' => $p->channel ?: 'general',
            'author_name' => $u ? fullname($u) : 'Usuario',
            'author_email' => $u ? $u->email : '',
            'author_role' => 'alumno',
            'message' => $p->message,
            'attachment_url' => $p->attachment_url ?? null,
            'attachment_name' => $p->attachment_name ?? null
        ];
        $res = iinicia_supabase_request('publicaciones', 'POST', $payload);
        echo "Post [{$p->id}] -> Supabase Code: " . $res['code'] . PHP_EOL;
    }
}

// 3. Tareas existentes
if ($DB->get_manager()->table_exists('iinicia_tasks')) {
    $tasks = $DB->get_records('iinicia_tasks');
    foreach ($tasks as $t) {
        $u = $DB->get_record('user', ['id' => $t->teacherid]);
        $payload = [
            'course_id' => $t->courseid,
            'channel' => $t->channel ?: 'general',
            'teacher_name' => $u ? fullname($u) : 'Profesor',
            'teacher_email' => $u ? $u->email : 'profesor@iinicia.org',
            'title' => $t->title,
            'description' => strip_tags($t->description ?? ''),
            'duedate' => $t->duedate ? date('c', $t->duedate) : null,
            'points' => (int)($t->points ?? 100),
            'attachment_url' => $t->attachment_url ?? null,
            'attachment_name' => $t->attachment ?? null
        ];
        $res = iinicia_supabase_request('tareas', 'POST', $payload);
        echo "Tarea [{$t->id}] -> Supabase Code: " . $res['code'] . PHP_EOL;
    }
}


<?php
// Antigravity Supabase Integration Helper for IINICIA

define('IINICIA_SUPABASE_URL', 'https://nyafinosddiniujwxlkr.supabase.co');
define('IINICIA_SUPABASE_KEY', 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6Im55YWZpbm9zZGRpbml1and4bGtyIiwicm9sZSI6ImFub24iLCJpYXQiOjE3OTMyNzg3ODAsImV4cCI6MjEwODg1NDc4MH0.x9QotCRtEfXnx1mdfGcnqk85QgDrQdw71R4InEkV_68');

function iinicia_supabase_request($endpoint, $method = 'GET', $body = null) {
    $url = IINICIA_SUPABASE_URL . '/rest/v1/' . ltrim($endpoint, '/');
    $ch = curl_init($url);
    $headers = [
        'apikey: ' . IINICIA_SUPABASE_KEY,
        'Authorization: Bearer ' . IINICIA_SUPABASE_KEY,
        'Content-Type: application/json',
        'Prefer: return=minimal'
    ];
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body));
        }
    } else if ($method === 'PATCH') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body));
        }
    }

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['code' => $http_code, 'data' => json_decode($response, true)];
}

/**
 * Sincroniza las solicitudes pendientes desde Supabase Cloud hacia la base de datos local MariaDB.
 */
function iinicia_sync_pending_from_supabase($DB) {
    try {
        $res = iinicia_supabase_request('mdl_iinicia_solicitudes?status=eq.pendiente');
        if (!empty($res['data']) && is_array($res['data'])) {
            foreach ($res['data'] as $row) {
                $email = clean_param($row['email'] ?? '', PARAM_EMAIL);
                if (empty($email)) continue;

                $existing = $DB->get_record('iinicia_solicitudes', ['email' => $email]);
                if (!$existing) {
                    $fullname = clean_text($row['fullname'] ?? ($row['nombre_completo'] ?? ''), PARAM_TEXT);
                    $raw_pass = $row['password'] ?? '123456';
                    $pass_hash = (strpos($raw_pass, '$') === 0) ? $raw_pass : hash_internal_user_password($raw_pass);
                    $role = strtolower(clean_param($row['requested_role'] ?? ($row['role'] ?? 'alumno'), PARAM_ALPHA));
                    if (!in_array($role, ['alumno', 'maestro', 'admin'])) {
                        $role = 'alumno';
                    }

                    $now = time();
                    $new_rec = new stdClass();
                    $new_rec->fullname = $fullname ?: 'Usuario Móvil';
                    $new_rec->email = $email;
                    $new_rec->password = $pass_hash;
                    $new_rec->requested_role = $role;
                    $new_rec->status = 'pendiente';
                    $new_rec->timecreated = $now;
                    $new_rec->timemodified = $now;
                    $DB->insert_record('iinicia_solicitudes', $new_rec);
                } else if ($existing->status === 'aprobado' && $row['status'] !== 'aprobado') {
                    iinicia_supabase_update_status($email, 'aprobado');
                }
            }
        }
    } catch (\Throwable $e) {
        error_log("Error syncing from Supabase: " . $e->getMessage());
    }
}

/**
 * Actualiza el estado de una solicitud en Supabase Cloud.
 */
function iinicia_supabase_update_status($email, $new_status) {
    $email_encoded = urlencode($email);
    return iinicia_supabase_request("mdl_iinicia_solicitudes?email=eq.{$email_encoded}", 'PATCH', [
        'status' => $new_status
    ]);
}

/**
 * Inserta una nueva solicitud en Supabase Cloud cuando se registre desde la web.
 */
function iinicia_supabase_insert_solicitud($fullname, $email, $password, $role) {
    return iinicia_supabase_request("mdl_iinicia_solicitudes", 'POST', [
        'fullname' => $fullname,
        'nombre_completo' => $fullname,
        'email' => $email,
        'password' => $password,
        'role' => $role,
        'requested_role' => $role,
        'status' => 'pendiente'
    ]);
}

/**
 * Sincroniza una materia / curso con Supabase.
 */
function iinicia_supabase_sync_course($course, $teacher_id = 0) {
    global $DB;
    $tname = 'Profesor Asignado';
    $temail = 'profesor@iinicia.org';
    if ($teacher_id > 0) {
        $t = $DB->get_record('user', ['id' => $teacher_id]);
        if ($t) {
            $tname = fullname($t);
            $temail = $t->email;
        }
    }
    $palette = ['#4f46e5', '#0284c7', '#0d9488', '#16a34a', '#d97706', '#dc2626', '#9333ea'];
    $color = $palette[$course->id % count($palette)];

    return iinicia_supabase_request('cursos', 'POST', [
        'moodle_id' => $course->id,
        'fullname' => $course->fullname,
        'shortname' => $course->shortname,
        'summary' => strip_tags($course->summary ?? ''),
        'teacher_name' => $tname,
        'teacher_email' => $temail,
        'color' => $color
    ]);
}

/**
 * Sincroniza una publicación o respuesta en el canal.
 */
function iinicia_supabase_sync_post($course_id, $parent_id, $channel, $user, $message, $attach_url = null, $attach_name = null) {
    return iinicia_supabase_request('publicaciones', 'POST', [
        'course_id' => $course_id,
        'parent_id' => $parent_id ?: 0,
        'channel' => $channel ?: 'general',
        'author_name' => fullname($user),
        'author_email' => $user->email,
        'author_role' => 'alumno',
        'message' => $message,
        'attachment_url' => $attach_url,
        'attachment_name' => $attach_name
    ]);
}

/**
 * Sincroniza una tarea creada por un profesor.
 */
function iinicia_supabase_sync_task($course_id, $channel, $user, $title, $description, $duedate, $points, $attach_url = null, $attach_name = null) {
    return iinicia_supabase_request('tareas', 'POST', [
        'course_id' => $course_id,
        'channel' => $channel ?: 'general',
        'teacher_name' => fullname($user),
        'teacher_email' => $user->email,
        'title' => $title,
        'description' => strip_tags($description ?? ''),
        'duedate' => $duedate ? date('c', $duedate) : null,
        'points' => (int)($points ?? 100),
        'attachment_url' => $attach_url,
        'attachment_name' => $attach_name
    ]);
}

/**
 * Sincroniza una entrega de tarea de un alumno.
 */
function iinicia_supabase_sync_submission($task_id, $user, $content, $file_url = null, $file_name = null) {
    return iinicia_supabase_request('entregas', 'POST', [
        'task_id' => $task_id,
        'student_name' => fullname($user),
        'student_email' => $user->email,
        'content' => $content,
        'file_url' => $file_url,
        'file_name' => $file_name,
        'status' => 'entregada'
    ]);
}

/**
 * Sincroniza un archivo compartido en la pestaña Archivos.
 */
function iinicia_supabase_sync_file($course_id, $user, $filename, $fileurl, $filesize = '') {
    return iinicia_supabase_request('archivos_clase', 'POST', [
        'course_id' => $course_id,
        'uploader_name' => fullname($user),
        'uploader_email' => $user->email,
        'filename' => $filename,
        'fileurl' => $fileurl,
        'filesize' => $filesize
    ]);
}


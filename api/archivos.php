<?php
// Endpoint REST de Archivos y Recursos de Clase para IINICIA
require_once(__DIR__ . '/api_helper.php');

$user = api_require_auth();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $course_id = clean_param($_GET['course_id'] ?? 0, PARAM_INT);
    if ($course_id < 2) {
        api_error('El parámetro course_id es requerido.');
    }

    if (!$DB->get_manager()->table_exists('iinicia_shared_files')) {
        api_response(true, [], 'No hay archivos compartidos en esta clase.');
    }

    $files = $DB->get_records_sql("
        SELECT f.*, u.firstname, u.lastname, u.email
        FROM {iinicia_shared_files} f
        JOIN {user} u ON u.id = f.userid
        WHERE f.courseid = :cid
        ORDER BY f.timecreated DESC
    ", ['cid' => $course_id]);

    $file_list = [];
    foreach ($files as $f) {
        $f_user = (object)['id' => $f->userid, 'email' => $f->email];
        $file_list[] = [
            'id' => (int)$f->id,
            'course_id' => (int)$f->courseid,
            'channel' => $f->channel ?? 'general',
            'filename' => $f->filename,
            'fileurl' => $f->fileurl,
            'filesize' => $f->filesize,
            'filetype' => $f->filetype,
            'uploader_name' => $f->firstname . ' ' . $f->lastname,
            'uploader_role' => api_get_user_role($f_user),
            'timecreated' => (int)$f->timecreated,
            'formatted_date' => date('d/m/Y H:i', $f->timecreated)
        ];
    }

    api_response(true, $file_list, 'Archivos compartidos obtenidos con éxito (' . count($file_list) . ' recursos).');
}

api_error('Método HTTP no soportado para archivos.php. Utiliza GET.', 405);

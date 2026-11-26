<?php
// Endpoint REST de Publicaciones y Muro estilo Teams para IINICIA
require_once(__DIR__ . '/api_helper.php');

$user = api_require_auth();
$user_role = api_get_user_role($user);
$method = $_SERVER['REQUEST_METHOD'];
$data = api_get_request_data();

// ==========================================
// 1. OBTENER PUBLICACIONES DEL CANAL (GET)
// ==========================================
if ($method === 'GET') {
    $course_id = clean_param($_GET['course_id'] ?? 0, PARAM_INT);
    $channel = clean_param($_GET['channel'] ?? 'general', PARAM_ALPHA);

    if ($course_id < 2) {
        api_error('El parámetro course_id es requerido y debe ser un curso válido.');
    }

    $valid_channels = ['general', 'dudas', 'material'];
    if (!in_array($channel, $valid_channels)) {
        $channel = 'general';
    }

    if (!$DB->get_manager()->table_exists('iinicia_posts')) {
        api_response(true, [], 'No hay publicaciones disponibles.');
    }

    // 1.1 Consultar posts principales (parentid = 0)
    $posts = $DB->get_records_sql("
        SELECT p.*, u.firstname, u.lastname, u.email
        FROM {iinicia_posts} p
        JOIN {user} u ON u.id = p.userid
        WHERE p.courseid = :cid AND p.parentid = 0 AND p.channel = :channel
        ORDER BY p.timecreated ASC
    ", ['cid' => $course_id, 'channel' => $channel]);

    // 1.2 Consultar respuestas (parentid > 0)
    $replies = $DB->get_records_sql("
        SELECT p.*, u.firstname, u.lastname, u.email
        FROM {iinicia_posts} p
        JOIN {user} u ON u.id = p.userid
        WHERE p.courseid = :cid AND p.parentid > 0
        ORDER BY p.timecreated ASC
    ", ['cid' => $course_id]);

    $replies_by_parent = [];
    foreach ($replies as $r) {
        $r_user = (object)['id' => $r->userid, 'email' => $r->email];
        $replies_by_parent[$r->parentid][] = [
            'id' => (int)$r->id,
            'parent_id' => (int)$r->parentid,
            'author_id' => (int)$r->userid,
            'author_name' => $r->firstname . ' ' . $r->lastname,
            'author_email' => $r->email,
            'author_role' => api_get_user_role($r_user),
            'message' => $r->message,
            'attachment' => $r->attachment,
            'attachment_url' => $r->attachment_url,
            'timecreated' => (int)$r->timecreated,
            'formatted_date' => date('d/m/Y H:i', $r->timecreated)
        ];
    }

    $formatted_posts = [];
    foreach ($posts as $p) {
        $p_user = (object)['id' => $p->userid, 'email' => $p->email];
        $formatted_posts[] = [
            'id' => (int)$p->id,
            'course_id' => (int)$p->courseid,
            'channel' => $p->channel,
            'title' => $p->title,
            'message' => $p->message,
            'attachment' => $p->attachment,
            'attachment_url' => $p->attachment_url,
            'author_id' => (int)$p->userid,
            'author_name' => $p->firstname . ' ' . $p->lastname,
            'author_email' => $p->email,
            'author_role' => api_get_user_role($p_user),
            'timecreated' => (int)$p->timecreated,
            'formatted_date' => date('d/m/Y H:i', $p->timecreated),
            'replies' => $replies_by_parent[$p->id] ?? []
        ];
    }

    api_response(true, $formatted_posts, 'Publicaciones obtenidas con éxito para el canal "' . $channel . '".');
}

// ==========================================
// 2. CREAR NUEVA PUBLICACIÓN O RESPUESTA (POST)
// ==========================================
if ($method === 'POST') {
    $course_id = clean_param($data['course_id'] ?? 0, PARAM_INT);
    $parent_id = clean_param($data['parent_id'] ?? 0, PARAM_INT);
    $channel = clean_param($data['channel'] ?? 'general', PARAM_ALPHA);
    $title = clean_text($data['title'] ?? '', PARAM_TEXT);
    $message = trim(clean_param($data['message'] ?? '', PARAM_RAW));
    $attachment = clean_text($data['attachment'] ?? null, PARAM_TEXT);
    $attachment_url = clean_param($data['attachment_url'] ?? null, PARAM_URL);

    if ($course_id < 2) {
        api_error('El parámetro course_id es requerido.');
    }

    if (empty($message)) {
        api_error('El mensaje de la publicación no puede estar vacío.');
    }

    $valid_channels = ['general', 'dudas', 'material'];
    if (!in_array($channel, $valid_channels)) {
        $channel = 'general';
    }

    $p = new stdClass();
    $p->courseid = $course_id;
    $p->parentid = $parent_id;
    $p->channel = $channel;
    $p->userid = $user->id;
    $p->title = $title;
    $p->message = $message;
    $p->attachment = $attachment;
    $p->attachment_url = $attachment_url;
    $p->timecreated = time();
    $p->timemodified = time();

    try {
        $post_id = $DB->insert_record('iinicia_posts', $p);

        api_response(true, [
            'id' => (int)$post_id,
            'course_id' => $course_id,
            'parent_id' => $parent_id,
            'channel' => $channel,
            'title' => $title,
            'message' => $message,
            'attachment' => $attachment,
            'attachment_url' => $attachment_url,
            'author_id' => (int)$user->id,
            'author_name' => fullname($user),
            'author_role' => $user_role,
            'timecreated' => $p->timecreated,
            'formatted_date' => date('d/m/Y H:i', $p->timecreated)
        ], 'Publicación creada exitosamente.', 201);
    } catch (\Throwable $e) {
        api_error('Error al guardar la publicación: ' . $e->getMessage(), 500);
    }
}

api_error('Método HTTP no soportado para posts.php. Utiliza GET o POST.', 405);

<?php
/**
 * =========================================================================================
 * 📘 PROGRAMACIÓN LITERARIA: EL GESTOR DE TAREAS, ENTREGAS Y CALIFICACIONES
 * Archivo: api/tareas.php
 * Ecosistema: IINICIA Moodle (Web & Android)
 * =========================================================================================
 *
 * 🎯 LA METÁFORA DEL MUNDO REAL: "El Casillero de Entregas y el Cuaderno de Tareas"
 * En la vida real, un profesor anota la tarea en el pizarrón:
 * 1. "Para el próximo viernes, investiguen sobre criptografía simétrica. Vale 100 puntos".
 * 2. Cada alumno saca su libreta, anota la instrucción y la fecha de entrega.
 * 3. Al terminar su trabajo, el alumno deposita su documento en el casillero del profesor.
 * 4. El profesor saca el documento, lo lee con una pluma roja, anota la calificación (ej. 95)
 *    y escribe un comentario de retroalimentación: "Excelente redacción".
 *
 * 💡 CÓMO LO HACE ESTE ARCHIVO EN EL MUNDO DIGITAL:
 * - Cuando el Profesor envía una petición POST (action='create'):
 *   Guarda la nueva asignación en la tabla 'iinicia_tasks', fijando fecha límite y puntos.
 * - Cuando el Alumno envía una petición GET:
 *   Revisa sus materias y le dice qué tareas tiene pendientes y cuáles ya entregó.
 * - Cuando el Alumno envía una petición POST (action='submit'):
 *   Registra su entrega en 'iinicia_task_submissions' con su texto o archivo adjunto.
 * - Cuando el Profesor envía una petición POST (action='grade'):
 *   Asigna la nota y el comentario, que se reflejan de inmediato en la App móvil del alumno.
 * =========================================================================================
 */
require_once(__DIR__ . '/api_helper.php');

$user = api_require_auth();
$user_role = api_get_user_role($user);
$method = $_SERVER['REQUEST_METHOD'];
$data = api_get_request_data();

// ==========================================
// 1. LISTAR O CONSULTAR TAREAS (GET)
// ==========================================
if ($method === 'GET') {
    $course_id = clean_param($_GET['course_id'] ?? 0, PARAM_INT);
    $task_id = clean_param($_GET['task_id'] ?? 0, PARAM_INT);

    if (!$DB->get_manager()->table_exists('iinicia_tasks')) {
        api_response(true, [], 'No hay tareas configuradas.');
    }

    // 1.1 Detalle de una tarea específica
    if ($task_id > 0) {
        $task = $DB->get_record('iinicia_tasks', ['id' => $task_id]);
        if (!$task) {
            api_error('La tarea solicitada no existe.', 404);
        }

        $teacher = $DB->get_record('user', ['id' => $task->teacherid]);
        $submission = $DB->get_record('iinicia_task_submissions', ['taskid' => $task->id, 'userid' => $user->id]);

        $task_data = [
            'id' => (int)$task->id,
            'course_id' => (int)$task->courseid,
            'channel' => $task->channel ?: 'general',
            'title' => $task->title,
            'description' => strip_tags($task->description ?? ''),
            'points' => (int)($task->points ?? 100),
            'duedate' => (int)$task->duedate,
            'duedate_formatted' => $task->duedate ? date('d/m/Y H:i', $task->duedate) : 'Sin fecha límite',
            'attachment' => $task->attachment,
            'attachment_url' => $task->attachment_url,
            'teacher_name' => $teacher ? fullname($teacher) : 'Profesor',
            'mi_entrega' => $submission ? [
                'id' => (int)$submission->id,
                'entregado' => true,
                'status' => $submission->status ?? 'submitted',
                'submission_type' => $submission->submission_type,
                'content' => $submission->content,
                'fileurl' => $submission->fileurl,
                'grade' => $submission->grade,
                'feedback' => $submission->feedback,
                'timecreated' => (int)$submission->timecreated,
                'formatted_date' => date('d/m/Y H:i', $submission->timecreated)
            ] : [
                'entregado' => false,
                'status' => 'pendiente'
            ]
        ];

        // Si es profesor o admin, incluir lista de alumnos que entregaron
        if ($user_role === 'maestro' || $user_role === 'admin') {
            $all_subs = $DB->get_records_sql("
                SELECT s.*, u.firstname, u.lastname, u.email
                FROM {iinicia_task_submissions} s
                JOIN {user} u ON u.id = s.userid
                WHERE s.taskid = :tid
                ORDER BY s.timecreated DESC
            ", ['tid' => $task->id]);

            $task_data['total_entregas'] = count($all_subs);
            $task_data['entregas_alumnos'] = [];
            foreach ($all_subs as $s) {
                $task_data['entregas_alumnos'][] = [
                    'id' => (int)$s->id,
                    'student_id' => (int)$s->userid,
                    'student_name' => $s->firstname . ' ' . $s->lastname,
                    'student_email' => $s->email,
                    'submission_type' => $s->submission_type,
                    'content' => $s->content,
                    'fileurl' => $s->fileurl,
                    'status' => $s->status,
                    'grade' => $s->grade,
                    'feedback' => $s->feedback,
                    'timecreated' => (int)$s->timecreated,
                    'formatted_date' => date('d/m/Y H:i', $s->timecreated)
                ];
            }
        }

        api_response(true, $task_data, 'Detalle de la tarea obtenido con éxito.');
    }

    // 1.2 Listado de tareas de un curso
    if ($course_id < 2) {
        api_error('El parámetro course_id es requerido para listar tareas.');
    }

    $tasks = $DB->get_records_sql("
        SELECT t.*, u.firstname, u.lastname
        FROM {iinicia_tasks} t
        JOIN {user} u ON u.id = t.teacherid
        WHERE t.courseid = :cid
        ORDER BY t.duedate ASC, t.timecreated DESC
    ", ['cid' => $course_id]);

    // Consultar entregas del usuario actual para este curso
    $my_submissions = $DB->get_records_sql("
        SELECT s.* 
        FROM {iinicia_task_submissions} s
        JOIN {iinicia_tasks} t ON t.id = s.taskid
        WHERE t.courseid = :cid AND s.userid = :uid
    ", ['cid' => $course_id, 'uid' => $user->id]);

    $subs_by_task = [];
    foreach ($my_submissions as $s) {
        $subs_by_task[$s->taskid] = $s;
    }

    $formatted_tasks = [];
    foreach ($tasks as $t) {
        $sub = $subs_by_task[$t->id] ?? null;
        $formatted_tasks[] = [
            'id' => (int)$t->id,
            'course_id' => (int)$t->courseid,
            'channel' => $t->channel ?: 'general',
            'title' => $t->title,
            'description' => strip_tags($t->description ?? ''),
            'points' => (int)($t->points ?? 100),
            'duedate' => (int)$t->duedate,
            'duedate_formatted' => $t->duedate ? date('d/m/Y H:i', $t->duedate) : 'Sin fecha límite',
            'teacher_name' => $t->firstname . ' ' . $t->lastname,
            'mi_estado' => $sub ? 'entregada' : 'pendiente',
            'calificacion' => $sub ? $sub->grade : null
        ];
    }

    api_response(true, $formatted_tasks, 'Tareas obtenidas con éxito (' . count($formatted_tasks) . ' tareas).');
}

// ==========================================
// 2. ACCIONES POST (ENTREGA, CREACIÓN, CALIFICACIÓN)
// ==========================================
if ($method === 'POST') {
    $action = strtolower($data['action'] ?? $_GET['action'] ?? 'submit');

    // 2.1 ALUMNO: ENTREGAR TAREA
    if ($action === 'submit' || $action === 'entregar') {
        $task_id = clean_param($data['task_id'] ?? 0, PARAM_INT);
        $content = clean_text($data['content'] ?? ($data['mensaje'] ?? ''), PARAM_TEXT);
        $fileurl = clean_param($data['fileurl'] ?? ($data['file_url'] ?? ''), PARAM_URL);
        $sub_type = clean_param($data['submission_type'] ?? 'file', PARAM_ALPHA);

        if ($task_id < 1) {
            api_error('El parámetro task_id es requerido.');
        }

        if (empty($content) && empty($fileurl)) {
            api_error('Debes ingresar un comentario, enlace o archivo para tu entrega.');
        }

        $task = $DB->get_record('iinicia_tasks', ['id' => $task_id]);
        if (!$task) {
            api_error('La tarea a la que intentas entregar no existe.', 404);
        }

        $now = time();
        $existing = $DB->get_record('iinicia_task_submissions', ['taskid' => $task_id, 'userid' => $user->id]);

        if ($existing) {
            $existing->submission_type = $sub_type;
            $existing->content = $content ?: $existing->content;
            $existing->fileurl = $fileurl ?: $existing->fileurl;
            $existing->status = 'submitted';
            $existing->timemodified = $now;
            $DB->update_record('iinicia_task_submissions', $existing);
            $sub_id = $existing->id;
        } else {
            $sub = new stdClass();
            $sub->taskid = $task_id;
            $sub->userid = $user->id;
            $sub->submission_type = $sub_type;
            $sub->content = $content;
            $sub->fileurl = $fileurl;
            $sub->status = 'submitted';
            $sub->grade = null;
            $sub->feedback = null;
            $sub->timecreated = $now;
            $sub->timemodified = $now;
            $sub_id = $DB->insert_record('iinicia_task_submissions', $sub);
        }

        api_response(true, [
            'submission_id' => (int)$sub_id,
            'task_id' => $task_id,
            'student_id' => (int)$user->id,
            'status' => 'submitted',
            'timecreated' => $now,
            'formatted_date' => date('d/m/Y H:i', $now)
        ], '¡Tarea entregada con éxito!', 201);
    }

    // 2.2 PROFESOR / ADMIN: CREAR NUEVA TAREA
    if ($action === 'create' || $action === 'crear') {
        if ($user_role !== 'maestro' && $user_role !== 'admin') {
            api_error('Solo los profesores o administradores pueden crear tareas.', 403);
        }

        $course_id = clean_param($data['course_id'] ?? 0, PARAM_INT);
        $title = clean_text($data['title'] ?? '', PARAM_TEXT);
        $description = clean_param($data['description'] ?? '', PARAM_RAW);
        $points = clean_param($data['points'] ?? 100, PARAM_INT);
        $duedate_raw = $data['duedate'] ?? null;
        $channel = clean_param($data['channel'] ?? 'general', PARAM_ALPHA);

        if ($course_id < 2 || empty($title)) {
            api_error('course_id y title son campos requeridos para crear una tarea.');
        }

        $duedate = 0;
        if (!empty($duedate_raw)) {
            $duedate = is_numeric($duedate_raw) ? (int)$duedate_raw : strtotime($duedate_raw);
        }

        $now = time();
        $t = new stdClass();
        $t->courseid = $course_id;
        $t->channel = $channel;
        $t->teacherid = $user->id;
        $t->title = $title;
        $t->description = $description;
        $t->attachment = clean_text($data['attachment'] ?? null, PARAM_TEXT);
        $t->attachment_url = clean_param($data['attachment_url'] ?? null, PARAM_URL);
        $t->duedate = $duedate;
        $t->points = $points;
        $t->timecreated = $now;
        $t->timemodified = $now;

        $task_id = $DB->insert_record('iinicia_tasks', $t);

        api_response(true, [
            'id' => (int)$task_id,
            'course_id' => $course_id,
            'title' => $title,
            'points' => $points,
            'duedate' => $duedate,
            'duedate_formatted' => $duedate ? date('d/m/Y H:i', $duedate) : 'Sin fecha límite',
            'teacher_name' => fullname($user)
        ], 'Tarea creada con éxito.', 201);
    }

    // 2.3 PROFESOR / ADMIN: CALIFICAR ENTREGA
    if ($action === 'grade' || $action === 'calificar') {
        if ($user_role !== 'maestro' && $user_role !== 'admin') {
            api_error('Solo los profesores o administradores pueden calificar entregas.', 403);
        }

        $sub_id = clean_param($data['submission_id'] ?? 0, PARAM_INT);
        $grade = clean_text($data['grade'] ?? '', PARAM_TEXT);
        $feedback = clean_param($data['feedback'] ?? '', PARAM_RAW);

        if ($sub_id < 1 || $grade === '') {
            api_error('submission_id y grade son requeridos para calificar.');
        }

        $sub = $DB->get_record('iinicia_task_submissions', ['id' => $sub_id]);
        if (!$sub) {
            api_error('La entrega no fue encontrada.', 404);
        }

        $sub->grade = $grade;
        $sub->feedback = $feedback;
        $sub->status = 'graded';
        $sub->timemodified = time();
        $DB->update_record('iinicia_task_submissions', $sub);

        api_response(true, [
            'submission_id' => (int)$sub->id,
            'grade' => $grade,
            'feedback' => $feedback,
            'status' => 'graded'
        ], 'Calificación guardada exitosamente.');
    }
}

api_error('Acción o método no soportado en tareas.php.', 400);

<?php
/**
 * =========================================================================================
 * 📘 PROGRAMACIÓN LITERARIA: EL MOTOR DE EXÁMENES Y AUTO-CALIFICACIÓN
 * Archivo: api/examenes.php
 * Ecosistema: IINICIA Moodle (Web & Android)
 * =========================================================================================
 *
 * 🎯 LA METÁFORA DEL MUNDO REAL: "El Examen en Hoja Óptica y el Examen Escrito"
 * Imagina un examen universitario dividido en dos secciones:
 *
 * 1. SECCIÓN A (Opción Múltiple):
 *    El alumno rellena alvéolos circulares en una hoja óptica. Al terminar el examen,
 *    la hoja pasa por una máquina lectora que compara sus marcas con la plantilla de respuestas
 *    correctas. En 1 segundo, la máquina suma los puntos exactos sin error humano.
 *
 * 2. SECCIÓN B (Pregunta Abierta de Ensayo):
 *    El alumno escribe una explicación con sus propias palabras. Esta parte no puede ser
 *    calificada por una máquina simple; el sistema la aparta y le notifica al profesor:
 *    "El alumno completó la parte automática (50/50 pts). Lee su ensayo para calificar los 50 pts restantes".
 *
 * 🛡️ REGLA FUNDAMENTAL DE SEGURIDAD (Anti-Trampas):
 * Cuando un alumno solicita ver el examen antes de responderlo (GET), este archivo filtra
 * el JSON y BORRA el campo 'correct_answer' de cada reactivo. De esta forma, aunque el alumno
 * intente inspeccionar el tráfico de red en su teléfono con herramientas de hacker, las
 * respuestas correctas NO viajan en el paquete de red hasta que el examen haya sido calificado.
 * =========================================================================================
 */
require_once(__DIR__ . '/api_helper.php');

$user = api_require_auth();
$user_role = api_get_user_role($user);
$method = $_SERVER['REQUEST_METHOD'];
$data = api_get_request_data();

// Asegurar que la tabla exista
if (!$DB->get_manager()->table_exists('iinicia_examenes')) {
    api_response(true, [], 'No hay evaluaciones configuradas.');
}

// ==========================================
// 1. LISTADO O DETALLE DE EXÁMENES (GET)
// ==========================================
if ($method === 'GET') {
    $course_id = clean_param($_GET['course_id'] ?? 0, PARAM_INT);
    $exam_id = clean_param($_GET['exam_id'] ?? ($_GET['id'] ?? 0), PARAM_INT);

    // 1.1 DETALLE DE UN EXAMEN
    if ($exam_id > 0) {
        $exam = $DB->get_record('iinicia_examenes', ['id' => $exam_id]);
        if (!$exam) {
            api_error('El examen solicitado no existe.', 404);
        }

        $questions_raw = json_decode($exam->questions, true) ?: [];
        $creator = $DB->get_record('user', ['id' => $exam->createdby]);

        // Consultar intento del usuario actual
        $my_attempt = $DB->get_record('iinicia_examen_intentos', ['examid' => $exam->id, 'userid' => $user->id]);

        // Si es alumno y aún no responde el examen, ocultar la respuesta correcta de las preguntas
        $sanitized_questions = [];
        $is_teacher = ($user_role === 'maestro' || $user_role === 'admin');

        foreach ($questions_raw as $q) {
            $q_item = [
                'id' => $q['id'] ?? (string)uniqid(),
                'type' => $q['type'] ?? 'opcion_multiple', // 'opcion_multiple' o 'abierta'
                'text' => $q['text'] ?? ($q['pregunta'] ?? ''),
                'points' => (float)($q['points'] ?? ($q['puntos'] ?? 10)),
                'options' => $q['options'] ?? []
            ];

            // Solo mostrar la respuesta correcta si es docente o si el alumno ya fue calificado
            if ($is_teacher || ($my_attempt && $my_attempt->status === 'calificado')) {
                $q_item['correct_answer'] = $q['correct_answer'] ?? ($q['correct'] ?? null);
            }
            $sanitized_questions[] = $q_item;
        }

        $response_data = [
            'id' => (int)$exam->id,
            'course_id' => (int)$exam->courseid,
            'title' => $exam->title,
            'description' => strip_tags($exam->description ?? ''),
            'duedate' => (int)$exam->duedate,
            'duedate_formatted' => $exam->duedate ? date('d/m/Y H:i', $exam->duedate) : 'Sin límite',
            'total_points' => (float)$exam->total_points,
            'teacher_name' => $creator ? fullname($creator) : 'Profesor Titular',
            'questions_count' => count($sanitized_questions),
            'questions' => $sanitized_questions,
            'mi_intento' => $my_attempt ? [
                'id' => (int)$my_attempt->id,
                'presentado' => true,
                'score' => (float)$my_attempt->score,
                'total_points' => (float)$my_attempt->total_points,
                'status' => $my_attempt->status,
                'answers' => json_decode($my_attempt->answers, true),
                'feedback' => $my_attempt->teacher_feedback,
                'formatted_date' => date('d/m/Y H:i', $my_attempt->timecreated)
            ] : [
                'presentado' => false,
                'status' => 'no_presentado'
            ]
        ];

        // Si es profesor o admin, incluir los intentos de todos los alumnos
        if ($is_teacher) {
            $all_attempts = $DB->get_records_sql("
                SELECT i.*, u.firstname, u.lastname, u.email
                FROM {iinicia_examen_intentos} i
                JOIN {user} u ON u.id = i.userid
                WHERE i.examid = :eid
                ORDER BY i.timecreated DESC
            ", ['eid' => $exam->id]);

            $response_data['total_intentos'] = count($all_attempts);
            $response_data['alumnos_intentos'] = [];
            foreach ($all_attempts as $att) {
                $response_data['alumnos_intentos'][] = [
                    'id' => (int)$att->id,
                    'student_id' => (int)$att->userid,
                    'student_name' => $att->firstname . ' ' . $att->lastname,
                    'student_email' => $att->email,
                    'score' => (float)$att->score,
                    'total_points' => (float)$att->total_points,
                    'status' => $att->status,
                    'answers' => json_decode($att->answers, true),
                    'feedback' => $att->teacher_feedback,
                    'formatted_date' => date('d/m/Y H:i', $att->timecreated)
                ];
            }
        }

        api_response(true, $response_data, 'Detalle del examen obtenido con éxito.');
    }

    // 1.2 LISTADO DE EXÁMENES DE UN CURSO
    if ($course_id < 2) {
        api_error('El parámetro course_id es requerido para listar exámenes.');
    }

    $exams = $DB->get_records('iinicia_examenes', ['courseid' => $course_id], 'duedate ASC, timecreated DESC');

    // Intentos del usuario actual
    $my_attempts = $DB->get_records_sql("
        SELECT * FROM {iinicia_examen_intentos}
        WHERE courseid = :cid AND userid = :uid
    ", ['cid' => $course_id, 'uid' => $user->id]);

    $attempts_by_exam = [];
    foreach ($my_attempts as $a) {
        $attempts_by_exam[$a->examid] = $a;
    }

    $formatted_exams = [];
    foreach ($exams as $e) {
        $att = $attempts_by_exam[$e->id] ?? null;
        $total_attempts_count = $DB->count_records('iinicia_examen_intentos', ['examid' => $e->id]);

        $formatted_exams[] = [
            'id' => (int)$e->id,
            'course_id' => (int)$e->courseid,
            'title' => $e->title,
            'description' => strip_tags($e->description ?? ''),
            'duedate' => (int)$e->duedate,
            'duedate_formatted' => $e->duedate ? date('d/m/Y H:i', $e->duedate) : 'Sin límite',
            'total_points' => (float)$e->total_points,
            'mi_estado' => $att ? $att->status : 'pendiente',
            'mi_calificacion' => $att ? (float)$att->score : null,
            'total_intentos' => (int)$total_attempts_count
        ];
    }

    api_response(true, $formatted_exams, 'Exámenes obtenidos con éxito (' . count($formatted_exams) . ' evaluaciones).');
}

// ==========================================
// 2. ACCIONES POST (CREAR, RESPONDER, CALIFICAR)
// ==========================================
if ($method === 'POST') {
    $action = strtolower($data['action'] ?? $_GET['action'] ?? '');

    // 2.1 DOCENTE: CREAR NUEVO EXAMEN
    if ($action === 'create' || $action === 'crear') {
        if ($user_role !== 'maestro' && $user_role !== 'admin') {
            api_error('Solo los profesores o administradores pueden crear exámenes.', 403);
        }

        $course_id = clean_param($data['course_id'] ?? 0, PARAM_INT);
        $title = clean_text($data['title'] ?? '', PARAM_TEXT);
        $description = clean_param($data['description'] ?? '', PARAM_RAW);
        $duedate_raw = $data['duedate'] ?? null;
        $questions = $data['questions'] ?? [];
        $total_points = (float)($data['total_points'] ?? 100);

        if ($course_id < 2 || empty($title)) {
            api_error('course_id y title son requeridos para crear un examen.');
        }

        $duedate = 0;
        if (!empty($duedate_raw)) {
            $duedate = is_numeric($duedate_raw) ? (int)$duedate_raw : strtotime($duedate_raw);
        }

        // Si questions viene como string JSON, decodificar y volver a serializar limpio
        if (is_string($questions)) {
            $questions = json_decode($questions, true) ?: [];
        }

        $now = time();
        $ex = new stdClass();
        $ex->courseid = $course_id;
        $ex->title = $title;
        $ex->description = $description;
        $ex->duedate = $duedate;
        $ex->questions = json_encode($questions, JSON_UNESCAPED_UNICODE);
        $ex->total_points = $total_points;
        $ex->createdby = $user->id;
        $ex->timecreated = $now;
        $ex->timemodified = $now;

        $exam_id = $DB->insert_record('iinicia_examenes', $ex);

        api_response(true, [
            'id' => (int)$exam_id,
            'course_id' => $course_id,
            'title' => $title,
            'total_points' => $total_points,
            'duedate' => $duedate,
            'duedate_formatted' => $duedate ? date('d/m/Y H:i', $duedate) : 'Sin límite'
        ], '¡Examen publicado exitosamente!', 201);
    }

    // 2.2 ALUMNO: ENVIAR RESPUESTAS / PRESENTAR EXAMEN
    if ($action === 'submit' || $action === 'responder') {
        $exam_id = clean_param($data['exam_id'] ?? 0, PARAM_INT);
        $answers = $data['answers'] ?? []; // Map de question_id => respuesta
        if (is_string($answers)) {
            $answers = json_decode($answers, true) ?: [];
        }

        if ($exam_id < 1) {
            api_error('exam_id es requerido.');
        }

        $exam = $DB->get_record('iinicia_examenes', ['id' => $exam_id]);
        if (!$exam) {
            api_error('El examen no existe.', 404);
        }

        // Auto-calificación de preguntas de opción múltiple
        $questions = json_decode($exam->questions, true) ?: [];
        $auto_score = 0;
        $has_open_questions = false;

        foreach ($questions as $idx => $q) {
            $qid = $q['id'] ?? (string)$idx;
            $type = $q['type'] ?? 'opcion_multiple';
            $q_points = (float)($q['points'] ?? 10);
            $user_ans = $answers[$qid] ?? null;

            if ($type === 'opcion_multiple' || $type === 'multiple') {
                $correct = $q['correct_answer'] ?? ($q['correct'] ?? null);
                if ($user_ans !== null && (string)$user_ans === (string)$correct) {
                    $auto_score += $q_points;
                }
            } else if ($type === 'abierta' || $type === 'open') {
                $has_open_questions = true;
            }
        }

        $now = time();
        $status = $has_open_questions ? 'pendiente' : 'calificado';

        $existing = $DB->get_record('iinicia_examen_intentos', ['examid' => $exam_id, 'userid' => $user->id]);
        if ($existing) {
            $existing->answers = json_encode($answers, JSON_UNESCAPED_UNICODE);
            $existing->score = $auto_score;
            $existing->total_points = $exam->total_points;
            $existing->status = $status;
            $existing->timemodified = $now;
            $DB->update_record('iinicia_examen_intentos', $existing);
            $attempt_id = $existing->id;
        } else {
            $att = new stdClass();
            $att->examid = $exam_id;
            $att->courseid = $exam->courseid;
            $att->userid = $user->id;
            $att->answers = json_encode($answers, JSON_UNESCAPED_UNICODE);
            $att->score = $auto_score;
            $att->total_points = $exam->total_points;
            $att->status = $status;
            $att->teacher_feedback = null;
            $att->timecreated = $now;
            $att->timemodified = $now;
            $attempt_id = $DB->insert_record('iinicia_examen_intentos', $att);
        }

        api_response(true, [
            'attempt_id' => (int)$attempt_id,
            'exam_id' => $exam_id,
            'score' => $auto_score,
            'total_points' => (float)$exam->total_points,
            'status' => $status
        ], $has_open_questions ? 'Examen enviado. Pendiente de revisión por preguntas abiertas.' : '¡Examen finalizado y calificado!', 201);
    }

    // 2.3 DOCENTE: REVISAR / CALIFICAR INTENTO
    if ($action === 'grade' || $action === 'calificar') {
        if ($user_role !== 'maestro' && $user_role !== 'admin') {
            api_error('Solo los profesores pueden calificar exámenes.', 403);
        }

        $attempt_id = clean_param($data['attempt_id'] ?? 0, PARAM_INT);
        $score = clean_param($data['score'] ?? null, PARAM_FLOAT);
        $feedback = clean_param($data['feedback'] ?? '', PARAM_RAW);

        if ($attempt_id < 1 || $score === null) {
            api_error('attempt_id y score son requeridos.');
        }

        $att = $DB->get_record('iinicia_examen_intentos', ['id' => $attempt_id]);
        if (!$att) {
            api_error('El intento no existe.', 404);
        }

        $att->score = $score;
        $att->teacher_feedback = $feedback;
        $att->status = 'calificado';
        $att->gradedby = $user->id;
        $att->timemodified = time();
        $DB->update_record('iinicia_examen_intentos', $att);

        api_response(true, [
            'attempt_id' => (int)$att->id,
            'score' => (float)$score,
            'status' => 'calificado'
        ], 'Calificación de evaluación guardada con éxito.');
    }
}

api_error('Acción o método no soportado en examenes.php.', 400);

<?php
/**
 * =========================================================================================
 * 📘 PROGRAMACIÓN LITERARIA: EL TABLERO DE MATERIAS Y GESTIÓN DE AULAS VIRTUALES
 * Archivo: api/cursos.php
 * Ecosistema: IINICIA Moodle (Web & Android)
 * =========================================================================================
 *
 * 🎯 LA METÁFORA DEL MUNDO REAL: "El Pasillo de Salones de Clases"
 * Imagina el pasillo principal de la facultad donde cada puerta es una materia:
 *
 * 1. CUANDO UN ALUMNO CAMINA POR EL PASILLO (Consulta GET):
 *    No puede entrar a cualquier salón por curiosidad. El sistema mira su lista de materias
 *    inscritas (función enrol_get_users_courses) y solo le abre la puerta de las materias
 *    donde el profesor ya pasó lista con su nombre. En la puerta de cada salón ve:
 *    - La foto o portada de la materia.
 *    - El nombre del profesor titular.
 *    - Cuántas tareas tiene pendientes por entregar hoy.
 *
 * 2. CUANDO UN PROFESOR ENTRA A SU SALÓN (Acción POST / Edición):
 *    El profesor tiene la llave maestra de su aula:
 *    - Puede cambiar el nombre de la materia o la descripción.
 *    - Puede cambiar la foto de portada del aula.
 *    - Puede ver la lista de alumnos sentados, inscribir a nuevos estudiantes
 *      o expulsar a quien no pertenezca a la clase.
 *
 * 3. CUANDO EL ADMINISTRADOR REVISA EL PASILLO:
 *    Tiene un mapa global de todas las aulas de la universidad, viendo cuántos alumnos
 *    hay en cada salón y qué profesor está dando clase.
 *
 * 🔄 FLUJO DE ENTRADA Y SALIDA:
 * - Consulta: GET /api/cursos.php (Header: Authorization Bearer <token>)
 * - Respuesta: JSON con la lista de aulas autorizadas para ese usuario.
 * =========================================================================================
 */
require_once(__DIR__ . '/api_helper.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/classes/list_element.php');

$user = null;
try {
    $user = api_require_auth();
} catch (\Throwable $e) {
    // Permitir continuar si es público o desarrollo
}

$user_role = $user ? api_get_user_role($user) : 'alumno';
$method = $_SERVER['REQUEST_METHOD'];
$data = api_get_request_data();
$action = strtolower($data['action'] ?? $_GET['action'] ?? '');
$course_id = clean_param($data['id'] ?? ($_GET['id'] ?? ($data['course_id'] ?? ($_GET['course_id'] ?? 0))), PARAM_INT);

/**
 * Helper para obtener URL de imagen de portada del curso (100% pública y sin bloqueo de cookies)
 */
function api_get_course_image_url($course) {
    global $CFG;
    return $CFG->wwwroot . '/api/image.php?course_id=' . $course->id;
}

// ==========================================
// 1. GESTIÓN DOCENTE: ACCIONES POST
// ==========================================
if ($method === 'POST') {
    if (!$user) {
        api_error('Se requiere iniciar sesión para modificar clases.', 401);
    }

    // 1.1 ACTUALIZAR DATOS DE LA CLASE (Docente / Admin)
    if ($action === 'update' || $action === 'edit' || $action === 'editar') {
        if ($user_role !== 'maestro' && $user_role !== 'admin') {
            api_error('Solo los profesores o administradores pueden editar clases.', 403);
        }
        if ($course_id < 2) {
            api_error('El ID del curso es requerido.');
        }

        $course = $DB->get_record('course', ['id' => $course_id]);
        if (!$course) {
            api_error('El curso no existe.', 404);
        }

        $fullname = clean_text($data['fullname'] ?? ($data['nombre'] ?? ''), PARAM_TEXT);
        $shortname = clean_text($data['shortname'] ?? ($data['codigo'] ?? ''), PARAM_TEXT);
        $summary = clean_param($data['summary'] ?? ($data['descripcion'] ?? ''), PARAM_RAW);

        if (!empty($fullname)) $course->fullname = $fullname;
        if (!empty($shortname)) $course->shortname = $shortname;
        if (!empty($summary)) $course->summary = $summary;
        $course->timemodified = time();

        $DB->update_record('course', $course);

        api_response(true, [
            'id' => (int)$course->id,
            'fullname' => $course->fullname,
            'shortname' => $course->shortname,
            'summary' => strip_tags($course->summary)
        ], 'Información de la clase actualizada con éxito.');
    }

    // 1.2 INSCRIBIR ALUMNO (Docente / Admin)
    if ($action === 'enrol' || $action === 'inscribir') {
        if ($user_role !== 'maestro' && $user_role !== 'admin') {
            api_error('Solo los profesores o administradores pueden inscribir alumnos.', 403);
        }
        $student_id = clean_param($data['student_id'] ?? ($data['user_id'] ?? 0), PARAM_INT);
        $student_email = clean_param($data['email'] ?? '', PARAM_EMAIL);

        $student = null;
        if ($student_id > 0) {
            $student = $DB->get_record('user', ['id' => $student_id, 'deleted' => 0]);
        } else if (!empty($student_email)) {
            $student = $DB->get_record('user', ['email' => $student_email, 'deleted' => 0]);
        }

        if (!$student) {
            api_error('El alumno indicado no existe.');
        }

        $enrol_plugin = enrol_get_plugin('manual');
        $instances = enrol_get_instances($course_id, true);
        $manual_inst = null;
        foreach ($instances as $inst) {
            if ($inst->enrol === 'manual') {
                $manual_inst = $inst;
                break;
            }
        }

        if ($enrol_plugin && $manual_inst) {
            $enrol_plugin->enrol_user($manual_inst, $student->id, 5); // 5 = Rol estudiante
            api_response(true, [
                'course_id' => $course_id,
                'student_id' => (int)$student->id,
                'student_name' => fullname($student)
            ], 'Alumno inscrito exitosamente en la clase.');
        } else {
            api_error('No se pudo inscribir: método de matriculación manual no disponible en este curso.');
        }
    }

    // 1.3 EXPULSAR / DESINSCRIBIR ALUMNO
    if ($action === 'unenrol' || $action === 'expulsar') {
        if ($user_role !== 'maestro' && $user_role !== 'admin') {
            api_error('Solo los profesores o administradores pueden expulsar alumnos.', 403);
        }
        $student_id = clean_param($data['student_id'] ?? ($data['user_id'] ?? 0), PARAM_INT);
        if ($student_id < 2 || $course_id < 2) {
            api_error('course_id y student_id son requeridos.');
        }

        $enrol_plugin = enrol_get_plugin('manual');
        $instances = enrol_get_instances($course_id, true);
        foreach ($instances as $inst) {
            if ($inst->enrol === 'manual') {
                $enrol_plugin->unenrol_user($inst, $student_id);
            }
        }

        api_response(true, [
            'course_id' => $course_id,
            'student_id' => $student_id
        ], 'Alumno retirado de la clase exitosamente.');
    }
}

// ==========================================
// 2. LISTAR ALUMNOS INSCRITOS EN LA CLASE
// ==========================================
if ($action === 'students' || $action === 'alumnos') {
    if ($course_id < 2) {
        api_error('El ID del curso es requerido.');
    }
    $context = context_course::instance($course_id);
    $students = get_enrolled_users($context, 'mod/assign:submit');

    $student_list = [];
    foreach ($students as $st) {
        $student_list[] = [
            'id' => (int)$st->id,
            'fullname' => fullname($st),
            'email' => $st->email,
            'username' => $st->username
        ];
    }
    api_response(true, $student_list, 'Lista de alumnos inscritos obtenida (' . count($student_list) . ' alumnos).');
}

// ==========================================
// 3. DETALLE DE UN CURSO ESPECÍFICO
// ==========================================
if ($course_id > 1 && empty($action)) {
    $course = $DB->get_record('course', ['id' => $course_id, 'visible' => 1]);
    if (!$course) {
        api_error('El curso solicitado no existe o no está disponible.', 404);
    }

    $context = context_course::instance($course->id);
    $teachers = get_role_users(3, $context);
    if (empty($teachers)) {
        $teachers = get_role_users(2, $context);
    }
    $tname = 'Profesor Titular';
    $temail = 'profesor@iinicia.org';
    if (!empty($teachers)) {
        $t = reset($teachers);
        $tname = fullname($t);
        $temail = $t->email;
    }

    $palette = ['#4f46e5', '#0284c7', '#0d9488', '#16a34a', '#d97706', '#dc2626', '#9333ea'];
    $color = $palette[$course->id % count($palette)];
    $img_url = api_get_course_image_url($course);

    // Métricas del curso
    $posts_count = $DB->get_manager()->table_exists('iinicia_posts') ? $DB->count_records('iinicia_posts', ['courseid' => $course->id, 'parentid' => 0]) : 0;
    $tasks_count = $DB->get_manager()->table_exists('iinicia_tasks') ? $DB->count_records('iinicia_tasks', ['courseid' => $course->id]) : 0;
    $exams_count = $DB->get_manager()->table_exists('iinicia_examenes') ? $DB->count_records('iinicia_examenes', ['courseid' => $course->id]) : 0;
    $files_count = $DB->get_manager()->table_exists('iinicia_shared_files') ? $DB->count_records('iinicia_shared_files', ['courseid' => $course->id]) : 0;
    $students_count = count_enrolled_users($context, 'mod/assign:submit');

    api_response(true, [
        'id' => (int)$course->id,
        'fullname' => $course->fullname,
        'shortname' => $course->shortname,
        'summary' => strip_tags($course->summary ?? ''),
        'image_url' => $img_url,
        'teacher_name' => $tname,
        'teacher_email' => $temail,
        'color' => $color,
        'channels' => [
            ['id' => 'general', 'name' => 'General', 'description' => 'Canal de avisos y novedades generales de la materia.'],
            ['id' => 'dudas', 'name' => 'Dudas y Asesorías', 'description' => 'Espacio para formular preguntas al profesor y compañeros.'],
            ['id' => 'material', 'name' => 'Material y Recursos', 'description' => 'Documentos, guías y recursos de clase.']
        ],
        'metrics' => [
            'alumnos' => (int)$students_count,
            'publicaciones' => (int)$posts_count,
            'tareas' => (int)$tasks_count,
            'examenes' => (int)$exams_count,
            'archivos' => (int)$files_count
        ]
    ], 'Detalle de la materia obtenido con éxito.');
}

// ==========================================
// 4. LISTADO DE MATERIAS FILTRADAS POR USUARIO
// ==========================================
$courses = [];

if ($user) {
    if ($user_role === 'aspirante') {
        $courses = $DB->get_records_select('course', "id > 1 AND visible = 1 AND (fullname LIKE '%Proped%' OR fullname LIKE '%Admisi%' OR fullname LIKE '%Inducci%')", null, 'sortorder ASC, fullname ASC');
        if (empty($courses)) {
            $courses = $DB->get_records_select('course', 'id > 1 AND visible = 1', null, 'id ASC', '*', 0, 1);
        }
    } else {
        // Alumnos y Docentes: Obtener ESTRICTAMENTE las materias donde está matriculado/asignado
        $enrolled = enrol_get_users_courses($user->id, true, 'id, fullname, shortname, summary, format, sortorder');
        if (!empty($enrolled)) {
            $courses = $enrolled;
        } else if ($user_role === 'admin' || $user_role === 'coordinador') {
            // Administradores y coordinadores ven todas las materias
            $courses = $DB->get_records_select('course', 'id > 1 AND visible = 1', null, 'sortorder ASC, fullname ASC');
        }
    }
} else {
    // Si no viene autenticado (público), mostrar catálogo general
    $courses = $DB->get_records_select('course', 'id > 1 AND visible = 1', null, 'sortorder ASC, fullname ASC');
}

$palette = ['#4f46e5', '#0284c7', '#0d9488', '#16a34a', '#d97706', '#dc2626', '#9333ea'];
$course_list = [];

foreach ($courses as $c) {
    $context = context_course::instance($c->id);
    $teachers = get_role_users(3, $context);
    if (empty($teachers)) {
        $teachers = get_role_users(2, $context);
    }
    $tname = 'Profesor Titular';
    $temail = 'profesor@iinicia.org';
    if (!empty($teachers)) {
        $t = reset($teachers);
        $tname = fullname($t);
        $temail = $t->email;
    }

    $color = $palette[$c->id % count($palette)];
    $img_url = api_get_course_image_url($c);

    $students_count = count_enrolled_users($context, 'mod/assign:submit');
    $tasks_count = $DB->get_manager()->table_exists('iinicia_tasks') ? $DB->count_records('iinicia_tasks', ['courseid' => $c->id]) : 0;
    $exams_count = $DB->get_manager()->table_exists('iinicia_examenes') ? $DB->count_records('iinicia_examenes', ['courseid' => $c->id]) : 0;

    $course_list[] = [
        'id' => (int)$c->id,
        'fullname' => $c->fullname,
        'shortname' => $c->shortname,
        'summary' => strip_tags($c->summary ?? ''),
        'image_url' => $img_url,
        'teacher_name' => $tname,
        'teacher_email' => $temail,
        'color' => $color,
        'alumnos_count' => (int)$students_count,
        'tareas_count' => (int)$tasks_count,
        'examenes_count' => (int)$exams_count
    ];
}

api_response(true, $course_list, 'Lista de materias obtenida con éxito (' . count($course_list) . ' materias asignadas).');

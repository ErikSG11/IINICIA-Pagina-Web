<?php
/**
 * =========================================================================================
 * 📘 PROGRAMACIÓN LITERARIA: TORRE DE CONTROL Y MESA DE VALIDACIÓN DE ASPIRANTES
 * Archivo: api/admin.php
 * Ecosistema: IINICIA Moodle (Web & Android)
 * =========================================================================================
 *
 * 🎯 LA METÁFORA DEL MUNDO REAL: "El Despacho del Rector y la Mesa de Control Escolar"
 * En este archivo reside la máxima autoridad de la institución:
 *
 * 1. EL RADAR EN VIVO (Telemetría y KPIs):
 *    Cuando el Director o Rector enciende su pantalla, este archivo cuenta en tiempo real:
 *    - ¿Cuántos salones de clase están abiertos hoy? (Materias Activas).
 *    - ¿Cuántos alumnos asisten a la escuela? (Alumnos Registrados).
 *    - ¿De cuántos profesores disponemos? (Plantilla Docente).
 *    - ¿Cuántas personas están haciendo fila afuera esperando admisión? (Solicitudes Pendientes).
 *
 * 2. LA MESA DE VALIDACIÓN DE IDENTIDAD (Aspirantes):
 *    Cuando una persona solicita entrar a la universidad, este archivo le muestra al Administrador
 *    el nombre, correo y la fotografía o PDF de su documento de identidad (INE).
 *    - Si el documento es legítimo, el Administrador pulsa "Aprobar": el sistema crea la cuenta
 *      oficial en Moodle con su contraseña encriptada y le otorga acceso al ciclo escolar.
 *    - Si el documento es falso o ilegible, pulsa "Rechazar" y la puerta permanece cerrada.
 *
 * 🛡️ REGLA DE ACCESO MÁXIMO:
 * Este endpoint está protegido de forma infranqueable: si un alumno o un maestro intenta
 * consultar este archivo enviando su Token, el sistema detecta que no tiene rango de
 * Administrador General y lo expulsa inmediatamente con un código HTTP 403 Forbidden.
 * =========================================================================================
 */
require_once(__DIR__ . '/api_helper.php');
require_once($CFG->dirroot . '/user/lib.php');

$user = api_require_auth();
$user_role = api_get_user_role($user);

if ($user_role !== 'admin') {
    api_error('Acceso restringido: Solo el Administrador General puede acceder a este endpoint.', 403);
}

$method = $_SERVER['REQUEST_METHOD'];
$data = api_get_request_data();

// ==========================================
// 1. LISTAR SOLICITUDES O USUARIOS (GET)
// ==========================================
if ($method === 'GET') {
    $type = clean_param($_GET['type'] ?? ($_GET['action'] ?? 'solicitudes'), PARAM_ALPHA);

    // 1.1 Resumen y Métricas del Dashboard (KPIs y Comunidad)
    if ($type === 'stats' || $type === 'dashboard' || $type === 'metricas') {
        $total_courses = (int)$DB->count_records_select('course', 'id > 1 AND visible = 1');
        $pending_count = (int)$DB->count_records('iinicia_solicitudes', ['status' => 'pendiente']);
        $all_users = $DB->get_records_select('user', 'deleted = 0 AND suspended = 0 AND id > 1', null, '', 'id, email, username');

        $num_teachers = 0;
        $num_coords = 0;
        $num_students = 0;

        foreach ($all_users as $u) {
            $sol = $DB->get_record('iinicia_solicitudes', ['email' => $u->email, 'status' => 'aprobado']);
            $urole = $sol ? $sol->requested_role : 'alumno';
            if (strpos(strtolower($u->username), 'coordinador') !== false || strpos(strtolower($u->email), 'coordinador') !== false) {
                $urole = 'coordinador';
            } else if (strpos(strtolower($u->username), 'profesor') !== false && $urole !== 'coordinador') {
                $urole = 'maestro';
            }

            if ($urole === 'maestro') $num_teachers++;
            else if ($urole === 'coordinador') $num_coords++;
            else $num_students++;
        }

        api_response(true, [
            'kpis' => [
                'materias_activas' => $total_courses,
                'alumnos_registrados' => $num_students,
                'plantilla_docente' => $num_teachers,
                'coordinadores' => $num_coords,
                'solicitudes_pendientes' => $pending_count
            ],
            'comunidad' => [
                'total_usuarios' => count($all_users),
                'alumnos' => $num_students,
                'maestros' => $num_teachers,
                'coordinadores' => $num_coords
            ]
        ], 'Métricas administrativas obtenidas con éxito.');
    }

    // Listar usuarios registrados y sus roles
    if ($type === 'users' || $type === 'usuarios') {
        $filter_role = clean_param($_GET['role'] ?? '', PARAM_ALPHA);
        $all_users = $DB->get_records_select('user', 'deleted = 0 AND suspended = 0 AND id > 1', null, 'firstname ASC, lastname ASC', 'id, firstname, lastname, email, username');
        
        $syscontext = context_system::instance();
        $user_list = [];

        foreach ($all_users as $u) {
            $urole = 'alumno';
            if (is_siteadmin($u->id)) {
                $urole = 'admin';
            } else {
                $sysroles = get_user_roles($syscontext, $u->id);
                foreach ($sysroles as $sr) {
                    if ($sr->roleid == 1) { $urole = 'admin'; break; }
                    if ($sr->roleid == 2) { $urole = 'coordinador'; break; }
                    if ($sr->roleid == 3 || $sr->roleid == 4) { $urole = 'maestro'; break; }
                    if ($sr->roleid == 5) { $urole = 'alumno'; break; }
                }
            }

            $sol = $DB->get_record('iinicia_solicitudes', ['email' => $u->email, 'status' => 'aprobado']);
            if ($sol && in_array($sol->requested_role, ['admin', 'coordinador', 'maestro', 'alumno', 'aspirante'])) {
                $urole = $sol->requested_role;
            }

            if (strpos(strtolower($u->username), 'coordinador') !== false || strpos(strtolower($u->email), 'coordinador') !== false) {
                $urole = 'coordinador';
            } else if ((strpos(strtolower($u->username), 'profesor') !== false || strpos(strtolower($u->firstname), 'dr.') !== false || strpos(strtolower($u->firstname), 'prof.') !== false || strpos(strtolower($u->firstname), 'ing.') !== false) && $urole !== 'coordinador') {
                if ($urole === 'alumno') $urole = 'maestro';
            }

            if (!empty($filter_role) && $urole !== $filter_role) {
                continue;
            }

            $user_list[] = [
                'id' => (int)$u->id,
                'firstname' => $u->firstname,
                'lastname' => $u->lastname,
                'fullname' => fullname($u),
                'email' => $u->email,
                'username' => $u->username,
                'role' => $urole
            ];
        }

        api_response(true, $user_list, 'Directorio de usuarios obtenido (' . count($user_list) . ' encontrados).');
    }

    // Por defecto: listar solicitudes
    $status = clean_param($_GET['status'] ?? 'pendiente', PARAM_ALPHA);
    $solicitudes = $DB->get_records('iinicia_solicitudes', ['status' => $status], 'timecreated DESC');

    $list = [];
    foreach ($solicitudes as $s) {
        $list[] = [
            'id' => (int)$s->id,
            'fullname' => $s->fullname,
            'email' => $s->email,
            'requested_role' => $s->requested_role,
            'document_name' => $s->document_name ?? null,
            'document_url' => $s->document_url ?? null,
            'status' => $s->status,
            'timecreated' => (int)$s->timecreated,
            'formatted_date' => date('d/m/Y H:i', $s->timecreated)
        ];
    }

    api_response(true, $list, 'Solicitudes de registro obtenidas (' . count($list) . ' en espera).');
}

// ==========================================
// 2. APROBAR, RECHAZAR O EDITAR USUARIOS (POST)
// ==========================================
if ($method === 'POST') {
    $action = strtolower($data['action'] ?? 'approve');

    // 2.1 Editar información y rol de usuario existente
    if ($action === 'update_user' || $action === 'edit_user') {
        $uid = clean_param($data['user_id'] ?? ($data['id'] ?? 0), PARAM_INT);
        $fn = clean_param($data['firstname'] ?? '', PARAM_NOTAGS);
        $ln = clean_param($data['lastname'] ?? '', PARAM_NOTAGS);
        $em = clean_param($data['email'] ?? '', PARAM_EMAIL);
        $nrole = clean_param($data['role'] ?? '', PARAM_ALPHA);

        if ($uid < 2) {
            api_error('El ID de usuario válido es requerido.');
        }

        $target_user = $DB->get_record('user', ['id' => $uid, 'deleted' => 0]);
        if (!$target_user) {
            api_error('Usuario no encontrado en el sistema.', 404);
        }

        if (!empty($fn)) $target_user->firstname = $fn;
        if (!empty($ln)) $target_user->lastname = $ln;
        if (!empty($em)) $target_user->email = $em;
        $DB->update_record('user', $target_user);

        // Actualizar roles en Moodle si se especificó
        if (!empty($nrole)) {
            $syscontext = context_system::instance();
            role_unassign(1, $target_user->id, $syscontext->id);
            role_unassign(2, $target_user->id, $syscontext->id);
            role_unassign(3, $target_user->id, $syscontext->id);
            role_unassign(5, $target_user->id, $syscontext->id);

            if ($nrole === 'admin') {
                role_assign(1, $target_user->id, $syscontext->id);
            } else if ($nrole === 'coordinador') {
                role_assign(2, $target_user->id, $syscontext->id);
            } else if ($nrole === 'maestro') {
                role_assign(3, $target_user->id, $syscontext->id);
            } else if ($nrole === 'alumno' || $nrole === 'aspirante') {
                role_assign(5, $target_user->id, $syscontext->id);
            }

            // Sincronizar en solicitudes
            $sol_rec = $DB->get_record('iinicia_solicitudes', ['email' => $target_user->email]);
            if ($sol_rec) {
                $DB->set_field('iinicia_solicitudes', 'fullname', fullname($target_user), ['id' => $sol_rec->id]);
                $DB->set_field('iinicia_solicitudes', 'requested_role', $nrole, ['id' => $sol_rec->id]);
                $DB->set_field('iinicia_solicitudes', 'timemodified', time(), ['id' => $sol_rec->id]);
            }
        }

        api_response(true, [
            'user_id' => (int)$target_user->id,
            'firstname' => $target_user->firstname,
            'lastname' => $target_user->lastname,
            'fullname' => fullname($target_user),
            'email' => $target_user->email,
            'role' => $nrole ?: 'sin_cambio'
        ], 'Usuario actualizado exitosamente.');
    }

    $sol_id = clean_param($data['solicitud_id'] ?? ($data['id'] ?? 0), PARAM_INT);

    if ($sol_id < 1) {
        api_error('El parámetro solicitud_id es requerido para esta acción.');
    }

    $sol = $DB->get_record('iinicia_solicitudes', ['id' => $sol_id]);
    if (!$sol) {
        api_error('La solicitud no fue encontrada.', 404);
    }

    if ($action === 'approve' || $action === 'aprobar') {
        if ($sol->status !== 'pendiente') {
            api_error('Esta solicitud ya ha sido procesada previamente (estado actual: ' . $sol->status . ').');
        }

        // Crear usuario en Moodle
        $existing_user = $DB->get_record('user', ['email' => $sol->email, 'deleted' => 0]);
        if (!$existing_user) {
            $base_username = strtolower(explode('@', $sol->email)[0]);
            $base_username = clean_param($base_username, PARAM_ALPHANUM);
            if (empty($base_username)) $base_username = 'usuario';
            $username = $base_username;
            $counter = 1;
            while ($DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
                $username = $base_username . $counter;
                $counter++;
            }

            $parts = preg_split('/\s+/', trim($sol->fullname));
            $firstname = $parts[0] ?? 'Usuario';
            $lastname = isset($parts[1]) ? implode(' ', array_slice($parts, 1)) : '.';

            $new_u = new stdClass();
            $new_u->auth = 'manual';
            $new_u->confirmed = 1;
            $new_u->mnethostid = $CFG->mnet_localhost_id;
            $new_u->username = $username;
            $new_u->firstname = $firstname;
            $new_u->lastname = $lastname;
            $new_u->email = $sol->email;
            $new_u->password = $sol->password;
            $new_u->lang = 'es';
            $new_u->timecreated = time();
            $new_u->timemodified = time();

            $new_user_id = user_create_user($new_u, false, false);
        } else {
            $new_user_id = $existing_user->id;
        }

        // Asignar rol
        $syscontext = context_system::instance();
        if ($sol->requested_role === 'admin') {
            role_assign(1, $new_user_id, $syscontext->id);
        } else if ($sol->requested_role === 'coordinador') {
            role_assign(2, $new_user_id, $syscontext->id);
        } else if ($sol->requested_role === 'maestro') {
            role_assign(3, $new_user_id, $syscontext->id);
        }

        $DB->set_field('iinicia_solicitudes', 'status', 'aprobado', ['id' => $sol->id]);
        $DB->set_field('iinicia_solicitudes', 'timemodified', time(), ['id' => $sol->id]);

        api_response(true, [
            'solicitud_id' => (int)$sol->id,
            'user_id' => (int)$new_user_id,
            'email' => $sol->email,
            'role' => $sol->requested_role,
            'status' => 'aprobado'
        ], '¡Solicitud aprobada con éxito! La cuenta ha sido activada.');
    }

    if ($action === 'reject' || $action === 'rechazar') {
        $DB->set_field('iinicia_solicitudes', 'status', 'rechazado', ['id' => $sol->id]);
        $DB->set_field('iinicia_solicitudes', 'timemodified', time(), ['id' => $sol->id]);

        api_response(true, [
            'solicitud_id' => (int)$sol->id,
            'email' => $sol->email,
            'status' => 'rechazado'
        ], 'La solicitud de registro ha sido rechazada.');
    }
}

api_error('Acción no soportada en admin.php.');

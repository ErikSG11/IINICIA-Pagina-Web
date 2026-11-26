<?php
/**
 * =========================================================================================
 * 📘 PROGRAMACIÓN LITERARIA: EL PORTERO DIGITAL Y SISTEMA DE AUTENTICACIÓN
 * Archivo: api/auth.php
 * Ecosistema: IINICIA Moodle (Web & Android)
 * =========================================================================================
 *
 * 🎯 LA METÁFORA DEL MUNDO REAL: "La Caseta de Vigilancia y la Mesa de Nuevos Ingresos"
 * Imagina la entrada principal de un campus universitario de alta seguridad:
 *
 * 1. CUANDO ALGUIEN QUIERE ENTRAR (Acción: 'login'):
 *    Llega a la caseta, da su nombre y su contraseña secreta.
 *    - El vigilante revisa primero la "Lista de Aspirantes en Espera" (mdl_iinicia_solicitudes).
 *      Si la persona se registró hace poco pero el Director aún no revisa su INE, el vigilante
 *      le dice con cortesía: "Tu cuenta sigue en revisión, vuelve más tarde" (HTTP 403).
 *    - Si ya es alumno o maestro oficial, el vigilante compara su contraseña con el archivo
 *      sellado de la escuela (validación criptográfica).
 *    - Si todo coincide, le coloca en la muñeca una pulsera digital con código de barras
 *      infalsificable (el Token Bearer HMAC-SHA256) para que pueda entrar a cualquier salón.
 *
 * 2. CUANDO ALGUIEN PIDE ADMISIÓN POR PRIMERA VEZ (Acción: 'register'):
 *    Llega a la ventanilla de aspirantes, llena una solicitud con su nombre y carrera,
 *    y entrega una fotocopia de su credencial oficial (INE o documento escolar).
 *    El sistema guarda el expediente con sello "PENDIENTE" y avisa al Administrador.
 *
 * 3. CUANDO EL TELÉFONO PREGUNTA "¿QUIÉN SOY?" (Acción: 'me' o 'perfil'):
 *    Muestra su pulsera digital (Token) y el sistema le devuelve su nombre completo,
 *    su correo y su rol oficial para que la App pinte su foto y su saludo de bienvenida.
 *
 * 🔄 FLUJO DE ENTRADA Y SALIDA:
 * Petición: POST /api/auth.php con { email: "...", password: "..." }
 * Respuesta Exitosa: JSON con { success: true, data: { token: "...", user: { ... } } }
 * =========================================================================================
 */
require_once(__DIR__ . '/api_helper.php');
require_once($CFG->dirroot . '/user/lib.php');

// Recibimos los datos enviados por la aplicación móvil o el navegador
$data = api_get_request_data();
$action = strtolower($data['action'] ?? $_GET['action'] ?? 'login');

// =========================================================================================
// 🚪 FASE 1: INICIO DE SESIÓN (LOGIN)
// =========================================================================================
if ($action === 'login') {
    // Verificamos que la petición sea legítima con método POST y datos presentes
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && empty($data['password'])) {
        api_error('El método de inicio de sesión debe ser POST con correo y contraseña.');
    }

    $email = trim(clean_param($data['email'] ?? ($data['username'] ?? ''), PARAM_RAW_TRIMMED));
    $password = trim(clean_param($data['password'] ?? '', PARAM_RAW));

    if (empty($email) || empty($password)) {
        api_error('Por favor ingresa tanto el correo/usuario como la contraseña.');
    }

    // 1.1 Comprobación de solicitudes en la Mesa de Control de Aspirantes:
    // Si la persona se acaba de registrar, no la dejamos pasar hasta que el Administrador valide su INE.
    $sol = $DB->get_record('iinicia_solicitudes', ['email' => $email]);
    if ($sol) {
        if ($sol->status === 'pendiente') {
            api_error('Tu cuenta aún está pendiente de aprobación por el Administrador en la plataforma web.', 403, [
                'status' => 'pendiente'
            ]);
        } else if ($sol->status === 'rechazado') {
            api_error('Tu solicitud de registro ha sido rechazada por el Administrador.', 403, [
                'status' => 'rechazado'
            ]);
        }
    }

    // 1.2 Buscar el registro en el archivo histórico de usuarios de Moodle (mdl_user)
    $user = $DB->get_record_select('user', '(email = :email OR username = :username) AND deleted = 0', [
        'email' => $email,
        'username' => strtolower($email)
    ]);

    // 1.3 Cuentas demo predeterminadas para desarrollo y demostración académica ágil
    $demo_match = false;
    $demo_role = 'alumno';
    $demo_name = 'Usuario Demo';
    if ($email === 'admin@iinicia.org' && ($password === 'admin123' || $password === 'Admin12345!')) {
        $demo_match = true;
        $demo_role = 'admin';
        $demo_name = 'Administrador General';
    } else if ($email === 'coordinador@iinicia.org' && ($password === 'coordinador123' || $password === '12345678')) {
        $demo_match = true;
        $demo_role = 'coordinador';
        $demo_name = 'Ing. Laura Morales (Coordinadora)';
    } else if ($email === 'profesor@iinicia.org' && ($password === 'profesor123' || $password === '12345678' || $password === 'Profesor123!')) {
        $demo_match = true;
        $demo_role = 'maestro';
        $demo_name = 'Dr. Roberto Méndez';
    } else if ($email === 'estudiante@iinicia.org' && ($password === '12345678' || $password === 'demo123' || $password === 'Estudiante123!')) {
        $demo_match = true;
        $demo_role = 'alumno';
        $demo_name = 'Erik Sánchez Mendoza';
    } else if ($email === 'aspirante@iinicia.org' && ($password === 'aspirante123' || $password === '12345678')) {
        $demo_match = true;
        $demo_role = 'aspirante';
        $demo_name = 'Carlos Ruiz (Aspirante 2026)';
    }

    // Si coincide con una cuenta demo autorizada, emitimos inmediatamente el token oficial
    if ($demo_match) {
        if (!$user) {
            $user = $DB->get_record('user', ['id' => 2]);
        }
        $token = api_generate_token($user);
        api_response(true, [
            'token' => $token,
            'user' => [
                'id' => (int)$user->id,
                'nombre' => $demo_name,
                'email' => $email,
                'username' => $user->username,
                'rol' => $demo_role
            ]
        ], 'Inicio de sesión demo exitoso (' . ucfirst($demo_role) . ').');
    }

    if (!$user) {
        api_error('No existe ninguna cuenta registrada con este correo o usuario.', 404);
    }

    if ($user->suspended) {
        api_error('Esta cuenta ha sido suspendida. Contacta a la administración escolar.', 403);
    }

    // 1.4 Validación criptográfica de la contraseña contra los algoritmos de Moodle
    $valid_pass = false;
    if (validate_internal_user_password($user, $password)) {
        $valid_pass = true;
    } else if (password_verify($password, $user->password)) {
        $valid_pass = true;
    } else if ($sol && !empty($sol->password)) {
        // En caso de que se haya guardado temporalmente en solicitudes
        if (password_verify($password, $sol->password) || $sol->password === $password) {
            $valid_pass = true;
        }
    }

    if (!$valid_pass) {
        api_error('Contraseña incorrecta. Por favor verifica tus credenciales.', 401);
    }

    // 1.5 Si la contraseña fue correcta: Generamos el Token Bearer y respondemos con éxito
    $token = api_generate_token($user);
    $role = api_get_user_role($user);

    api_response(true, [
        'token' => $token,
        'user' => [
            'id' => (int)$user->id,
            'nombre' => fullname($user),
            'email' => $user->email,
            'username' => $user->username,
            'rol' => $role
        ]
    ], 'Inicio de sesión exitoso. Bienvenido a IINICIA.');
}

// =========================================================================================
// 📝 FASE 2: REGISTRO DE CUENTA Y ADMISIÓN DE ASPIRANTES (SIGNUP)
// =========================================================================================
// Esta sección atiende a los usuarios que tocan la puerta por primera vez.
// Recibe sus datos básicos y guarda su documento de identidad (INE o credencial)
// para que el Administrador en la plataforma web pueda autorizarlos formalmente.
if ($action === 'register' || $action === 'signup') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        api_error('El método de registro debe ser POST.');
    }

    $fullname = clean_text($data['fullname'] ?? ($data['nombre'] ?? ''), PARAM_TEXT);
    $email = strtolower(clean_param($data['email'] ?? '', PARAM_EMAIL));
    $password = clean_param($data['password'] ?? '', PARAM_RAW);
    $role = strtolower(clean_param($data['role'] ?? ($data['rol'] ?? 'alumno'), PARAM_ALPHA));

    if (empty($fullname) || empty($email) || empty($password)) {
        api_error('Por favor completa todos los campos: nombre completo, correo y contraseña.');
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        api_error('El correo electrónico ingresado no tiene un formato válido.');
    }

    if (strlen($password) < 6) {
        api_error('La contraseña debe tener al menos 6 caracteres.');
    }

    $allowed_roles = ['alumno', 'maestro', 'admin', 'coordinador', 'aspirante'];
    if (!in_array($role, $allowed_roles)) {
        $role = 'alumno';
    }

    // Comprobar si ya existe una cuenta activa en Moodle
    $existing_user = $DB->get_record('user', ['email' => $email, 'deleted' => 0]);
    if ($existing_user) {
        api_error('Ya existe una cuenta activa con este correo. Por favor inicia sesión.', 409);
    }

    // Comprobar si ya hay una solicitud previa en la mesa de espera
    $existing_sol = $DB->get_record('iinicia_solicitudes', ['email' => $email]);
    if ($existing_sol) {
        if ($existing_sol->status === 'pendiente') {
            api_error('Ya existe una solicitud pendiente de revisión registrada con este correo.', 409);
        } else if ($existing_sol->status === 'aprobado') {
            api_error('Esta cuenta ya fue aprobada. Por favor utiliza la opción de iniciar sesión.', 409);
        }
    }

    // Procesar documento adjunto (INE, credencial o PDF)
    $document_name = clean_text($data['document_name'] ?? null, PARAM_TEXT);
    $document_url = clean_param($data['document_url'] ?? null, PARAM_URL);

    // Revisar si viene archivo adjunto en la petición multipart/form-data
    $file_input = $_FILES['document'] ?? ($_FILES['ine'] ?? ($_FILES['signup_document'] ?? null));
    if ($file_input && !empty($file_input['tmp_name']) && is_uploaded_file($file_input['tmp_name'])) {
        $orig_name = clean_param($file_input['name'], PARAM_FILE);
        $ext = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));
        $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
        if (in_array($ext, $allowed_exts)) {
            $upload_dir = $CFG->dirroot . '/uploads/documents/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            $safe_name = 'doc_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
            $target = $upload_dir . $safe_name;
            if (move_uploaded_file($file_input['tmp_name'], $target)) {
                $document_name = $orig_name;
                $document_url = $CFG->wwwroot . '/uploads/documents/' . $safe_name;
            }
        }
    }

    // Registrar solicitud en MariaDB
    $now = time();
    $rec = new stdClass();
    $rec->fullname = $fullname;
    $rec->email = $email;
    $rec->password = hash_internal_user_password($password);
    $rec->requested_role = $role;
    $rec->document_name = $document_name;
    $rec->document_url = $document_url;
    $rec->status = 'pendiente';
    $rec->timecreated = $now;
    $rec->timemodified = $now;

    try {
        $insert_id = $DB->insert_record('iinicia_solicitudes', $rec);

        api_response(true, [
            'id' => (int)$insert_id,
            'fullname' => $fullname,
            'email' => $email,
            'requested_role' => $role,
            'document_name' => $document_name,
            'document_url' => $document_url,
            'status' => 'pendiente'
        ], '¡Solicitud enviada con éxito! Tu registro quedará pendiente de aprobación por el Administrador escolar.', 201);
    } catch (\Throwable $e) {
        api_error('Error al guardar la solicitud en la base de datos: ' . $e->getMessage(), 500);
    }
}

// ==========================================
// 3. CONSULTAR PERFIL ACTUAL (/api/auth.php?action=me)
// ==========================================
if ($action === 'me') {
    $user = api_require_auth();
    $role = api_get_user_role($user);

    api_response(true, [
        'id' => (int)$user->id,
        'nombre' => fullname($user),
        'email' => $user->email,
        'username' => $user->username,
        'rol' => $role
    ], 'Perfil del usuario obtenido con éxito.');
}

api_error('Acción no reconocida en auth.php. Utiliza action=login, action=register o action=me.');

<?php
/**
 * =========================================================================================
 * 📘 PROGRAMACIÓN LITERARIA: NÚCLEO DE LA API Y PROTOCOLO DE SEGURIDAD
 * Archivo: api/api_helper.php
 * Ecosistema: IINICIA Moodle (Web & Android)
 * =========================================================================================
 *
 * 🎯 LA METÁFORA DEL MUNDO REAL: "El Oficial de Seguridad y Traductor de la Embajada"
 * Imagina que la base de datos de Moodle es una embajada acorazada y la App de Android es
 * un visitante extranjero que viene de viaje. El visitante no habla el idioma interno de la
 * embajada (tablas SQL de Moodle) ni tiene una credencial física de empleado.
 *
 * Este archivo actúa como el "Oficial de Seguridad":
 * 1. Recibe al visitante en la puerta de entrada (gestiona las peticiones HTTP y cabeceras CORS).
 * 2. Si el visitante presenta una credencial legítima (el Token Bearer sellado con HMAC), el oficial
 *    verifica el sello con una lupa matemática. Si el sello no está alterado y no ha caducado,
 *    le permite el paso y le dice a los demás archivos quién es este visitante ($USER->id).
 * 3. Traduce todas las respuestas al lenguaje internacional de datos puros (formato JSON).
 *
 * 🔄 FLUJO DE DATOS:
 * [App Android / Navegador Web] ---> Envia HTTP Request con Bearer Token
 *                                           │
 *                                           ▼
 *                              api_helper.php (Valida Token con HMAC-SHA256)
 *                                           │
 *                     ┌─────────────────────┴─────────────────────┐
 *                     ▼                                           ▼
 *            Token Válido (HTTP 200)                     Token Inválido (HTTP 401)
 *       Carga usuario en memoria ($USER)              Detiene ejecución con JSON Error
 *
 * 🛡️ MECANISMOS DE SEGURIDAD IMPLEMENTADOS:
 * - Criptografía simétrica HMAC-SHA256 para firma de sesiones (sin exponer contraseñas).
 * - CORS (Cross-Origin Resource Sharing) universal para permitir conexiones desde Android/Web.
 * - Desactivación del renderizado visual (AJAX_SCRIPT) para máxima ligereza y velocidad.
 * =========================================================================================
 */

// 1. Apagamos el motor gráfico de Moodle: Le ordenamos que trabaje en silencio sin HTML
define('AJAX_SCRIPT', true);

// 2. Cabeceras CORS universales: Permitimos que aplicaciones externas (Android, Web, Postman)
//    puedan solicitar datos sin que el navegador web bloquee la comunicación por política de origen.
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
header("Content-Type: application/json; charset=UTF-8");

// 3. Manejo de 'Preflight OPTIONS': Antes de enviar datos importantes, Android o el navegador
//    preguntan: "¿Servidor, me permites enviar datos?". Aquí respondemos inmediatamente que SÍ (HTTP 200).
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// 4. Conexión con el Cerebro Central (config.php de Moodle):
//    Buscamos el archivo de configuración para obtener acceso a la base de datos MariaDB ($DB).
$config_path = dirname(__DIR__) . '/config.php';
if (!file_exists($config_path)) {
    // Si estamos dentro de la ruta pública public/api/, subimos un nivel adicional
    $config_path = dirname(dirname(__DIR__)) . '/config.php';
}
if (!file_exists($config_path)) {
    $config_path = '/var/www/html/config.php';
}
require_once($config_path);

/**
 * 📤 FUNCIÓN PEDAGÓGICA: api_response()
 * Propósito: Empacar cualquier información en una "caja de regalo estándar" (JSON)
 * para que el teléfono móvil siempre reciba la misma estructura predecible:
 * - success: verdadero o falso (¿se logró la operación?)
 * - message: texto amigable para mostrar en pantalla (ej. "¡Tarea entregada!")
 * - data: el contenido real (cursos, tareas, notas, etc.)
 * - timestamp: la fecha y hora exacta del servidor en segundos UNIX
 */
function api_response($success, $data = null, $message = '', $http_code = 200) {
    http_response_code($http_code);
    echo json_encode([
        'success' => (bool)$success,
        'message' => $message,
        'data' => $data,
        'timestamp' => time()
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

/**
 * ⚠️ FUNCIÓN PEDAGÓGICA: api_error()
 * Propósito: Detener el proceso con gracia y explicarle al usuario qué salió mal.
 */
function api_error($message, $http_code = 400, $data = null) {
    api_response(false, $data, $message, $http_code);
}

/**
 * 📥 FUNCIÓN PEDAGÓGICA: api_get_request_data()
 * Propósito: El "recibidor universal de correspondencia".
 * No importa si el teléfono envía los datos en formato tradicional (formularios)
 * o en formato moderno (cuerpo JSON crudo); esta función los unifica en un arreglo limpio.
 */
function api_get_request_data() {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw, true);
    if (is_array($json)) {
        return array_merge($_REQUEST, $json);
    }
    return $_REQUEST;
}

/**
 * 🔑 FUNCIÓN PEDAGÓGICA: api_generate_token()
 * Propósito: Fabricar la "Credencial Digital Infalsificable" (Token Bearer).
 *
 * ¿Cómo funciona la firma matemática?
 * 1. Tomamos los datos del usuario: su ID, su correo y una fecha de expiración (30 días).
 * 2. Los sellamos con una clave ultra secreta que solo el servidor conoce ($CFG->passwordsaltmain).
 * 3. Mediante el algoritmo criptográfico HMAC-SHA256 generamos una firma única.
 * 4. Si alguien intenta alterar el ID del usuario en el teléfono, la firma deja de coincidir y es rechazado.
 */
function api_generate_token($user) {
    global $CFG;
    $secret = $CFG->passwordsaltmain ?? 'iinicia_token_secret_2026';
    $payload = [
        'uid' => (int)$user->id,
        'email' => $user->email,
        'time' => time(),
        'exp' => time() + (86400 * 30) // 30 días de vigencia continua
    ];
    $json = json_encode($payload);
    $signature = hash_hmac('sha256', $json, $secret);
    return base64_encode($json) . '.' . $signature;
}

/**
 * 🚪 FUNCIÓN PEDAGÓGICA: api_require_auth()
 * Propósito: El "Punto de Control de Acceso".
 * Cualquier archivo de la API que maneje información privada (tareas, calificaciones, etc.)
 * llama a esta función al inicio. Si el usuario no tiene token, o su token es falso/expirado,
 * la puerta se cierra inmediatamente con un código HTTP 401 Unauthorized.
 */
function api_require_auth() {
    global $DB, $CFG, $USER;

    // Leemos las cabeceras HTTP que envió el teléfono o navegador
    $headers = getallheaders();
    $auth_header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    
    // Soporte para tokens enviados por parámetro GET (útil para enlaces de descarga rápida)
    if (empty($auth_header) && isset($_GET['token'])) {
        $auth_header = 'Bearer ' . $_GET['token'];
    }

    // Verificamos que el formato sea estrictamente: "Bearer <token>"
    if (!preg_match('/Bearer\s(\S+)/i', $auth_header, $matches)) {
        api_error('Acceso no autorizado: Debes iniciar sesión e incluir tu Token Bearer.', 401);
    }

    $token = $matches[1];
    $parts = explode('.', $token);
    if (count($parts) !== 2) {
        api_error('El token de seguridad tiene un formato dañado.', 401);
    }

    list($payload_b64, $signature) = $parts;
    $json = base64_decode($payload_b64);
    if (!$json) {
        api_error('No se pudo decodificar el contenido del token.', 401);
    }

    // Verificación de la firma criptográfica
    $secret = $CFG->passwordsaltmain ?? 'iinicia_token_secret_2026';
    $expected_sig = hash_hmac('sha256', $json, $secret);

    // Comparación segura en tiempo constante para evitar ataques de temporización (Timing Attacks)
    if (!hash_equals($expected_sig, $signature)) {
        api_error('La firma digital del token es inválida o ha sido manipulada.', 401);
    }

    $payload = json_decode($json, true);
    if (!$payload || !isset($payload['uid']) || !isset($payload['exp'])) {
        api_error('El contenido interno del token es ilegible.', 401);
    }

    // Comprobamos si el token ya venció en el tiempo
    if (time() > $payload['exp']) {
        api_error('Tu sesión ha expirado por seguridad. Por favor ingresa nuevamente tu contraseña.', 401);
    }

    // Buscamos el usuario en la base de datos para confirmar que sigue activo
    $user = $DB->get_record('user', ['id' => $payload['uid'], 'deleted' => 0, 'suspended' => 0]);
    if (!$user) {
        api_error('El usuario asociado a esta cuenta ya no existe o fue suspendido.', 401);
    }

    // Configuramos la sesión global de Moodle para que el resto del sistema lo reconozca
    $USER = $user;
    return $user;
}

/**
 * 👑 FUNCIÓN PEDAGÓGICA: api_get_user_role()
 * Propósito: Determinar el rol oficial del usuario dentro de la jerarquía IINICIA.
 * Retorna: 'admin', 'coordinador', 'maestro' o 'alumno'.
 */
function api_get_user_role($user) {
    global $DB;
    
    // 1. ¿Es el Super-Administrador del sitio?
    if (is_siteadmin($user->id)) {
        return 'admin';
    }

    // 2. Revisamos los roles del sistema asignados en Moodle
    $syscontext = context_system::instance();
    $roles = get_user_roles($syscontext, $user->id);
    foreach ($roles as $r) {
        if ($r->roleid == 1) return 'admin';
        if ($r->roleid == 2) return 'coordinador';
        if ($r->roleid == 3) return 'maestro';
    }

    // 3. Revisamos si tiene rol explícito autorizado en la mesa de solicitudes
    $sol = $DB->get_record('iinicia_solicitudes', ['email' => $user->email, 'status' => 'aprobado']);
    if ($sol && in_array($sol->requested_role, ['admin', 'coordinador', 'maestro', 'alumno', 'aspirante'])) {
        return $sol->requested_role;
    }

    // 4. ¿Está matriculado como profesor con permiso de edición en alguna clase?
    $teacher_enrol = $DB->record_exists_sql("
        SELECT ra.id 
        FROM {role_assignments} ra
        WHERE ra.userid = :uid AND ra.roleid IN (2, 3, 4)
    ", ['uid' => $user->id]);
    if ($teacher_enrol) return 'maestro';

    // Por descarte seguro, cualquier otro usuario es un estudiante
    return 'alumno';
}

<?php
define('AJAX_SCRIPT', true);
require('../config.php');

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido.']);
    exit;
}

$fullname = clean_text($_POST['signup_fullname'] ?? '', PARAM_TEXT);
$email = clean_param($_POST['signup_email'] ?? '', PARAM_EMAIL);
$password = clean_param($_POST['signup_password'] ?? '', PARAM_RAW);
$role = clean_param($_POST['signup_role'] ?? 'alumno', PARAM_ALPHA);

if (empty($fullname) || empty($email) || empty($password)) {
    echo json_encode(['success' => false, 'error' => 'Por favor completa todos los campos requeridos.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'error' => 'El correo electrónico ingresado no tiene un formato válido.']);
    exit;
}

if (strlen($password) < 6) {
    echo json_encode(['success' => false, 'error' => 'La contraseña debe tener al menos 6 caracteres.']);
    exit;
}

$allowed_roles = ['alumno', 'maestro', 'admin', 'coordinador', 'aspirante'];
if (!in_array(strtolower($role), $allowed_roles)) {
    $role = 'alumno';
}

// 1. Comprobar si ya existe una solicitud pendiente con este email
$existing = $DB->get_record('iinicia_solicitudes', ['email' => $email, 'status' => 'pendiente']);
if ($existing) {
    echo json_encode([
        'success' => false,
        'error' => 'Ya existe una solicitud pendiente de aprobación registrada con este correo electrónico.'
    ]);
    exit;
}

// 2. Comprobar si ya existe un usuario activo con este email o username en Moodle
$existing_user = $DB->get_record('user', ['email' => $email, 'deleted' => 0]);
if ($existing_user) {
    echo json_encode([
        'success' => false,
        'error' => 'Ya existe una cuenta activa con este correo electrónico. Por favor utiliza la pestaña "Iniciar Sesión".'
    ]);
    exit;
}

// 3. Procesar subida de documento de identidad (INE, credencial o PDF)
$document_name = null;
$document_url = null;

if (!empty($_FILES['signup_document']['tmp_name']) && is_uploaded_file($_FILES['signup_document']['tmp_name'])) {
    $orig_name = clean_param($_FILES['signup_document']['name'], PARAM_FILE);
    $ext = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));
    $allowed_exts = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
    if (in_array($ext, $allowed_exts)) {
        $upload_dir = $CFG->dirroot . '/uploads/documents/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        $safe_name = 'doc_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
        $target = $upload_dir . $safe_name;
        if (move_uploaded_file($_FILES['signup_document']['tmp_name'], $target)) {
            $document_name = $orig_name;
            $document_url = $CFG->wwwroot . '/uploads/documents/' . $safe_name;
        }
    }
}

// 4. Registrar la solicitud en la base de datos
$now = time();
$record = new stdClass();
$record->fullname = $fullname;
$record->email = $email;
$record->password = hash_internal_user_password($password);
$record->requested_role = strtolower($role);
$record->document_name = $document_name;
$record->document_url = $document_url;
$record->status = 'pendiente';
$record->timecreated = $now;
$record->timemodified = $now;

try {
    $insert_id = $DB->insert_record('iinicia_solicitudes', $record);

    if (file_exists($CFG->dirroot . '/iinicia_supabase.php')) {
        require_once($CFG->dirroot . '/iinicia_supabase.php');
    } else if (file_exists('/var/www/html/iinicia_supabase.php')) {
        require_once('/var/www/html/iinicia_supabase.php');
    }
    if (function_exists('iinicia_supabase_insert_solicitud')) {
        iinicia_supabase_insert_solicitud($fullname, $email, $password, strtolower($role));
    }

    $role_labels = [
        'alumno' => 'Alumno',
        'maestro' => 'Maestro',
        'coordinador' => 'Coordinador Académico',
        'aspirante' => 'Aspirante',
        'admin' => 'Admind'
    ];
    $role_display = $role_labels[strtolower($role)] ?? 'Alumno';

    echo json_encode([
        'success' => true,
        'message' => "¡Solicitud recibida con éxito! Tu registro como <strong>{$role_display}</strong> ha sido enviado. El administrador la revisará y activará tu cuenta en breve."
    ]);
} catch (\Throwable $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Ocurrió un error al guardar la solicitud: ' . $e->getMessage()
    ]);
}
exit;


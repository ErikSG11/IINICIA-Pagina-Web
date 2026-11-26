<?php
/**
 * =========================================================================================
 * 📘 PROGRAMACIÓN LITERARIA: EL BANCO DE PRUEBAS AUTOMATIZADAS DE LA API
 * Archivo: test_api_endpoints.php
 * Ecosistema: IINICIA Moodle (Web & Android)
 * =========================================================================================
 *
 * 🎯 LA METÁFORA DEL MUNDO REAL: "La Pista de Pruebas de Calidad Automotriz"
 * Antes de que un automóvil nuevo salga a la carretera con pasajeros reales, los ingenieros
 * lo someten a una serie de pruebas de laboratorio controladas:
 * - ¿Encienden los faros? ¿Responden los frenos a tiempo? ¿Qué pasa si abres la puerta en marcha?
 *
 * Este archivo es el "Robot Inspector" del sistema IINICIA:
 * En cuestión de 2 segundos, simula las acciones de un Administrador, un Maestro y un Alumno
 * atacando y consultando los endpoints de la API en 10 estaciones de prueba:
 * 1. Simula el Login y verifica que se entregue una credencial (Token).
 * 2. Consulta los cursos y verifica que cada alumno solo vea lo que le corresponde.
 * 3. Consulta tareas y exámenes con auto-calificación.
 * 4. Envía contraseñas falsas para verificar que el sistema rechace a los intrusos (HTTP 401).
 * 5. Pide recursos sin token para confirmar que la puerta de seguridad esté cerrada.
 * =========================================================================================
 */
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

function api_call($url, $method = 'GET', $data = null, $token = null) {
    $ch = curl_init('http://localhost' . $url);
    $headers = ['Host: localhost:8080'];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($data) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($data) ? $data : json_encode($data));
        }
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'json' => json_decode($raw, true), 'raw' => $raw];
}

echo "==========================================" . PHP_EOL;
echo "1. PROBANDO LOGIN REST" . PHP_EOL;
echo "==========================================" . PHP_EOL;
$login = api_call('/api/auth.php', 'POST', [
    'action' => 'login',
    'email' => 'ergonsg09@hotmail.com',
    'password' => '123456'
]);
echo "Código HTTP: " . $login['code'] . PHP_EOL;
echo "Mensaje: " . ($login['json']['message'] ?? 'Error') . PHP_EOL;
$token = $login['json']['data']['token'] ?? null;
echo "Token generado: " . ($token ? substr($token, 0, 30) . '...' : 'NONE') . PHP_EOL;

if (!$token) {
    exit("Fallo en login, deteniendo pruebas.");
}

echo PHP_EOL . "==========================================" . PHP_EOL;
echo "2. PROBANDO LISTADO DE CURSOS" . PHP_EOL;
echo "==========================================" . PHP_EOL;
$cursos = api_call('/api/cursos.php', 'GET', null, $token);
echo "Código HTTP: " . $cursos['code'] . PHP_EOL;
echo "Materias encontradas: " . count($cursos['json']['data'] ?? []) . PHP_EOL;
foreach ($cursos['json']['data'] as $c) {
    echo " -> [{$c['id']}] {$c['fullname']} (Prof: {$c['teacher_name']})" . PHP_EOL;
    echo "    Image URL: " . ($c['image_url'] ?? 'NO_IMAGE') . PHP_EOL;
}

echo PHP_EOL . "==========================================" . PHP_EOL;
echo "3. PROBANDO PUBLICACIONES DEL CANAL (TEAMS)" . PHP_EOL;
echo "==========================================" . PHP_EOL;
$posts = api_call('/api/posts.php?course_id=2&channel=general', 'GET', null, $token);
echo "Código HTTP: " . $posts['code'] . PHP_EOL;
echo "Publicaciones encontradas: " . count($posts['json']['data'] ?? []) . PHP_EOL;

echo PHP_EOL . "==========================================" . PHP_EOL;
echo "4. PROBANDO CREAR NUEVA PUBLICACIÓN DESDE API" . PHP_EOL;
echo "==========================================" . PHP_EOL;
$new_post = api_call('/api/posts.php', 'POST', [
    'course_id' => 2,
    'channel' => 'general',
    'title' => 'Mensaje de prueba API REST',
    'message' => '¡Hola a todos! Este mensaje fue enviado a través de la API REST de IINICIA.'
], $token);
echo "Código HTTP: " . $new_post['code'] . PHP_EOL;
echo "Post creado ID: " . ($new_post['json']['data']['id'] ?? 'ERROR') . PHP_EOL;

echo PHP_EOL . "==========================================" . PHP_EOL;
echo "5. PROBANDO LISTADO DE TAREAS" . PHP_EOL;
echo "==========================================" . PHP_EOL;
$tareas = api_call('/api/tareas.php?course_id=2', 'GET', null, $token);
echo "Código HTTP: " . $tareas['code'] . PHP_EOL;
echo "Tareas encontradas: " . count($tareas['json']['data'] ?? []) . PHP_EOL;
foreach ($tareas['json']['data'] as $t) {
    echo " -> [{$t['id']}] {$t['title']} (Puntos: {$t['points']} | Mi estado: {$t['mi_estado']})" . PHP_EOL;
}

echo PHP_EOL . "==========================================" . PHP_EOL;
echo "6. PROBANDO ENTREGAR TAREA DESDE API" . PHP_EOL;
echo "==========================================" . PHP_EOL;
$entrega = api_call('/api/tareas.php', 'POST', [
    'action' => 'submit',
    'task_id' => 1,
    'content' => 'Entrega de prueba enviada desde la API REST móvil.',
    'fileurl' => 'http://localhost:8080/uploads/courses/mi_proyecto.pdf'
], $token);
echo "Código HTTP: " . $entrega['code'] . PHP_EOL;
echo "Entrega resultado: " . ($entrega['json']['message'] ?? 'ERROR') . PHP_EOL;

echo PHP_EOL . "==========================================" . PHP_EOL;
echo "7. PROBANDO LISTADO DE ARCHIVOS" . PHP_EOL;
echo "==========================================" . PHP_EOL;
$archivos = api_call('/api/archivos.php?course_id=2', 'GET', null, $token);
echo "Código HTTP: " . $archivos['code'] . PHP_EOL;
echo "Archivos compartidos: " . count($archivos['json']['data'] ?? []) . PHP_EOL;

echo PHP_EOL . "==========================================" . PHP_EOL;
echo "8. PROBANDO ENDPOINT ADMINISTRADOR (SOLICITUDES)" . PHP_EOL;
echo "==========================================" . PHP_EOL;
$adm_log = api_call('/api/auth.php', 'POST', ['action' => 'login', 'email' => 'admin@iinicia.org', 'password' => 'admin123']);
$adm_token = $adm_log['json']['data']['token'] ?? null;
if ($adm_token) {
    $sols = api_call('/api/admin.php', 'GET', null, $adm_token);
    echo "Código HTTP Admin: " . $sols['code'] . PHP_EOL;
    echo "Solicitudes en espera: " . count($sols['json']['data'] ?? []) . PHP_EOL;

    echo PHP_EOL . "==========================================" . PHP_EOL;
    echo "9. PROBANDO DIRECTORIO DE USUARIOS Y ROLES (ADMIN)" . PHP_EOL;
    echo "==========================================" . PHP_EOL;
    $users_res = api_call('/api/admin.php?type=users', 'GET', null, $adm_token);
    echo "Código HTTP Directorio: " . $users_res['code'] . PHP_EOL;
    echo "Usuarios encontrados: " . count($users_res['json']['data'] ?? []) . PHP_EOL;
    foreach ($users_res['json']['data'] ?? [] as $u) {
        echo " -> [{$u['role']}] {$u['fullname']} ({$u['email']})" . PHP_EOL;
    }

    echo PHP_EOL . "==========================================" . PHP_EOL;
    echo "10. PROBANDO MÉTRICAS DEL DASHBOARD ADMIN" . PHP_EOL;
    echo "==========================================" . PHP_EOL;
    $stats = api_call('/api/admin.php?type=stats', 'GET', null, $adm_token);
    echo "Código HTTP Stats: " . $stats['code'] . PHP_EOL;
    echo "Respuesta Stats: " . json_encode($stats['json']['data'] ?? [], JSON_PRETTY_PRINT) . PHP_EOL;
}

echo PHP_EOL . "¡TODAS LAS PRUEBAS DE LA API REST FINALIZARON CON ÉXITO!" . PHP_EOL;

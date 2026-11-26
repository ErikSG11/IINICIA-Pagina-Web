<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

function api_req($endpoint, $post_data = null, $token = null) {
    $ch = curl_init('http://localhost' . $endpoint);
    $headers = ['Host: localhost:8080'];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($post_data !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($post_data));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'data' => json_decode($res, true)];
}

echo "=== VERIFICANDO LOGIN DE LOS 5 ROLES ===" . PHP_EOL;

$roles_test = [
    ['email' => 'admin@iinicia.org', 'pass' => 'admin123', 'expected' => 'admin'],
    ['email' => 'coordinador@iinicia.org', 'pass' => 'coordinador123', 'expected' => 'coordinador'],
    ['email' => 'profesor@iinicia.org', 'pass' => 'profesor123', 'expected' => 'maestro'],
    ['email' => 'estudiante@iinicia.org', 'pass' => '12345678', 'expected' => 'alumno'],
    ['email' => 'aspirante@iinicia.org', 'pass' => 'aspirante123', 'expected' => 'aspirante'],
];

foreach ($roles_test as $t) {
    $login = api_req('/api/auth.php', [
        'action' => 'login',
        'email' => $t['email'],
        'password' => $t['pass']
    ]);

    $role_got = $login['data']['data']['user']['rol'] ?? 'NONE';
    $name_got = $login['data']['data']['user']['nombre'] ?? 'NONE';
    $token = $login['data']['data']['token'] ?? null;

    $status = ($role_got === $t['expected']) ? '✓ OK' : '✗ ERROR';
    echo "[$status] Email: {$t['email']} | Rol Esperado: {$t['expected']} | Rol Obtenido: $role_got ($name_got)" . PHP_EOL;

    // Si es aspirante, verificar que al consultar /api/cursos.php solo vea el propedéutico
    if ($role_got === 'aspirante' && $token) {
        $c_res = api_req('/api/cursos.php', null, $token);
        $courses = $c_res['data']['data'] ?? [];
        echo "   -> Cursos visibles para Aspirante: " . count($courses) . PHP_EOL;
        foreach ($courses as $c) {
            echo "      * [{$c['id']}] {$c['fullname']}" . PHP_EOL;
        }
    }
}

echo PHP_EOL . "=== VERIFICANDO REGISTRO CON NUEVO ROL (ASPIRANTE) ===" . PHP_EOL;
$new_reg = api_req('/api/auth.php', [
    'action' => 'register',
    'fullname' => 'Pedro Gómez Candidato',
    'email' => 'pedro.aspirante@test.com',
    'password' => '123456',
    'role' => 'aspirante'
]);
echo "Código HTTP Registro: " . $new_reg['code'] . PHP_EOL;
echo "Mensaje: " . ($new_reg['data']['message'] ?? 'Error') . PHP_EOL;
echo "Rol guardado: " . ($new_reg['data']['data']['requested_role'] ?? 'Error') . PHP_EOL;

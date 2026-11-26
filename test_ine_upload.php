<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

echo "=== 1. CREANDO DOCUMENTO DUMMY (INE/PDF) ===" . PHP_EOL;
$dummy_pdf = '/tmp/ine_mariana_test.pdf';
file_put_contents($dummy_pdf, "%PDF-1.4\n% Dummy INE Document for Testing\n%%EOF");

echo "=== 2. SIMULANDO REGISTRO WEB CON INE ADJUNTO ===" . PHP_EOL;
$post_fields = [
    'signup_fullname' => 'Mariana López aspirante',
    'signup_email' => 'mariana.lopez@test.com',
    'signup_password' => '123456',
    'signup_role' => 'aspirante',
    'signup_document' => new CURLFile($dummy_pdf, 'application/pdf', 'ine_mariana_oficial.pdf')
];

$ch = curl_init('http://localhost/login/signup_request.php');
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Host: localhost:8080']);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $post_fields);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$res_raw = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "Código HTTP: $code" . PHP_EOL;
echo "Respuesta del registro:" . PHP_EOL;
echo $res_raw . PHP_EOL;

echo PHP_EOL . "=== 3. VERIFICANDO EN BASE DE DATOS MARIADB ===" . PHP_EOL;
$sol = $DB->get_record('iinicia_solicitudes', ['email' => 'mariana.lopez@test.com']);
if ($sol) {
    echo "ID: {$sol->id}" . PHP_EOL;
    echo "Nombre: {$sol->fullname}" . PHP_EOL;
    echo "Rol: {$sol->requested_role}" . PHP_EOL;
    echo "Documento Nombre: " . ($sol->document_name ?? 'NULL') . PHP_EOL;
    echo "Documento URL: " . ($sol->document_url ?? 'NULL') . PHP_EOL;
    echo "Estado: {$sol->status}" . PHP_EOL;
} else {
    echo "ERROR: No se encontró la solicitud en la base de datos." . PHP_EOL;
}

echo PHP_EOL . "=== 4. VERIFICANDO QUE EL ADMINISTRADOR PUEDE VER EL DOCUMENTO POR API ===" . PHP_EOL;
require_once('/var/www/html/test_api_endpoints.php');
$adm_log = api_call('/api/auth.php', 'POST', ['action' => 'login', 'email' => 'admin@iinicia.org', 'password' => 'admin123']);
$adm_token = $adm_log['json']['data']['token'] ?? null;
$sols = api_call('/api/admin.php', 'GET', null, $adm_token);

$found_mariana = false;
foreach ($sols['json']['data'] as $s) {
    if ($s['email'] === 'mariana.lopez@test.com') {
        $found_mariana = true;
        echo "✓ Encontrada en panel admin: {$s['fullname']}" . PHP_EOL;
        echo "   -> Rol: {$s['requested_role']}" . PHP_EOL;
        echo "   -> Documento: {$s['document_name']}" . PHP_EOL;
        echo "   -> Enlace para el Admin: {$s['document_url']}" . PHP_EOL;
        break;
    }
}

if ($found_mariana) {
    echo "¡PRUEBA EXITOSA! El Administrador puede consultar y abrir el documento de identidad." . PHP_EOL;
} else {
    echo "ERROR: Mariana no apareció en la lista del administrador." . PHP_EOL;
}

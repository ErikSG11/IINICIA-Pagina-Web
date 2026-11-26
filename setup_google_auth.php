<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

echo "=== Configurando 2FA Google Authenticator para Alumnos y Maestros ===" . PHP_EOL;

// 1. Configurar factor_role (Para alumnos y maestros)
set_config('enabled', 1, 'factor_role');
set_config('weight', 100, 'factor_role');
set_config('roles', '2,3,4,5,7', 'factor_role');

// 2. Configurar factor_totp (Google Authenticator)
set_config('enabled', 1, 'factor_totp');
set_config('weight', 100, 'factor_totp');
set_config('totplink', 1, 'factor_totp');
set_config('window', 15, 'factor_totp');

// 3. Configurar factor_grace para enrolamiento inicial de TOTP
set_config('enabled', 1, 'factor_grace');
set_config('weight', 100, 'factor_grace');
set_config('graceperiod', 604800, 'factor_grace'); // 7 días
set_config('forcesetup', 1, 'factor_grace');

// 4. Desactivar otros factores que no se usen
set_config('enabled', 0, 'factor_email');
set_config('enabled', 0, 'factor_nosetup');
set_config('enabled', 0, 'factor_admin');

// 5. Configurar tool_mfa general
set_config('factor_order', 'role,grace,totp', 'tool_mfa');
set_config('redir_exclusions', "/admin/tool/mfa/action.php\n/admin/tool/mfa/user_preferences.php", 'tool_mfa');
set_config('enabled', 1, 'tool_mfa');

echo "Configuración en base de datos aplicada con éxito." . PHP_EOL;

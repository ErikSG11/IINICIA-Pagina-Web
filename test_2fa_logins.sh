#!/bin/bash
set -e

echo "=== 1. TEST ADMIN LOGIN (DEBE PASAR DIRECTO SIN 2FA) ==="
rm -f /tmp/admin_cookie.txt
curl -s -c /tmp/admin_cookie.txt -b /tmp/admin_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/login/index.php" > /tmp/admin_login.html

TOKEN_ADMIN=$(grep 'name="logintoken"' /tmp/admin_login.html | sed -n 's/.*value="\([^"]*\)".*/\1/p' | head -n 1)

RESP_ADMIN=$(curl -s -L -c /tmp/admin_cookie.txt -b /tmp/admin_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  -d "username=admin&password=Admin12345!&logintoken=${TOKEN_ADMIN}" \
  "http://localhost/login/index.php")

if echo "$RESP_ADMIN" | grep -q "auth.php\|setupfactor\|tool_mfa"; then
  echo "FAIL: Admin fue redirigido a 2FA"
else
  echo "PASS: Admin entró directo sin 2FA"
fi

echo "=== 2. TEST PROFESOR LOGIN (DEBE PEDIR CONFIGURAR O INGRESAR 2FA) ==="
rm -f /tmp/prof_2fa_cookie.txt
curl -s -c /tmp/prof_2fa_cookie.txt -b /tmp/prof_2fa_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/login/index.php" > /tmp/prof_login.html

TOKEN_PROF=$(grep 'name="logintoken"' /tmp/prof_login.html | sed -n 's/.*value="\([^"]*\)".*/\1/p' | head -n 1)

RESP_PROF=$(curl -s -L -c /tmp/prof_2fa_cookie.txt -b /tmp/prof_2fa_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  -d "username=profesor&password=Profesor123!&logintoken=${TOKEN_PROF}" \
  "http://localhost/login/index.php")

echo "$RESP_PROF" > /tmp/prof_resp.html

if echo "$RESP_PROF" | grep -qi "action.php\|auth.php\|Google Authenticator\|Configurar factor\|Código de verificación\|qrcode"; then
  echo "PASS: Profesor fue dirigido a pantalla de 2FA / configuración de Google Authenticator"
else
  echo "FAIL: Profesor no fue dirigido a 2FA"
fi

echo "=== 3. TEST ESTUDIANTE LOGIN (DEBE PEDIR CONFIGURAR O INGRESAR 2FA) ==="
rm -f /tmp/stud_2fa_cookie.txt
curl -s -c /tmp/stud_2fa_cookie.txt -b /tmp/stud_2fa_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/login/index.php" > /tmp/stud_login.html

TOKEN_STUD=$(grep 'name="logintoken"' /tmp/stud_login.html | sed -n 's/.*value="\([^"]*\)".*/\1/p' | head -n 1)

RESP_STUD=$(curl -s -L -c /tmp/stud_2fa_cookie.txt -b /tmp/stud_2fa_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  -d "username=estudiante&password=Estudiante123!&logintoken=${TOKEN_STUD}" \
  "http://localhost/login/index.php")

echo "$RESP_STUD" > /tmp/stud_resp.html

if echo "$RESP_STUD" | grep -qi "action.php\|auth.php\|Google Authenticator\|Configurar factor\|Código de verificación\|qrcode"; then
  echo "PASS: Estudiante fue dirigido a pantalla de 2FA / configuración de Google Authenticator"
else
  echo "FAIL: Estudiante no fue dirigido a 2FA"
fi


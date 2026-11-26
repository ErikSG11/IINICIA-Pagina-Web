#!/bin/bash
set -e

# Login as profesor
curl -s -c /tmp/prof_cookie.txt -b /tmp/prof_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/login/index.php" > /tmp/login_page.html

TOKEN=$(grep 'name="logintoken"' /tmp/login_page.html | sed -n 's/.*value="\([^"]*\)".*/\1/p' | head -n 1)

curl -s -L -c /tmp/prof_cookie.txt -b /tmp/prof_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  -d "username=profesor&password=Profesor123!&logintoken=${TOKEN}" \
  "http://localhost/login/index.php" > /dev/null

echo "=== 1. PROFESOR: VISTA TEAMS (view.php?id=2) ==="
curl -s -c /tmp/prof_cookie.txt -b /tmp/prof_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/course/view.php?id=2" > /tmp/prof_teams.html

if grep -q "Editar Clase" /tmp/prof_teams.html; then
  echo "PASS: Tab 'Editar Clase' visible para profesor"
else
  echo "FAIL: Tab 'Editar Clase' NO visible para profesor"
fi

echo "=== 2. PROFESOR: VISTA EDITAR CLASE (view.php?id=2&tab=editar) ==="
curl -s -c /tmp/prof_cookie.txt -b /tmp/prof_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/course/view.php?id=2&tab=editar" > /tmp/prof_edit.html

if grep -q "Gestión de la Clase" /tmp/prof_edit.html; then
  echo "PASS: 'Gestión de la Clase' presente"
else
  echo "FAIL: 'Gestión de la Clase' NO encontrada"
fi

if grep -q "Datos Generales" /tmp/prof_edit.html; then
  echo "PASS: 'Datos Generales' presente"
else
  echo "FAIL: 'Datos Generales' NO encontrado"
fi

if grep -q "Alumnos Inscritos" /tmp/prof_edit.html; then
  echo "PASS: 'Alumnos Inscritos' presente"
else
  echo "FAIL: 'Alumnos Inscritos' NO encontrado"
fi

if grep -q "Cambiar Profesor Asignado" /tmp/prof_edit.html; then
  echo "FAIL: 'Cambiar Profesor Asignado' ES VISIBLE para profesor (debería estar oculto)"
else
  echo "PASS: 'Cambiar Profesor Asignado' oculto para profesor"
fi

if grep -q "Zona de Peligro: Eliminar Clase" /tmp/prof_edit.html; then
  echo "FAIL: 'Zona de Peligro' ES VISIBLE para profesor (debería estar oculto)"
else
  echo "PASS: 'Zona de Peligro' oculto para profesor"
fi

if grep -q "modalDeleteStep1" /tmp/prof_edit.html; then
  echo "FAIL: Modales de eliminación presentes para profesor (deberían estar ocultos)"
else
  echo "PASS: Modales de eliminación ocultos para profesor"
fi

echo "=== 3. ESTUDIANTE: VERIFICAR QUE NO TIENE ACCESO A EDITAR ==="
curl -s -c /tmp/stud_cookie.txt -b /tmp/stud_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/login/index.php" > /tmp/login_page_stud.html

TOKEN_STUD=$(grep 'name="logintoken"' /tmp/login_page_stud.html | sed -n 's/.*value="\([^"]*\)".*/\1/p' | head -n 1)

curl -s -L -c /tmp/stud_cookie.txt -b /tmp/stud_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  -d "username=estudiante&password=Estudiante123!&logintoken=${TOKEN_STUD}" \
  "http://localhost/login/index.php" > /dev/null

curl -s -c /tmp/stud_cookie.txt -b /tmp/stud_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/course/view.php?id=2" > /tmp/stud_view.html

if grep -q "Editar Clase" /tmp/stud_view.html; then
  echo "FAIL: Tab 'Editar Clase' visible para estudiante (debería estar oculto)"
else
  echo "PASS: Tab 'Editar Clase' oculto para estudiante"
fi

curl -s -c /tmp/stud_cookie.txt -b /tmp/stud_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/course/view.php?id=2&tab=editar" > /tmp/stud_edit_attempt.html

if grep -q "Gestión de la Clase" /tmp/stud_edit_attempt.html; then
  echo "FAIL: Estudiante pudo ver 'Gestión de la Clase'"
else
  echo "PASS: Estudiante no puede acceder a 'Gestión de la Clase'"
fi

echo "=== 4. ADMINISTRADOR: VERIFICAR QUE TIENE TODAS LAS OPCIONES ==="
curl -s -c /tmp/admin_cookie.txt -b /tmp/admin_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/login/index.php" > /tmp/login_page_admin.html

TOKEN_ADMIN=$(grep 'name="logintoken"' /tmp/login_page_admin.html | sed -n 's/.*value="\([^"]*\)".*/\1/p' | head -n 1)

curl -s -L -c /tmp/admin_cookie.txt -b /tmp/admin_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  -d "username=admin&password=Admin12345!&logintoken=${TOKEN_ADMIN}" \
  "http://localhost/login/index.php" > /dev/null

curl -s -c /tmp/admin_cookie.txt -b /tmp/admin_cookie.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/course/view.php?id=2" > /tmp/admin_view.html

if grep -q "Cambiar Profesor Asignado" /tmp/admin_view.html; then
  echo "PASS: 'Cambiar Profesor Asignado' visible para admin"
else
  echo "FAIL: 'Cambiar Profesor Asignado' no visible para admin"
fi

if grep -q "Zona de Peligro: Eliminar Clase" /tmp/admin_view.html; then
  echo "PASS: 'Zona de Peligro: Eliminar Clase' visible para admin"
else
  echo "FAIL: 'Zona de Peligro: Eliminar Clase' no visible para admin"
fi

echo "=== ALL VERIFICATIONS COMPLETE ==="

#!/bin/bash
set -e

rm -f /tmp/cookie_prof.txt
curl -s -c /tmp/cookie_prof.txt -b /tmp/cookie_prof.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/login/index.php" > /tmp/login_form.html

TOKEN=$(grep 'name="logintoken"' /tmp/login_form.html | sed -n 's/.*value="\([^"]*\)".*/\1/p' | head -n 1)

RESP=$(curl -s -L -c /tmp/cookie_prof.txt -b /tmp/cookie_prof.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  -d "username=profesor&password=Profesor123!&logintoken=${TOKEN}" \
  "http://localhost/login/index.php")

echo "$RESP" > /tmp/prof_dashboard.html

echo "=== PROFESOR LOGIN RESPONSE ==="
grep "<title>" /tmp/prof_dashboard.html || true
grep -C 2 -i "notificación\|factor\|mfa\|configurar" /tmp/prof_dashboard.html | head -n 15 || true


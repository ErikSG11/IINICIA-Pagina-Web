#!/bin/bash
set -e

rm -f /tmp/cookie_prof_totp.txt
curl -s -c /tmp/cookie_prof_totp.txt -b /tmp/cookie_prof_totp.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  "http://localhost/login/index.php" > /tmp/login_p_totp.html

TOKEN=$(grep 'name="logintoken"' /tmp/login_p_totp.html | sed -n 's/.*value="\([^"]*\)".*/\1/p' | head -n 1)

RESP=$(curl -s -L -c /tmp/cookie_prof_totp.txt -b /tmp/cookie_prof_totp.txt \
  -H "Host: localhost:8080" --connect-to localhost:8080:localhost:80 \
  -d "username=profesor&password=Profesor123!&logintoken=${TOKEN}" \
  "http://localhost/login/index.php")

echo "$RESP" > /tmp/prof_totp_resp.html

echo "=== PROFESOR LOGIN WITH ACTIVE TOTP ==="
grep "<title>" /tmp/prof_totp_resp.html || true
grep -C 2 -i "verificationcode\|código\|autenticador" /tmp/prof_totp_resp.html | head -n 20 || true


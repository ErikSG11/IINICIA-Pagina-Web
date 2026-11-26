#!/bin/bash
set -e
SESSKEY=$(grep 'name="sesskey"' /tmp/prof_edit2.html | head -n 1 | sed -n 's/.*value="\([^"]*\)".*/\1/p')
curl -s -L -c /tmp/prof_cookie.txt -b /tmp/prof_cookie.txt \
  -H 'Host: localhost:8080' --connect-to localhost:8080:localhost:80 \
  -d "sesskey=${SESSKEY}&iinicia_enrol_student=1&iinicia_student_id=3" \
  'http://localhost/course/view.php?id=2&tab=editar' > /tmp/prof_enrolled.html
grep '¡Alumno' /tmp/prof_enrolled.html


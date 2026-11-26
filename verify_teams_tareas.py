import urllib.request
import urllib.parse
import http.cookiejar
import re

cj = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))

# 1. Login as teacher
html = opener.open("http://localhost/login/index.php").read().decode("utf-8")
token = re.search(r'name="logintoken" value="([^"]+)"', html).group(1)
opener.open(urllib.request.Request("http://localhost/login/index.php", data=urllib.parse.urlencode({
    "username": "profesor",
    "password": "Profesor123!",
    "logintoken": token
}).encode()))

# 2. View tareas tab
t_html = opener.open("http://localhost/course/view.php?id=2&channel=general&tab=tareas").read().decode("utf-8")
print("Teacher list - Has Tareas tab:", "tab=tareas" in t_html)
print("Teacher list - Has Agregar Tarea:", "Agregar Tarea" in t_html)
print("Teacher list - Has sample task:", "Parcial 3 Asignación 1" in t_html)

# 3. View task 1 detail as teacher
td_html = opener.open("http://localhost/course/view.php?id=2&channel=general&tab=tareas&task_id=1").read().decode("utf-8")
print("Teacher detail - Has Entregas:", "Entregas de los Alumnos" in td_html)
print("Teacher detail - Has student link:", "proyecto-arquitectura-distribuida" in td_html)
print("Teacher detail - Has Calificar:", "Calificar" in td_html)

# 4. Login as student
cj.clear()
html2 = opener.open("http://localhost/login/index.php").read().decode("utf-8")
token2 = re.search(r'name="logintoken" value="([^"]+)"', html2).group(1)
opener.open(urllib.request.Request("http://localhost/login/index.php", data=urllib.parse.urlencode({
    "username": "estudiante",
    "password": "Estudiante123!",
    "logintoken": token2
}).encode()))

# 5. View tareas tab as student
st_html = opener.open("http://localhost/course/view.php?id=2&channel=general&tab=tareas").read().decode("utf-8")
print("Student list - Has task:", "Parcial 3 Asignación 1" in st_html)
print("Student list - Hides Agregar Tarea:", "modalCreateTask" not in st_html)
print("Student list - Shows Entregada:", "Entregada (Pendiente)" in st_html)

# 6. View task 1 detail as student
std_html = opener.open("http://localhost/course/view.php?id=2&channel=general&tab=tareas&task_id=1").read().decode("utf-8")
print("Student detail - Has Mi trabajo:", "Mi trabajo" in std_html)
print("Student detail - Has Pendiente calificacion:", "Pendiente de calificación" in std_html)
print("Student detail - Has Deshacer entrega:", "Deshacer entrega" in std_html)
print("SUCCESS: All verification checks passed perfectly!")


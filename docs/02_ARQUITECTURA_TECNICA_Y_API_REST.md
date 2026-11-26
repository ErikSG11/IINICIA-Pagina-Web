# Arquitectura Técnica, Modelo de Datos y Especificación de la API REST
**Ecosistema Educativo IINICIA**  
**Tipo de Documento:** Especificación Técnica de Ingeniería y Referencia de API  
**Versión de la API:** v1.0 RESTful JSON  

---

## 1. Visión General de la Infraestructura

El sistema se ejecuta sobre contenedores Docker orquestados, garantizando aislamiento de procesos y portabilidad multiplataforma:

```
[ Cliente Android ] (Retrofit / OkHttp) 
       |
       |  HTTP/1.1 (JSON + Authorization: Bearer <HMAC>)
       v
[ Host / Red LAN ] (192.168.x.x:8080 o localhost:8080)
       |
       v
[ Contenedor Docker: moodle_app ]
  - Servidor Web: Apache 2.4 + PHP 8.1
  - Moodle Core 4.x
  - Controladores API: /var/www/html/public/api/*.php
  - Interfaz Web Personalizada: /var/www/html/public/my/index.php
       |
       |  TCP 3306 (moodle:MoodlePass123!)
       v
[ Contenedor Docker: moodle_mariadb ]
  - Motor: MariaDB 10.11 InnoDB
  - Esquema: moodle (Prefijo de tablas: mdl_)
```

---

## 2. Configuración de Host Dinámico (Multi-Host Resolution)

Para evitar el error clásico de Moodle (`redirecterrordetected`) al alternar entre pruebas locales en la PC (`localhost`) y pruebas en dispositivos físicos mediante Wi-Fi (`192.168.x.x`), se implementó resolución dinámica de host en `config.php`:

```php
if (!empty($_SERVER['HTTP_HOST'])) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' 
                 || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
    $CFG->wwwroot = $protocol . $_SERVER['HTTP_HOST'];
} else {
    $CFG->wwwroot = 'http://localhost:8080';
}
```

---

## 3. Modelo de Datos y Tablas Personalizadas

Además de las tablas canónicas de Moodle (`mdl_user`, `mdl_course`, `mdl_enrol`, `mdl_user_enrolments`, `mdl_role_assignments`), se crearon tablas optimizadas para la gestión ágil del ecosistema:

### 3.1. `mdl_iinicia_solicitudes` (Mesa de Control de Aspirantes)
Almacena el registro previo de usuarios antes de ser admitidos formalmente en el ciclo escolar.

| Campo | Tipo | Nulo | Descripción |
| :--- | :--- | :---: | :--- |
| `id` | BIGINT(10) PK | NO | Identificador único autoincremental |
| `fullname` | VARCHAR(255) | NO | Nombre completo del solicitante |
| `email` | VARCHAR(100) | NO | Correo electrónico único |
| `password` | VARCHAR(255) | NO | Contraseña cifrada con hash |
| `tipo_registro` | VARCHAR(50) | NO | Rol solicitado: `aspirante`, `maestro`, `coordinador` |
| `documento_url`| VARCHAR(255) | SÍ | Ruta relativa de la identificación/INE subida |
| `status` | VARCHAR(20) | NO | Estado: `pendiente`, `aprobado`, `rechazado` |
| `created_at` | BIGINT(10) | NO | Timestamp UNIX de creación |

### 3.2. `mdl_iinicia_tareas` (Asignaciones y Entregas)
Almacena las actividades académicas publicadas por los docentes.

| Campo | Tipo | Nulo | Descripción |
| :--- | :--- | :---: | :--- |
| `id` | BIGINT(10) PK | NO | Identificador único de la tarea |
| `courseid` | BIGINT(10) FK | NO | ID de la materia (`mdl_course.id`) |
| `userid` | BIGINT(10) FK | NO | ID del profesor que creó la tarea |
| `title` | VARCHAR(255) | NO | Título de la asignación |
| `description` | TEXT | SÍ | Instrucciones detalladas de la tarea |
| `duedate` | BIGINT(10) | NO | Fecha y hora límite en timestamp UNIX |
| `maxpoints` | INT(5) | NO | Calificación máxima posible (ej. 100) |
| `attachment_url`| VARCHAR(255)| SÍ | Archivo de referencia o rúbrica adjunta |
| `created_at` | BIGINT(10) | NO | Fecha de publicación |

### 3.3. `mdl_iinicia_entregas` (Entregas de los Estudiantes)
Almacena las respuestas, archivos y calificaciones de los alumnos.

| Campo | Tipo | Nulo | Descripción |
| :--- | :--- | :---: | :--- |
| `id` | BIGINT(10) PK | NO | Identificador de la entrega |
| `taskid` | BIGINT(10) FK | NO | ID de la tarea (`mdl_iinicia_tareas.id`) |
| `userid` | BIGINT(10) FK | NO | ID del alumno que entrega |
| `submission_text`| TEXT | SÍ | Texto, resumen o enlace de la entrega |
| `file_url` | VARCHAR(255) | SÍ | Ruta del archivo adjunto subido |
| `status` | VARCHAR(20) | NO | `entregado`, `calificado`, `tardio` |
| `grade` | DECIMAL(5,2) | SÍ | Calificación asignada por el profesor |
| `feedback` | TEXT | SÍ | Comentarios u observaciones del docente |
| `submitted_at`| BIGINT(10) | NO | Timestamp UNIX de la entrega |
| `graded_at` | BIGINT(10) | SÍ | Timestamp UNIX de la calificación |

### 3.4. Tablas del Módulo de Evaluaciones y Exámenes
* **`mdl_iinicia_examenes`:** Contiene `id`, `courseid`, `teacherid`, `title`, `instructions`, `time_limit` (minutos), `total_points`, `duedate`, `created_at`.
* **`mdl_iinicia_preguntas`:** Contiene `id`, `examid`, `type` (`opcion_multiple` o `abierta`), `question_text`, `options_json` (arreglo JSON de alternativas), `correct_option` (índice 0-based), `points`.
* **`mdl_iinicia_intentos_examen`:** Contiene `id`, `examid`, `userid`, `score_auto`, `score_manual`, `total_score`, `answers_json`, `status` (`completado`, `pendiente_revision`), `submitted_at`.

---

## 4. Especificación Completa de los Endpoints de la API REST

Todos los endpoints residen en `/api/*.php`.  
**Formato de Respuesta Estándar:**
```json
{
  "success": true,
  "message": "Operación exitosa.",
  "data": { ... },
  "timestamp": 1764147000
}
```

---

### 4.1. `POST /api/auth.php` (Autenticación e Inicio de Sesión)

Permite verificar credenciales y generar un token Bearer firmado.

* **Parámetros (JSON o Form Data):**
  - `action`: `"login"` (opcional, por defecto es login)
  - `email`: Correo institucional o nombre de usuario
  - `password`: Contraseña en texto claro
* **Respuesta de Éxito (HTTP 200):**
  ```json
  {
    "success": true,
    "message": "Inicio de sesión exitoso.",
    "data": {
      "token": "eyJ1aWQiOjMsImVtYWlsIjoiZXN0dWRpYW50ZUBpaW5pY2lhLm9yZyIsImV4cCI6MTc2Njc0MDAwMH0=.a8f9c7e...",
      "user": {
        "id": 3,
        "username": "estudiante",
        "fullname": "Erik Sánchez Mendoza",
        "email": "estudiante@iinicia.org",
        "role": "alumno"
      }
    }
  }
  ```
* **Errores Comunes:**
  - `401 Unauthorized`: Contraseña o correo incorrectos.
  - `403 Forbidden`: La cuenta está en estado `pendiente` de aprobación por el Administrador.

---

### 4.2. `POST /api/auth.php?action=register` (Registro de Nuevos Aspirantes)

Permite enviar una solicitud de nuevo ingreso con comprobante de identidad.

* **Parámetros (Multipart Form Data):**
  - `fullname`: Nombre completo del aspirante
  - `email`: Correo electrónico
  - `password`: Contraseña deseada (mínimo 6 caracteres)
  - `tipo_registro`: `"aspirante"`, `"maestro"` o `"coordinador"`
  - `documento`: Archivo binario (PNG, JPG o PDF)
* **Respuesta de Éxito (HTTP 201):**
  ```json
  {
    "success": true,
    "message": "Solicitud de registro enviada con éxito. En espera de aprobación por Control Escolar.",
    "data": {
      "solicitud_id": 14,
      "status": "pendiente"
    }
  }
  ```

---

### 4.3. `GET /api/cursos.php` (Catálogo y Mis Clases)

Retorna únicamente las materias a las que el usuario autenticado tiene acceso formal.

* **Cabecera requerida:** `Authorization: Bearer <token>`
* **Respuesta para Alumno (HTTP 200):**
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 4,
        "fullname": "Seguridad Informática y Criptografía",
        "shortname": "2026-1 INF-505",
        "summary": "Protocolos criptográficos modernos y seguridad perimetral.",
        "image_url": "http://192.168.82.230:8080/api/image.php?courseid=4",
        "teacher": {
          "id": 4,
          "name": "Dr. Roberto Méndez",
          "email": "profesor@iinicia.org"
        },
        "stats": {
          "total_tareas": 2,
          "tareas_pendientes": 1,
          "examenes_activos": 1
        }
      }
    ]
  }
  ```

---

### 4.4. `GET /api/image.php?courseid={id}` (Streaming Público de Portadas)

Resuelve la restricción de cookies de Moodle para bibliotecas de Android como **Glide**, **Picasso** o **Coil**.

* **Parámetros:** `courseid` (Entero)
* **Salida:** Flujo binario de imagen (`Content-Type: image/jpeg` o `image/png`) con cabecera de control de caché (`Cache-Control: public, max-age=86400`).
* **Comportamiento:** Si el curso no tiene una portada cargada en Moodle, el script genera dinámicamente una imagen SVG con un gradiente moderno y el nombre de la materia centrado.

---

### 4.5. `GET /api/tareas.php?courseid={id}` (Lista de Asignaciones)

* **Cabecera requerida:** `Authorization: Bearer <token>`
* **Comportamiento:**
  - Si el solicitante es **Docente**: Regresa todas las tareas creadas por él, junto con la lista de alumnos que ya entregaron y quiénes faltan.
  - Si el solicitante es **Alumno**: Regresa las tareas de la materia indicando el estado de entrega (`entregado` o `pendiente`) y la calificación obtenida si ya fue revisada.

### 4.6. `POST /api/tareas.php` (Creación y Entrega de Tareas)

* **Para el Maestro (Crear tarea):**
  - Payload: `{ "action": "create", "courseid": 4, "title": "Lab 1", "description": "...", "duedate": 1764720000, "maxpoints": 100 }`
* **Para el Alumno (Subir entrega):**
  - Payload: `{ "action": "submit", "taskid": 12, "submission_text": "Repositorio: https://...", "file": <binary> }`

---

### 4.7. `GET /api/examenes.php?courseid={id}` y `POST /api/examenes.php` (Motor de Evaluaciones)

* **Listar exámenes:** `GET /api/examenes.php?courseid=4`
* **Resolver examen:** `POST /api/examenes.php` con `{ "action": "submit_attempt", "examid": 5, "answers": { "1": 0, "2": "Explicación del alumno..." } }`
* **Auto-Calificación:** La API calcula en el mismo turno los puntos de los reactivos cerrados e inserta el resultado preliminar en `mdl_iinicia_intentos_examen`.

---

### 4.8. `GET /api/admin.php?type=stats` (Telemetría de la Mesa de Control)

* **Cabecera requerida:** `Authorization: Bearer <token>` (Debe pertenecer a un usuario con rol de Administrador).
* **Respuesta (HTTP 200):**
  ```json
  {
    "success": true,
    "data": {
      "materias_activas": 8,
      "alumnos_registrados": 245,
      "plantilla_docente": 18,
      "solicitudes_pendientes": 5,
      "solicitudes_recientes": [
        {
          "id": 14,
          "fullname": "Carlos Ruiz Gómez",
          "email": "cruiz@gmail.com",
          "tipo": "aspirante",
          "documento_url": "/uploads/documents/ine_14.pdf",
          "created_at": 1764146000
        }
      ]
    }
  }
  ```

---

## 5. Pruebas Automatizadas de la API (`test_api_endpoints.php`)

El sistema incluye una suite de pruebas de regresión que valida los 10 casos de uso críticos ejecutando:
```bash
php test_api_endpoints.php
```
**Resultados Validados:**
1. ✅ Autenticación de Administrador (HTTP 200 + Bearer Token)
2. ✅ Autenticación de Docente (HTTP 200 + Bearer Token)
3. ✅ Autenticación de Estudiante (HTTP 200 + Bearer Token)
4. ✅ Catálogo filtrado de Cursos por Rol (HTTP 200)
5. ✅ Consulta de Tareas y Agenda (HTTP 200)
6. ✅ Consulta y envío de Exámenes (HTTP 200)
7. ✅ Telemetría de Administración (HTTP 200)
8. ✅ Streaming de Portadas (`/api/image.php`, HTTP 200)
9. ✅ Rechazo de contraseñas inválidas (HTTP 401)
10. ✅ Rechazo de peticiones sin Token Bearer (HTTP 401)

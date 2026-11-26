# Programación Literaria del Ecosistema Educativo IINICIA
**Autor:** Equipo de Desarrollo IINICIA  
**Versión del Sistema:** 2.5 Multiplataforma (Web & Android)  
**Propósito:** Explicar el funcionamiento, lógica interna, decisiones de diseño y flujo de datos del sistema completo, escrito en prosa pedagógica accesible para cualquier lector sin conocimientos técnicos previos, combinando narrativa conceptual y lógica de ingeniería.

---

## Prólogo: La Filosofía de la Programación Literaria

> *"En lugar de escribir código para decirle a la computadora qué hacer, escribamos una obra literaria para explicarle a los seres humanos qué queremos que la computadora haga."* — Donald Knuth.

Este documento no es un simple manual de usuario ni un volcado frío de código. Es la **historia completa y viva** de cómo se concibió, cómo piensa y cómo opera el sistema **IINICIA**. 

Al terminar de leer este texto, cualquier persona —sea un docente evaluador, un estudiante, un directivo escolar o un programador junior— comprenderá con total nitidez cómo viaja un dato desde que un alumno toca la pantalla de su teléfono hasta que se almacena en el disco duro del servidor universitario.

---

## Capítulo 1: La Gran Metáfora — ¿Qué es el Sistema IINICIA?

Para entender este sistema sin enredarse en términos complicados, imaginemos una **Gran Universidad Digital con un Campus Físico y una Sucursal Móvil de Bolsillo**.

En toda universidad real existen tres elementos indispensables:
1. **El Archivo Central y la Secretaría Académica (La Base de Datos MariaDB):** Es el edificio acorazado donde están los expedientes en papel de todos los alumnos, las actas de calificaciones con sellos oficiales y la lista de quién está inscrito en cada salón. Nadie entra aquí sin autorización.
2. **El Edificio de Aulas y Tableros de Avisos (La Plataforma Web Moodle):** Es donde los alumnos y maestros se sientan frente a su computadora, revisan sus horarios, ven las materias en pizarrones grandes y consultan sus gráficas de rendimiento.
3. **El Mensajero Oficial de Confianza (La API REST):** Es un asistente veloz que viaja constantemente entre la Secretaría Académica y el teléfono de los estudiantes. Cuando un alumno abre la app en su teléfono en la parada del autobús, no descarga todo el archivo de la universidad; simplemente le pregunta al mensajero: *"¿Tengo tareas para hoy?"*. El mensajero corre al archivo central, revisa el expediente, anota la respuesta en una tarjeta limpia (formato JSON) y se la entrega al teléfono.
4. **La Credencial Inteligente (El Token Bearer):** Para que el mensajero no le dé las calificaciones de Pedro a Juan, cada vez que alguien inicia sesión se le entrega una tarjeta digital sellada con una firma criptográfica secreta. Cada pregunta que el teléfono le haga al mensajero debe ir acompañada de esta credencial; si el sello no coincide, el mensajero no contesta.

---

## Capítulo 2: Los Personajes de la Historia (Control de Acceso Basado en Roles - RBAC)

En la vida real, un alumno no puede ponerse a calificar exámenes, y un conserje no puede expulsar maestros. El sistema implementa una estricta jerarquía de 4 roles:

```mermaid
flowchart TD
    A["Aspirante / Nuevo Usuario"] -->|"Sube identificación y solicita ingreso"| ADM["Administrador General"]
    ADM -->|"Aprueba credenciales y documentación"| ALU["Alumno / Estudiante"]
    ADM -->|"Asigna materias y contratos"| DOC["Docente / Maestro"]
    ADM -->|"Supervisa facultades y carreras"| CRD["Coordinador Académico"]
    
    DOC -->|"Publica tareas y exámenes"| CLA["Aula Virtual de la Materia"]
    ALU -->|"Entrega actividades y contesta exámenes"| CLA
    DOC -->|"Evalúa y retroalimenta"| ALU
```

### 1. El Aspirante (El que toca la puerta)
Cualquier persona puede descargar la app o entrar a la web y pedir una cuenta. Sin embargo, **no entra al salón de inmediato**. El sistema le pide su nombre, correo, contraseña deseada y una foto de su identificación oficial (INE o credencial escolar).
* *Lógica interna:* El sistema guarda sus datos en una lista de espera (`mdl_iinicia_solicitudes`) con el estado `pendiente`. Si intenta iniciar sesión, la puerta permanece cerrada con un mensaje cortés: *"Tu cuenta está en proceso de validación por control escolar"*.

### 2. El Alumno (El protagonista del aprendizaje)
Una vez aceptado, el alumno accede a una experiencia diseñada para evitar distracciones:
* Solo ve las clases donde el profesor lo matriculó.
* Cuenta con una **Agenda Inteligente**: una tarjeta que le avisa únicamente de las tareas que vencen pronto y que aún no ha entregado.
* Dispone de un **Centro de Analíticas**: un velocímetro circular y barras comparativas que le dicen: *"Llevas el 80% de tus materias al corriente, has entregado 8 de 10 tareas"*.

### 3. El Maestro (El guía del aula)
El profesor no tiene que lidiar con la administración global de la escuela; su mundo son sus materias asignadas:
* Puede crear asignaciones indicando título, fecha límite de entrega, instrucciones y puntos máximos (ej. 100 pts).
* Diseña **Exámenes Híbridos**: puede combinar reactivos de opción múltiple (donde la computadora califica automáticamente en cuanto el alumno termina) con preguntas abiertas de ensayo (donde el profesor lee la respuesta y asigna los puntos manualmente con una retroalimentación personalizada).
* Puede expulsar o matricular alumnos en su clase con un solo clic.

### 4. El Administrador (El Rector Digital)
Es la autoridad máxima. Su pantalla principal es un **Centro de Comando y Telemetría**:
* Ve 4 indicadores en tiempo real: cuántas materias están activas hoy, cuántos alumnos hay registrados, cuántos maestros componen la plantilla y cuántas solicitudes de registro hay esperando en la bandeja de entrada.
* Es el único con el poder de revisar las identificaciones (INE) subidas por los aspirantes, darles el visto bueno con el botón *"Aprobar"* o rechazarlas si los documentos son ilegibles.

---

## Capítulo 3: La Anatomía Técnica del Sistema

¿Cómo conviven tecnologías tan distintas como PHP, MySQL/MariaDB, Android (Kotlin/Java) y Docker en una sola sinfonía?

```
+-----------------------------------------------------------------------+
|                        DISPOSITIVOS CLIENTE                           |
|   [ Navegador Web Moderno ]                [ Teléfono Android ]       |
+-----------------------------------------------------------------------+
             |                                          |
             | Petición Web Normal                      | Petición REST JSON
             | (HTML + Bootstrap/Tailwind)             | (HTTP GET/POST + Token)
             v                                          v
+-----------------------------------------------------------------------+
|                     SERVIDOR WEB (APACHE / PHP 8)                     |
|                                                                       |
|   /my/index.php          /course/view.php         /api/*.php          |
|   (Vistas Web)           (Gestor de Clase)        (Capa RESTful)      |
|         \                       |                      /              |
|          +----------------------+---------------------+               |
|                                 |                                     |
|                       NÚCLEO MOODLE ($DB)                             |
+-----------------------------------------------------------------------+
                                  |
                                  v
+-----------------------------------------------------------------------+
|               BASE DE DATOS RELACIONAL (MARIADB 10.x)                 |
|   mdl_user         mdl_course       mdl_enrol       mdl_iinicia_*     |
+-----------------------------------------------------------------------+
```

### El Secreto del "Doble Rostro" de Moodle
Moodle fue inventado hace más de 20 años como un sistema pensado para páginas web pesadas. Sin embargo, en IINICIA le dimos un **doble rostro**:

1. **El Rostro Humano (La Web):**
   Archivos como `my_index_new.php` toman el control visual del sistema. Leen la sesión del usuario y pintan una interfaz moderna, oscura y profesional, con tarjetas flotantes, modales animados y tipografía legible, ocultando toda la complejidad antigua de Moodle.
   
2. **El Rostro de Datos Puros (La API REST):**
   Archivos dentro de la carpeta `/api/` (como `auth.php`, `cursos.php`, `tareas.php`). Estos archivos ejecutan al inicio la instrucción mágica:
   ```php
   define('AJAX_SCRIPT', true);
   require_once('/var/www/html/config.php');
   ```
   Esta simple instrucción le dice a Moodle: *"Cárgame toda la base de datos y tus reglas de negocio, pero por favor NO dibujes ningún botón ni cabecera; voy a hablar exclusivamente en lenguaje JSON"*.

---

## Capítulo 4: El Viaje de una Tarea (Lógica Paso a Paso)

Para ilustrar la sincronización en tiempo real, sigamos el viaje de una tarea escolar desde que nace hasta que se califica:

```mermaid
sequenceDiagram
    autonumber
    actor Prof as Profesor (Web)
    participant API as API REST (/api/tareas.php)
    participant DB as Base de Datos (MariaDB)
    actor Alum as Alumno (App Android)

    Prof->>API: 1. Crea "Parcial 3: Ensayo de Criptografía" (Fecha límite: 3 Dic)
    API->>DB: 2. Inserta registro en mdl_iinicia_tareas (courseid=4)
    Note over DB: La tarea ya existe oficialmente

    Alum->>API: 3. Abre app: GET /api/tareas.php?courseid=4 (Bearer Token)
    API->>DB: 4. Consulta tareas no entregadas del alumno
    DB-->>API: 5. Retorna lista de pendientes
    API-->>Alum: 6. JSON con la tarea nueva en la pantalla del celular

    Alum->>API: 7. Sube su archivo PDF: POST /api/tareas.php (action=submit)
    API->>DB: 8. Guarda entrega en mdl_iinicia_entregas (status='entregado')
    
    Prof->>API: 9. Abre el aula en su laptop y revisa entregas
    API->>DB: 10. Consulta entregas del grupo
    DB-->>Prof: 11. Muestra el archivo del alumno
    Prof->>API: 12. Asigna calificación: 95/100 y comentario "Excelente trabajo"
    API->>DB: 13. Actualiza registro con nota y feedback
    
    Alum->>API: 14. La app notifica: "Tu tarea ha sido calificada: 95 pts"
```

1. **Nacimiento de la tarea:** El profesor, en su laptop, llena el formulario: título, descripción, fecha de entrega y puntos máximos. Al pulsar *"Crear y Asignar Tarea"*, el sistema guarda el registro en la tabla `mdl_iinicia_tareas` vinculada al ID único del curso.
2. **Distribución invisible:** En ese mismo segundo, no es necesario mandar correos ni sincronizaciones manuales. La tarea ya vive en el corazón del servidor.
3. **Consulta móvil:** Cuando el alumno abre su celular en cualquier parte del mundo conectado a la red, su aplicación hace una llamada silenciosa: `GET /api/tareas.php`.
4. **Filtro inteligente de identidad:** El servidor recibe la petición, lee la credencial digital (Token) del alumno y razona:
   - *"El alumno que me pregunta es Erik (ID 3)."*
   - *"Erik está inscrito en Seguridad Informática."*
   - *"Seguridad Informática tiene una nueva tarea."*
   - *"¿Erik ya entregó esta tarea? No."*
   - **Resultado:** Se le envía al celular para que aparezca en su lista de tareas pendientes.
5. **Entrega y Calificación:** Erik sube su archivo o redacta su entrega desde su teléfono. El profesor en la computadora abre la materia, lee el documento, le pone `95/100` y le escribe *"Excelente análisis"*. En el instante en que el profesor da clic en guardar, la app de Erik ya muestra su calificación actualizada.

---

## Capítulo 5: La Magia de los Exámenes Auto-Calificables

Uno de los mayores logros del sistema es su motor de evaluaciones híbridas:

* **Preguntas de Opción Múltiple (Inteligencia Automática):**  
  El profesor redacta una pregunta: *¿Qué algoritmo de cifrado es asimétrico?*, añade opciones (A: AES, B: RSA, C: DES) y marca en el sistema que la opción B es la correcta asignándole 50 puntos.  
  Cuando el alumno contesta el examen desde su teléfono o computadora y presiona *"Finalizar Evaluación"*, el algoritmo compara las respuestas en una fracción de segundo:
  $$\text{Calificación} = \sum (\text{Reactivos Correctos} \times \text{Puntos Asignados})$$
  El alumno no tiene que esperar días; su calificación aparece en pantalla de forma instantánea.

* **Preguntas Abiertas (Revisión Docente):**  
  Si el examen contiene preguntas reflexivas (*"Explique con sus palabras qué es una API"*), el motor califica automáticamente la parte cerrada y marca la prueba en estado `pendiente_revision`. El docente recibe una alerta para leer el texto y asignar los puntos restantes.

---

## Capítulo 6: La Seguridad — ¿Cómo se Protege la Información?

Para garantizar que nadie pueda hacer trampa ni alterar registros, se implementaron cuatro barreras de defensa:

### 1. El Saludo Secreto (Criptografía HMAC-SHA256)
En lugar de mandar la contraseña del usuario en cada clic (lo cual sería peligrosísimo si alguien intercepta la red), el sistema usa **Tokens Bearer firmados**:
* Cuando el usuario escribe su contraseña correctamente, el servidor toma el ID del usuario, la hora exacta y una palabra secreta que solo el servidor conoce (`secret_salt`).
* Mezcla todo con una licuadora matemática llamada **SHA-256** y produce una firma digital única e infalsificable:
  $$\text{Firma} = \text{HMAC-SHA256}(\text{DatosUsuario}, \text{SecretoServidor})$$
* Si un estudiante malintencionado intenta alterar su token para fingir que es el Administrador, la firma digital matemática se rompe, el servidor detecta el fraude y rechaza la conexión con un código `401 Unauthorized`.

### 2. Aislamiento de Habitaciones (Políticas de Matriculación)
Un estudiante jamás puede ver los contenidos de un salón al que no pertenece. Antes de entregar cualquier información, el código ejecuta:
```php
$enrolled = is_enrolled(context_course::instance($courseid), $USER->id);
if (!$enrolled && !is_siteadmin()) {
    api_error('No tienes permiso para acceder a este curso.', 403);
}
```
Esto garantiza privacidad total entre grupos y materias.

### 3. Autenticación en Dos Pasos (2FA con Google Authenticator)
Para cuentas de alto privilegio (Maestros y Administradores), el sistema soporta códigos dinámicos de 6 dígitos basados en tiempo (**TOTP**). Aunque un atacante adivine la contraseña, no puede entrar sin el código cambiante que genera el celular físico del usuario cada 30 segundos.

---

## Epílogo: El Valor del Proyecto

El sistema IINICIA no es un proyecto de juguete. Es una arquitectura **escalable, robusta y moderna** que toma lo mejor de dos mundos:
1. La estabilidad y madurez académica de **Moodle**.
2. La frescura, agilidad y estética visual de las **Aplicaciones Móviles Nativas y APIs REST contemporáneas**.

Cualquier institución educativa puede tomar este núcleo tecnológico para transformar su gestión escolar en una experiencia digital de primer nivel.

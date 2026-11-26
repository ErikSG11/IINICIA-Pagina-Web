<?php
/**
 * =========================================================================================
 * 📘 PROGRAMACIÓN LITERARIA: DISTRIBUIDOR PÚBLICO DE PORTADAS MULTIMEDIA
 * Archivo: api/image.php
 * Ecosistema: IINICIA Moodle (Web & Android)
 * =========================================================================================
 *
 * 🎯 LA METÁFORA DEL MUNDO REAL: "El Escaparate de Libros de la Biblioteca"
 * En una biblioteca universitaria normal, los libros están dentro de un almacén custodiado,
 * pero las portadas de los libros están expuestas en un escaparate de cristal transparente
 * en la calle para que cualquiera pueda verlas sin necesidad de presentar su credencial.
 *
 * ⚠️ EL PROBLEMA TÉCNICO RESUELTO:
 * Por defecto, Moodle protege todas las imágenes de los cursos a través de su script
 * interno (/pluginfile.php). Si un teléfono móvil intenta cargar una portada usando
 * librerías estándar como Glide, Picasso o Coil, Moodle detecta que el teléfono no tiene
 * una "cookie de sesión" en el navegador y le responde con una redirección HTTP 303
 * a la pantalla de login, haciendo que las imágenes aparezcan rotas o en blanco en Android.
 *
 * 💡 LA SOLUCIÓN DE ESTE ARCHIVO:
 * 1. Recibe el ID de la materia por parámetro GET (?course_id=4).
 * 2. Busca directamente en el almacén de archivos de Moodle si el profesor subió una portada.
 * 3. Si existe, la transmite en crudo (bytes binarios) con cabeceras HTTP de caché (86400 segundos = 24 hrs).
 * 4. Si el profesor no subió ninguna portada, genera EN VIVO una imagen vectorial (SVG)
 *    con un gradiente moderno y el nombre de la materia centrado.
 * =========================================================================================
 */
require_once(__DIR__ . '/api_helper.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/classes/list_element.php');
require_once($CFG->libdir . '/filelib.php');

// 1. Obtener y sanitizar el ID del curso solicitado
$course_id = clean_param($_GET['course_id'] ?? ($_GET['id'] ?? 0), PARAM_INT);
if ($course_id < 2) {
    http_response_code(404);
    exit('Curso no especificado o inválido.');
}

// 2. Verificar que el curso exista en la base de datos
$course = $DB->get_record('course', ['id' => $course_id]);
if (!$course) {
    http_response_code(404);
    exit('Curso no encontrado.');
}

// 3. Intentar extraer la imagen de portada oficial del curso
try {
    $courseobj = new core_course_list_element($course);
    $found_file = null;
    foreach ($courseobj->get_course_overviewfiles() as $file) {
        if ($file->is_valid_image()) {
            $found_file = $file;
            break;
        }
    }

    if ($found_file) {
        // Transmitir la imagen original directamente al teléfono móvil
        send_stored_file($found_file, 86400, 0, false);
        exit;
    }
} catch (\Throwable $e) {
    // Si ocurre algún fallo de lectura, continuamos hacia el generador automático de respaldo
}

// 4. PLAN DE RESPALDO: Generación automática de portada vectorial (SVG)
// Si la materia no tiene foto, fabricamos una tarjeta visual moderna con un color distintivo
$palette = ['#4f46e5', '#0284c7', '#0d9488', '#16a34a', '#d97706', '#dc2626', '#9333ea'];
$color = $palette[$course->id % count($palette)];
$title = htmlspecialchars($course->shortname ?: $course->fullname);

header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=86400');
echo <<<SVG
<svg width="800" height="400" viewBox="0 0 800 400" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <linearGradient id="grad" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" style="stop-color:{$color};stop-opacity:1" />
      <stop offset="100%" style="stop-color:#0f172a;stop-opacity:1" />
    </linearGradient>
  </defs>
  <rect width="800" height="400" fill="url(#grad)" />
  <circle cx="700" cy="80" r="140" fill="white" fill-opacity="0.05" />
  <circle cx="100" cy="350" r="180" fill="white" fill-opacity="0.04" />
  <text x="60" y="210" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif" font-size="44" font-weight="bold" fill="#ffffff">{$title}</text>
  <text x="60" y="255" font-family="-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif" font-size="20" fill="#94a3b8">Portal IINICIA • Período 2026-1</text>
</svg>
SVG;
exit;

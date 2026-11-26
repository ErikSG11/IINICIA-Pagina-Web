<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

require_once('../config.php');
require_once('lib.php');
require_once($CFG->libdir . '/enrollib.php');

$id = optional_param('id', 0, PARAM_INT);
$categoryid = optional_param('category', 0, PARAM_INT);

// Si se recibe un ID de curso existente, redirigir directamente a la interfaz moderna de gestión
if (!empty($id)) {
    redirect(new moodle_url('/course/view.php', ['id' => $id]));
    exit;
}

require_login();

// Obtener categoría de destino
$category = null;
if (!empty($categoryid)) {
    $category = $DB->get_record('course_categories', ['id' => $categoryid]);
}
if (!$category) {
    $category = core_course_category::get_default();
}
if (!$category) {
    $category = $DB->get_record('course_categories', ['id' => 1]);
}

$catcontext = context_coursecat::instance($category->id);
require_capability('moodle/course:create', $catcontext);

$PAGE->set_context($catcontext);
$PAGE->set_url('/course/edit.php', ['category' => $category->id]);
$PAGE->set_pagelayout('standard');
$PAGE->set_title('Crear Nueva Clase');
$PAGE->set_heading('Crear Nueva Clase');
$PAGE->add_body_class('iinicia-custom-course-create');

$error_msg = '';

// Procesar formulario de creación de clase
if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey()) {
    $fullname = trim(clean_text($_POST['iinicia_fullname'] ?? '', PARAM_TEXT));
    $shortname = trim(clean_param($_POST['iinicia_shortname'] ?? '', PARAM_TEXT));
    $summary = trim(clean_text($_POST['iinicia_summary'] ?? '', PARAM_RAW));
    $teacher_id = optional_param('iinicia_teacher_id', 0, PARAM_INT);
    $student_ids = optional_param_array('iinicia_student_ids', [], PARAM_INT);

    if (empty($fullname) || empty($shortname)) {
        $error_msg = 'Por favor completa el nombre de la materia y el código o clave.';
    } else if ($DB->record_exists('course', ['shortname' => $shortname])) {
        $error_msg = 'El código o clave "' . s($shortname) . '" ya está en uso por otra materia. Elige uno diferente.';
    } else {
        // 1. Crear el curso en Moodle
        $cdata = new stdClass();
        $cdata->fullname = $fullname;
        $cdata->shortname = $shortname;
        $cdata->summary = $summary;
        $cdata->summaryformat = FORMAT_HTML;
        $cdata->category = $category->id;
        $cdata->format = 'topics';
        $cdata->numsections = 4;
        $cdata->startdate = time();
        $cdata->visible = 1;

        $newcourse = create_course($cdata);
        $coursecontext = context_course::instance($newcourse->id);

        // 2. Guardar portada si se subió
        if (!empty($_FILES['iinicia_image']['tmp_name']) && is_uploaded_file($_FILES['iinicia_image']['tmp_name'])) {
            $fs = get_file_storage();
            $filerecord = [
                'contextid' => $coursecontext->id,
                'component' => 'course',
                'filearea' => 'overviewfiles',
                'itemid' => 0,
                'filepath' => '/',
                'filename' => clean_param($_FILES['iinicia_image']['name'], PARAM_FILE)
            ];
            $fs->create_file_from_pathname($filerecord, $_FILES['iinicia_image']['tmp_name']);
        }

        // 3. Configurar plugin de matriculación manual
        $manual = enrol_get_plugin('manual');
        $instances = enrol_get_instances($newcourse->id, true);
        $manual_instance = null;
        foreach ($instances as $inst) {
            if ($inst->enrol === 'manual') {
                $manual_instance = $inst;
                break;
            }
        }
        if (!$manual_instance) {
            $instanceid = $manual->add_default_instance($newcourse);
            $manual_instance = $DB->get_record('enrol', ['id' => $instanceid]);
        }

        // 4. Asignar profesor titular si se seleccionó (roleid 3 = editingteacher)
        if ($teacher_id > 0) {
            $manual->enrol_user($manual_instance, $teacher_id, 3);
        }

        // 5. Inscribir alumnos si se seleccionaron (roleid 5 = student)
        if (!empty($student_ids)) {
            foreach ($student_ids as $sid) {
                if ($sid > 0) {
                    $manual->enrol_user($manual_instance, $sid, 5);
                }
            }
        }

        // Replicar en Supabase Cloud
        if (file_exists($CFG->dirroot . '/iinicia_supabase.php')) {
            require_once($CFG->dirroot . '/iinicia_supabase.php');
        } else if (file_exists('/var/www/html/iinicia_supabase.php')) {
            require_once('/var/www/html/iinicia_supabase.php');
        }
        if (function_exists('iinicia_supabase_sync_course')) {
            iinicia_supabase_sync_course($newcourse, $teacher_id);
        }

        // Redirigir a la vista de gestión de la nueva materia con mensaje de éxito
        redirect(new moodle_url('/course/view.php', ['id' => $newcourse->id]), '¡La materia "' . $newcourse->fullname . '" ha sido creada con éxito!', null, \core\output\notification::NOTIFY_SUCCESS);
        exit;
    }
}

// Consultar profesores disponibles (exclusivamente con rol de profesor/maestro)
$available_teachers = $DB->get_records_sql("
    SELECT DISTINCT u.id, u.firstname, u.lastname, u.email
    FROM {user} u
    WHERE u.deleted = 0 
      AND u.suspended = 0 
      AND u.id > 2
      AND (
          u.id IN (
              SELECT ra.userid 
              FROM {role_assignments} ra 
              JOIN {role} r ON r.id = ra.roleid 
              WHERE r.shortname IN ('editingteacher', 'teacher', 'coursecreator')
          )
          OR u.email IN (
              SELECT s.email 
              FROM {iinicia_solicitudes} s 
              WHERE s.requested_role = 'maestro' AND s.status = 'aprobado'
          )
      )
    ORDER BY u.firstname ASC, u.lastname ASC
");

// Consultar alumnos disponibles (exclusivamente alumnos, sin profesores ni admins)
$available_students = $DB->get_records_sql("
    SELECT DISTINCT u.id, u.firstname, u.lastname, u.email
    FROM {user} u
    WHERE u.deleted = 0 
      AND u.suspended = 0 
      AND u.id > 2
      AND u.id NOT IN (
          SELECT ra.userid 
          FROM {role_assignments} ra 
          JOIN {role} r ON r.id = ra.roleid 
          WHERE r.shortname IN ('editingteacher', 'teacher', 'coursecreator', 'manager')
      )
      AND u.email NOT IN (
          SELECT s.email 
          FROM {iinicia_solicitudes} s 
          WHERE s.requested_role IN ('maestro', 'admin') AND s.status = 'aprobado'
      )
    ORDER BY u.firstname ASC, u.lastname ASC
");

echo $OUTPUT->header();
?>

<div class="container-fluid px-3 px-md-4 py-4" style="max-width: 1200px; margin: 0 auto;">

    <!-- ENCABEZADO SUPERIOR -->
    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
        <div>
            <a href="/course/management.php" class="btn btn-sm btn-light border fw-semibold d-inline-flex align-items-center gap-2 mb-2 text-secondary px-3 py-1.5 rounded-3" style="font-size: 0.85rem;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                <span>Volver a Clases</span>
            </a>
            <h2 class="fw-bold mb-1" style="color: #0f172a; letter-spacing: -0.02em;">Crear Nueva Clase</h2>
            <p class="text-muted mb-0" style="font-size: 0.95rem;">Configura los datos básicos, portada, profesor titular y asigna alumnos inscritos.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge px-3 py-2 rounded-pill fw-semibold" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.825rem;">
                NUEVA MATERIA
            </span>
        </div>
    </div>

    <?php if (!empty($error_msg)): ?>
        <div class="alert alert-danger rounded-4 border-0 shadow-sm d-flex align-items-center gap-3 p-3 mb-4" style="background-color: #fef2f2; color: #991b1b;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <div class="fw-semibold"><?php echo s($error_msg); ?></div>
        </div>
    <?php endif; ?>

    <form method="post" action="/course/edit.php<?php echo !empty($categoryid) ? '?category=' . $categoryid : ''; ?>" enctype="multipart/form-data">
        <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">

        <!-- FILA 1: DATOS GENERALES + PORTADA -->
        <div class="row g-4 mb-4">
            
            <!-- TARJETA: DATOS GENERALES -->
            <div class="col-lg-7">
                <div class="iinicia-admin-card p-4 rounded-4 h-100" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><line x1="9" y1="22" x2="9" y2="22.01"></line></svg>
                        <h5 class="fw-bold mb-0" style="color: #0f172a;">Datos Generales</h5>
                    </div>

                    <div class="mb-3">
                        <label class="form-label text-uppercase fw-bold text-muted small" style="letter-spacing: 0.05em; font-size: 0.75rem;">Nombre del Curso / Materia</label>
                        <input type="text" name="iinicia_fullname" class="form-control" placeholder="ej. Arquitectura de Software y Cloud Computing" value="<?php echo isset($_POST['iinicia_fullname']) ? s($_POST['iinicia_fullname']) : ''; ?>" required style="border: 1px solid #cbd5e1; border-radius: 0.65rem; padding: 0.65rem 0.9rem; font-size: 0.95rem; color: #0f172a;">
                        <div class="form-text small text-muted">El nombre oficial de la materia para alumnos y profesores.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label text-uppercase fw-bold text-muted small" style="letter-spacing: 0.05em; font-size: 0.75rem;">Código o Clave del Curso</label>
                        <input type="text" name="iinicia_shortname" class="form-control" placeholder="ej. 2026-1 INF-ARQ" value="<?php echo isset($_POST['iinicia_shortname']) ? s($_POST['iinicia_shortname']) : ''; ?>" required style="border: 1px solid #cbd5e1; border-radius: 0.65rem; padding: 0.65rem 0.9rem; font-size: 0.95rem; color: #0f172a;">
                        <div class="form-text small text-muted">Clave única del plan de estudios (ej. INF-404).</div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label text-uppercase fw-bold text-muted small" style="letter-spacing: 0.05em; font-size: 0.75rem;">Descripción del Curso</label>
                        <textarea name="iinicia_summary" class="form-control" rows="4" placeholder="Describe los temas principales, objetivos o información general del programa..." style="border: 1px solid #cbd5e1; border-radius: 0.65rem; padding: 0.65rem 0.9rem; font-size: 0.9rem; color: #0f172a; resize: vertical;"><?php echo isset($_POST['iinicia_summary']) ? s($_POST['iinicia_summary']) : ''; ?></textarea>
                        <div class="form-text small text-muted">Esta descripción aparecerá en el catálogo y perfil de la materia.</div>
                    </div>
                </div>
            </div>

            <!-- TARJETA: IMAGEN DE PORTADA -->
            <div class="col-lg-5">
                <div class="iinicia-admin-card p-4 rounded-4 h-100 d-flex flex-column justify-content-between" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-3">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                            <h5 class="fw-bold mb-0" style="color: #0f172a;">Imagen de Portada</h5>
                        </div>

                        <!-- Preview de Portada -->
                        <div class="mb-3 rounded-3 overflow-hidden position-relative d-flex align-items-center justify-content-center" style="height: 180px; background: linear-gradient(135deg, #f87171, #fb923c); border: 1px solid #e2e8f0;">
                            <img id="iinicia_cover_preview" src="" alt="Vista previa de portada" style="display: none; width: 100%; height: 100%; object-fit: cover;">
                            <div id="iinicia_cover_placeholder" class="text-white text-center p-3">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="mb-2 opacity-75"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                <div class="fw-semibold small">Sin portada seleccionada</div>
                                <div class="small opacity-75" style="font-size: 0.75rem;">Se usará el degradado predeterminado</div>
                            </div>
                        </div>

                        <div class="mb-2">
                            <label class="form-label text-muted small fw-semibold mb-1">Subir o Cambiar Portada (JPG, PNG, WebP)</label>
                            <input type="file" name="iinicia_image" id="iinicia_cover_input" class="form-control form-control-sm" accept="image/png, image/jpeg, image/webp" style="border: 1px solid #cbd5e1; border-radius: 0.5rem; font-size: 0.85rem;">
                            <div class="form-text small" style="color: #64748b;">Resolución sugerida: 1200 x 600 px (Relación 2:1).</div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- FILA 2: PROFESOR TITULAR + ALUMNOS INSCRITOS -->
        <div class="row g-4 mb-4">
            
            <!-- TARJETA: PROFESOR DE LA MATERIA -->
            <div class="col-lg-5">
                <div class="iinicia-admin-card p-4 rounded-4 h-100" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"></path><path d="M6 12v5c3 3 9 3 12 0v-5"></path></svg>
                        <h5 class="fw-bold mb-0" style="color: #0f172a;">Profesor de la Materia</h5>
                    </div>

                    <!-- Tarjeta Preview del Profesor Seleccionado -->
                    <div id="teacher_preview_box" class="p-3 rounded-3 mb-3 d-flex align-items-center justify-content-between" style="background-color: #f8fafc; border: 1px solid #e2e8f0;">
                        <div class="d-flex align-items-center gap-3">
                            <div id="teacher_avatar_circle" class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-sm" style="width: 44px; height: 44px; background-color: #1d4ed8; font-size: 0.95rem;">
                                --
                            </div>
                            <div>
                                <div id="teacher_preview_name" class="fw-bold text-dark" style="font-size: 0.95rem;">Sin profesor asignado</div>
                                <div id="teacher_preview_email" class="text-muted small" style="font-size: 0.8rem;">Selecciona un docente en el selector inferior</div>
                            </div>
                        </div>
                        <span id="teacher_badge" class="badge rounded-pill fw-semibold" style="display: none; background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.75rem;">Titular</span>
                    </div>

                    <div class="mb-0">
                        <label class="form-label text-uppercase fw-bold text-muted small" style="letter-spacing: 0.05em; font-size: 0.75rem;">Asignar Profesor Titular</label>
                        <select name="iinicia_teacher_id" id="teacher_select" class="form-select" style="border: 1px solid #cbd5e1; border-radius: 0.65rem; color: #0f172a; font-size: 0.9rem;">
                            <option value="0" data-name="Sin profesor asignado" data-email="Selecciona un docente en el selector inferior" data-initials="--">-- Ninguno / Asignar después --</option>
                            <?php foreach ($available_teachers as $t): ?>
                                <?php 
                                    $t_initials = strtoupper(substr($t->firstname, 0, 1) . substr($t->lastname, 0, 1));
                                    $t_name = fullname($t);
                                ?>
                                <option value="<?php echo $t->id; ?>" data-name="<?php echo s($t_name); ?>" data-email="<?php echo s($t->email); ?>" data-initials="<?php echo $t_initials; ?>">
                                    <?php echo s($t_name); ?> (<?php echo s($t->email); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small text-muted">Podrás cambiar o desasignar al profesor en cualquier momento.</div>
                    </div>
                </div>
            </div>

            <!-- TARJETA: ALUMNOS INSCRITOS -->
            <div class="col-lg-7">
                <div class="iinicia-admin-card p-4 rounded-4 h-100" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                            <h5 class="fw-bold mb-0" style="color: #0f172a;">Inscribir Alumnos</h5>
                        </div>
                        <span id="students_counter_badge" class="badge rounded-pill fw-semibold" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.78rem;">
                            0 alumnos seleccionados
                        </span>
                    </div>

                    <!-- Buscador rápido de alumnos -->
                    <div class="mb-2">
                        <input type="text" id="student_search_input" class="form-control form-control-sm" placeholder="🔍 Buscar alumno por nombre o correo..." style="border: 1px solid #cbd5e1; border-radius: 0.5rem; font-size: 0.85rem;">
                    </div>

                    <!-- Lista scrollable de alumnos con checkboxes -->
                    <div class="list-group rounded-3 border" style="max-height: 220px; overflow-y: auto; background-color: #ffffff;" id="students_checklist_container">
                        <?php if (!empty($available_students)): ?>
                            <?php foreach ($available_students as $st): ?>
                                <?php 
                                    $st_initials = strtoupper(substr($st->firstname, 0, 1) . substr($st->lastname, 0, 1));
                                    $st_name = fullname($st);
                                ?>
                                <label class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-2 px-3 border-0 border-bottom student-row" style="cursor: pointer;">
                                    <input class="form-check-input student-checkbox flex-shrink-0" type="checkbox" name="iinicia_student_ids[]" value="<?php echo $st->id; ?>" style="cursor: pointer; width: 1.15rem; height: 1.15rem;">
                                    <div class="rounded-circle d-flex align-items-center justify-content-center text-primary fw-bold flex-shrink-0" style="width: 32px; height: 32px; background-color: #eff6ff; font-size: 0.75rem; border: 1px solid #bfdbfe;">
                                        <?php echo $st_initials; ?>
                                    </div>
                                    <div class="flex-grow-1 text-truncate">
                                        <div class="fw-semibold text-dark small student-name"><?php echo s($st_name); ?></div>
                                        <div class="text-muted student-email" style="font-size: 0.75rem;"><?php echo s($st->email); ?></div>
                                    </div>
                                </label>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="p-3 text-center text-muted small">
                                No hay alumnos registrados disponibles para inscribir.
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="form-text small text-muted mt-2">Marca los alumnos que quedarán matriculados de inmediato al crear la materia.</div>
                </div>
            </div>

        </div>

        <!-- FILA 3: BARRA DE ACCIÓN INFERIOR -->
        <div class="card border-0 rounded-4 p-4 shadow-sm mb-5" style="background-color: #ffffff; border: 1px solid #e2e8f0 !important;">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                <a href="/course/management.php" class="btn btn-light border fw-semibold px-4 py-2.5 rounded-3 text-secondary">
                    Cancelar
                </a>
                <button type="submit" class="btn btn-primary fw-bold px-5 py-2.5 rounded-3 d-flex align-items-center gap-2 shadow-sm" style="background-color: #2563eb; font-size: 1rem; border: none;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    <span>Crear y Guardar Clase</span>
                </button>
            </div>
        </div>

    </form>
</div>

<script>
// 1. Live preview de portada
document.getElementById('iinicia_cover_input').addEventListener('change', function() {
    if (this.files && this.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            var img = document.getElementById('iinicia_cover_preview');
            img.src = e.target.result;
            img.style.display = 'block';
            document.getElementById('iinicia_cover_placeholder').style.display = 'none';
        };
        reader.readAsDataURL(this.files[0]);
    }
});

// 2. Live preview de profesor seleccionado
document.getElementById('teacher_select').addEventListener('change', function() {
    var opt = this.options[this.selectedIndex];
    var name = opt.getAttribute('data-name');
    var email = opt.getAttribute('data-email');
    var initials = opt.getAttribute('data-initials');
    var isAssigned = (this.value !== "0");

    document.getElementById('teacher_preview_name').textContent = name;
    document.getElementById('teacher_preview_email').textContent = email;
    document.getElementById('teacher_avatar_circle').textContent = initials;
    document.getElementById('teacher_badge').style.display = isAssigned ? 'inline-block' : 'none';
});

// 3. Conteo de alumnos seleccionados
function updateStudentCount() {
    var checked = document.querySelectorAll('.student-checkbox:checked').length;
    var badge = document.getElementById('students_counter_badge');
    badge.textContent = checked + (checked === 1 ? ' alumno seleccionado' : ' alumnos seleccionados');
}
document.querySelectorAll('.student-checkbox').forEach(function(cb) {
    cb.addEventListener('change', updateStudentCount);
});

// 4. Filtrado en vivo de alumnos en el buscador
document.getElementById('student_search_input').addEventListener('input', function() {
    var query = this.value.toLowerCase().trim();
    document.querySelectorAll('.student-row').forEach(function(row) {
        var name = row.querySelector('.student-name').textContent.toLowerCase();
        var email = row.querySelector('.student-email').textContent.toLowerCase();
        if (name.includes(query) || email.includes(query)) {
            row.style.display = 'flex';
        } else {
            row.style.display = 'none';
        }
    });
});
</script>

<?php
echo $OUTPUT->footer();


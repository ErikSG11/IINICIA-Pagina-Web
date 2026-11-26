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

/**
 * Display the course home page.
 *
 * @copyright 1999 Martin Dougiamas  http://dougiamas.com
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @package core_course
 */

require_once('../config.php');
require_once('lib.php');
require_once($CFG->libdir.'/completionlib.php');
require_once($CFG->libdir.'/enrollib.php');

redirect_if_major_upgrade_required();

$id = optional_param('id', 0, PARAM_INT);
$name = optional_param('name', '', PARAM_TEXT);
$edit = optional_param('edit', -1, PARAM_BOOL);
$hide = optional_param('hide', 0, PARAM_INT); // TODO remove this param as part of MDL-83530.
$show = optional_param('show', 0, PARAM_INT); // TODO remove this param as part of MDL-83530.
$duplicatesection = optional_param('duplicatesection', 0, PARAM_INT); // TODO remove this param as part of MDL-83530.
$idnumber = optional_param('idnumber', '', PARAM_RAW);
$sectionid = optional_param('sectionid', 0, PARAM_INT);
$section = optional_param('section', null, PARAM_INT);
$expandsection = optional_param('expandsection', -1, PARAM_INT);
$move = optional_param('move', 0, PARAM_INT); // TODO remove this param as part of MDL-83530.
$marker = optional_param('marker', -1 , PARAM_INT); // TODO remove this param as part of MDL-83530.
$switchrole = optional_param('switchrole', -1, PARAM_INT); // Deprecated, use course/switchrole.php instead.
$return = optional_param('return', 0, PARAM_LOCALURL);

$params = [];
if (!empty($name)) {
    $params = ['shortname' => $name];
} else if (!empty($idnumber)) {
    $params = ['idnumber' => $idnumber];
} else if (!empty($id)) {
    $params = ['id' => $id];
} else {
    throw new \moodle_exception('unspecifycourseid', 'error');
}

$course = $DB->get_record('course', $params, '*', MUST_EXIST);

$urlparams = ['id' => $course->id];

// Sectionid should get priority over section number.
if ($sectionid) {
    $section = $DB->get_field('course_sections', 'section', ['id' => $sectionid, 'course' => $course->id], MUST_EXIST);
}
if (!is_null($section)) {
    $urlparams['section'] = $section;
}
if ($expandsection !== -1) {
    $urlparams['expandsection'] = $expandsection;
}

$PAGE->set_url('/course/view.php', $urlparams); // Defined here to avoid notices on errors etc.

// Prevent caching of this page to stop confusion when changing page after making AJAX changes.
$PAGE->set_cacheable(false);

context_helper::preload_course($course->id);
$context = context_course::instance($course->id, MUST_EXIST);

// Remove any switched roles before checking login.
if ($switchrole == 0 && confirm_sesskey()) {
    role_switch($switchrole, $context);
}

require_login($course);

// Switchrole - sanity check in cost-order...
$resetuserallowedediting = false;
if ($switchrole > 0 && confirm_sesskey() &&
    has_capability('moodle/role:switchroles', $context)) {
    // Is this role assignable in this context?
    // Inquiring minds want to know.
    $aroles = get_switchable_roles($context);
    if (is_array($aroles) && isset($aroles[$switchrole])) {
        role_switch($switchrole, $context);
        // Double check that this role is allowed here.
        require_login($course);
    }
    // Reset course page state. This prevents some weird problems.
    $USER->activitycopy = false;
    $USER->activitycopycourse = null;
    unset($USER->activitycopyname);
    unset($SESSION->modform);
    $USER->editing = 0;
    $resetuserallowedediting = true;
}

// If course is hosted on an external server, redirect to corresponding
// url with appropriate authentication attached as parameter.
$hook = new \core_course\hook\before_course_viewed($course);
\core\hook\manager::get_instance()->dispatch($hook);

require_once($CFG->dirroot.'/calendar/lib.php'); // This is after login because it needs $USER.

// Must set layout before gettting section info. See MDL-47555.
$PAGE->set_pagelayout('course');
$PAGE->add_body_class('limitedwidth');

if ($section && $section > 0) {

    // Get section details and check it exists.
    $modinfo = get_fast_modinfo($course);
    $pagesection = $sectionid ?
        $modinfo->get_section_info_by_id($sectionid, MUST_EXIST)
        : $modinfo->get_section_info($section, MUST_EXIST);

    // Check user is allowed to see it.
    if (!$pagesection->uservisible) {
        // Check if coursesection has conditions affecting availability and if
        // so, output availability info.
        if ($pagesection->visible && $pagesection->availableinfo) {
            $sectionname = get_section_name($course, $pagesection);
            $message = get_string('notavailablecourse', '', $sectionname);
            redirect(course_get_url($course), $message, null, \core\output\notification::NOTIFY_ERROR);
        } else {
            // Note: We actually already know they don't have this capability
            // or uservisible would have been true; this is just to get the
            // correct error message shown.
            require_capability('moodle/course:viewhiddensections', $context);
        }
    }
}

// Fix course format if it is no longer installed.
$format = course_get_format($course);
$course->format = $format->get_format();

$PAGE->set_pagetype('course-view-' . $course->format);
$PAGE->set_other_editing_capability('moodle/course:update');
$PAGE->set_other_editing_capability('moodle/course:manageactivities');
$PAGE->set_other_editing_capability('moodle/course:activityvisibility');
if (course_format_uses_sections($course->format)) {
    $PAGE->set_other_editing_capability('moodle/course:sectionvisibility');
    $PAGE->set_other_editing_capability('moodle/course:movesections');
}

// Preload course format renderer before output starts.
// This is a little hacky but necessary since
// format.php is not included until after output starts.
$renderer = $format->get_renderer($PAGE);

if ($resetuserallowedediting) {
    // Ugly hack.
    unset($PAGE->_user_allowed_editing);
}

if (!isset($USER->editing)) {
    $USER->editing = 0;
}
if ($PAGE->user_allowed_editing()) {
    if (($edit == 1) && confirm_sesskey()) {
        $USER->editing = 1;
        // Redirect to site root if Editing is toggled on frontpage.
        if ($course->id == SITEID) {
            redirect($CFG->wwwroot .'/?redirect=0');
        } else if (!empty($return)) {
            redirect($CFG->wwwroot . $return);
        } else {
            $url = new moodle_url($PAGE->url, ['notifyeditingon' => 1]);
            redirect($url);
        }
    } else if (($edit == 0) && confirm_sesskey()) {
        $USER->editing = 0;
        if (!empty($USER->activitycopy) && $USER->activitycopycourse == $course->id) {
            $USER->activitycopy = false;
            $USER->activitycopycourse = null;
        }
        // Redirect to site root if Editing is toggled on frontpage.
        if ($course->id == SITEID) {
            redirect($CFG->wwwroot .'/?redirect=0');
        } else if (!empty($return)) {
            redirect($CFG->wwwroot . $return);
        } else {
            redirect($PAGE->url);
        }
    }

    // TODO remove this if as part of MDL-83530.
    if (has_capability('moodle/course:sectionvisibility', $context)) {
        if ($hide && confirm_sesskey()) {
            debugging(
                'The hide param in course view is deprecated. Please use course/format/update.php instead.',
                DEBUG_DEVELOPER
            );
            $sectioninfo = get_fast_modinfo($course->id)->get_section_info($hide);
            if ($sectioninfo) {
                \core_courseformat\formatactions::section($course->id)->set_visibility($sectioninfo, false);
            }

            if ($sectionid) {
                redirect(course_get_url($course, $section, ['navigation' => true]));
            } else {
                redirect($PAGE->url);
            }
        }

        if ($show && confirm_sesskey()) {
            debugging(
                'The show param in course view is deprecated. Please use course/format/update.php instead.',
                DEBUG_DEVELOPER
            );
            $sectioninfo = get_fast_modinfo($course->id)->get_section_info($show);
            if ($sectioninfo) {
                \core_courseformat\formatactions::section($courseid)->set_visibility($sectioninfo, true);
            }
            if ($sectionid) {
                redirect(course_get_url($course, $section, ['navigation' => true]));
            } else {
                redirect($PAGE->url);
            }
        }
    }

    // TODO remove this if as part of MDL-83530.
    if ($marker >= 0 && confirm_sesskey()) {
        debugging(
            'The marker param in course view is deprecated. Please use course/format/update.php instead.',
            DEBUG_DEVELOPER
        );
        if ($marker == 0) {
            \core_courseformat\formatactions::section($course->id)->remove_all_markers();
        } else {
            $sectioninfo = get_fast_modinfo($course->id)->get_section_info($marker);
            \core_courseformat\formatactions::section($course->id)->set_marker($sectioninfo, true);
        }

        if ($sectionid) {
            redirect(course_get_url($course, $section, ['navigation' => true]));
        } else {
            redirect($PAGE->url);
        }
    }

    // TODO remove this if as part of MDL-83530.
    if (
        !empty($section) && !empty($pagesection) && !empty($duplicatesection)
        && has_capability('moodle/course:update', $context) && confirm_sesskey()
    ) {
        debugging(
            'The duplicatesection param is deprecated. Please use course/format/update.php instead.',
            DEBUG_DEVELOPER
        );
        $newsection = $format->duplicate_section($pagesection);
        redirect(course_get_url($course, $newsection->section));
    }

    // TODO remove this if as part of MDL-83530.
    if (
        !empty($section)
        && !empty($move)
        && has_capability('moodle/course:movesections', $context) && confirm_sesskey()
    ) {
        debugging(
            'The move param is deprecated. Please use the standard move modal instead.',
            DEBUG_DEVELOPER
        );
        $destsectionnum = $section + $move;
        $sectionactions = \core_courseformat\formatactions::section($course);
        $modinfo = get_fast_modinfo($course);
        $sectioninfo = $modinfo->get_section_info($section);
        if ($sectionactions->move_at($sectioninfo, $destsectionnum)) {
            if ($course->id == SITEID) {
                redirect($CFG->wwwroot . '/?redirect=0');
            } else {
                if ($format->get_course_display() == COURSE_DISPLAY_MULTIPAGE) {
                    redirect(course_get_url($course));
                } else {
                    redirect(course_get_url($course, $destsectionnum));
                }
            }
        } else {
            echo $OUTPUT->notification('An error occurred while moving a section');
        }
    }
} else {
    $USER->editing = 0;
}

$SESSION->fromdiscussion = $PAGE->url->out(false);


if ($course->id == SITEID) {
    // This course is not a real course.
    redirect($CFG->wwwroot .'/?redirect=0');
}

// Determine whether the user has permission to download course content.
$candownloadcourse = \core\content::can_export_context($context, $USER);

// We are currently keeping the button here from 1.x to help new teachers figure out
// what to do, even though the link also appears in the course admin block.  It also
// means you can back out of a situation where you removed the admin block.
if ($PAGE->user_allowed_editing()) {
    $buttons = $OUTPUT->edit_button($PAGE->url);
    $PAGE->set_button($buttons);
}

$editingtitle = '';
if ($PAGE->user_is_editing()) {
    // Append this to the page title's lang string to get its equivalent when editing mode is turned on.
    $editingtitle = 'editing';
}

// If viewing a section, make the title more specific.
if ($section && $section > 0 && course_format_uses_sections($course->format)) {
    $sectionname = $format->get_generic_section_name();
    $sectiontitle = $format->get_section_name($pagesection);
    $PAGE->set_title(
        get_string(
            'coursesectiontitle' . $editingtitle,
            'moodle',
            ['course' => $course->fullname, 'sectiontitle' => $sectiontitle, 'sectionname' => $sectionname]
        )
    );
} else {
    $PAGE->set_title(get_string('coursetitle' . $editingtitle, 'moodle', ['course' => $course->fullname]));
}

// Add bulk editing control.
$bulkbutton = $renderer->bulk_editing_button($format);
if (!empty($bulkbutton)) {
    $PAGE->add_header_action($bulkbutton);
}

$PAGE->set_heading($course->fullname);

// Make sure that section 0 exists (this function will create one if it is missing).
course_create_sections_if_missing($course, 0);

// Get information about course modules and existing module types.
// format.php in course formats may rely on presence of these variables.
$modinfo = get_fast_modinfo($course);
$modnames = get_module_types_names();
$modnamesplural = get_module_types_names(true);
$modnamesused = $modinfo->get_used_module_names();
$mods = $modinfo->get_cms();
$sections = $modinfo->get_section_info_all();

// Include course AJAX. This should be done before starting the UI
// to allow page header, blocks, or drawers use the course editor.
include_course_ajax($course, $modnamesused);

echo $OUTPUT->header();

// Verificar si el usuario tiene rol de maestro
$is_teacher_user = false;
if (is_siteadmin()) {
    $is_teacher_user = true;
} else {
    $user_roles_check = get_user_roles($context, $USER->id);
    foreach ($user_roles_check as $ur) {
        if ($ur->roleid == 3 || $ur->roleid == 4 || $ur->roleid == 2 || $ur->roleid == 1) {
            $is_teacher_user = true;
            break;
        }
    }
    if (!$is_teacher_user) {
        $approved_maestro = $DB->record_exists('iinicia_solicitudes', ['email' => $USER->email, 'requested_role' => 'maestro', 'status' => 'aprobado']);
        if ($approved_maestro) {
            $is_teacher_user = true;
        }
    }
}

$show_admin_management = false;
if (is_siteadmin() && !optional_param('teams', 0, PARAM_INT)) {
    $show_admin_management = true;
} else if ($is_teacher_user && (optional_param('tab', '', PARAM_ALPHA) === 'editar' || optional_param('manage', 0, PARAM_INT) == 1 || optional_param('editar', 0, PARAM_INT) == 1)) {
    $show_admin_management = true;
}

if ($show_admin_management) {
    require_once($CFG->libdir . '/enrollib.php');

    // Obtener plugin e instancia de matriculación manual
    $manual = enrol_get_plugin('manual');
    $instances = enrol_get_instances($course->id, true);
    $manual_instance = null;
    foreach ($instances as $inst) {
        if ($inst->enrol === 'manual') {
            $manual_instance = $inst;
            break;
        }
    }
    if (!$manual_instance) {
        $instanceid = $manual->add_default_instance($course);
        $manual_instance = $DB->get_record('enrol', ['id' => $instanceid]);
    }

    $action_msg = null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey()) {
        // 1. Guardar Datos Básicos
        if (isset($_POST['iinicia_save_course'])) {
            $cdata = new stdClass();
            $cdata->id = $course->id;
            if (!empty($_POST['iinicia_fullname'])) {
                $cdata->fullname = clean_text($_POST['iinicia_fullname'], PARAM_TEXT);
            }
            if (!empty($_POST['iinicia_shortname'])) {
                $cdata->shortname = clean_param($_POST['iinicia_shortname'], PARAM_TEXT);
            }
            if (isset($_POST['iinicia_summary'])) {
                $cdata->summary = clean_text($_POST['iinicia_summary'], PARAM_RAW);
            }
            update_course($cdata);

            // Subir o actualizar imagen de portada
            if (!empty($_FILES['iinicia_image']['tmp_name']) && is_uploaded_file($_FILES['iinicia_image']['tmp_name'])) {
                $fs = get_file_storage();
                $fs->delete_area_files($context->id, 'course', 'overviewfiles');
                $filerecord = [
                    'contextid' => $context->id,
                    'component' => 'course',
                    'filearea' => 'overviewfiles',
                    'itemid' => 0,
                    'filepath' => '/',
                    'filename' => clean_param($_FILES['iinicia_image']['name'], PARAM_FILE)
                ];
                $fs->create_file_from_pathname($filerecord, $_FILES['iinicia_image']['tmp_name']);
            }

            $course = get_course($course->id);
            $action_msg = ['type' => 'success', 'text' => '¡Información básica y portada guardadas con éxito!'];
        }

        // 2. Asignar o Cambiar Maestro (Solo Administrador)
        if (isset($_POST['iinicia_assign_teacher']) && is_siteadmin()) {
            $new_teacher_id = clean_param($_POST['iinicia_teacher_id'], PARAM_INT);
            $enrolled_users = get_enrolled_users($context);
            foreach ($enrolled_users as $u) {
                $uroles = get_user_roles($context, $u->id);
                foreach ($uroles as $ur) {
                    if ($ur->roleid == 3 || $ur->roleid == 4) {
                        role_unassign($ur->roleid, $u->id, $context->id);
                        if ($u->id != $new_teacher_id) {
                            $manual->unenrol_user($manual_instance, $u->id);
                        }
                    }
                }
            }

            if ($new_teacher_id > 0) {
                $manual->enrol_user($manual_instance, $new_teacher_id, 3);
                $new_teacher_user = $DB->get_record('user', ['id' => $new_teacher_id]);
                $teacher_name = fullname($new_teacher_user);
                $action_msg = ['type' => 'success', 'text' => "¡Profesor asignado con éxito: <strong>" . s($teacher_name) . "</strong>!"];
            } else {
                $action_msg = ['type' => 'info', 'text' => 'Se ha retirado la asignación del profesor de esta materia.'];
            }
        }

        // 3. Inscribir Alumno
        if (isset($_POST['iinicia_enrol_student'])) {
            $student_id = clean_param($_POST['iinicia_student_id'], PARAM_INT);
            if ($student_id > 0) {
                $manual->enrol_user($manual_instance, $student_id, 5);
                $st_user = $DB->get_record('user', ['id' => $student_id]);
                $action_msg = ['type' => 'success', 'text' => "¡Alumno <strong>" . s(fullname($st_user)) . "</strong> inscrito exitosamente en la materia!"];
            }
        }

        // 4. Expulsar Alumno
        if (isset($_POST['iinicia_unenrol_student'])) {
            $unenrol_id = clean_param($_POST['iinicia_unenrol_id'], PARAM_INT);
            if ($unenrol_id > 0) {
                $st_user = $DB->get_record('user', ['id' => $unenrol_id]);
                $st_name = $st_user ? fullname($st_user) : 'el alumno';
                $manual->unenrol_user($manual_instance, $unenrol_id);
                $action_msg = ['type' => 'success', 'text' => "El alumno <strong>" . s($st_name) . "</strong> ha sido dado de baja de la materia."];
            }
        }

        // 5. Eliminar Clase (Doble Confirmación Requerida - Solo Administrador)
        if (isset($_POST['iinicia_delete_course']) && is_siteadmin()) {
            $confirm1 = optional_param('confirm_step_1', 0, PARAM_INT);
            $confirm2 = optional_param('confirm_step_2', 0, PARAM_INT);
            if ($confirm1 && $confirm2 && (is_siteadmin() || has_capability('moodle/course:delete', $context))) {
                require_once($CFG->dirroot . '/course/lib.php');
                $deleted_name = $course->fullname;
                delete_course($course, false);
                redirect(new moodle_url('/course/management.php'), 'La clase "' . $deleted_name . '" ha sido eliminada permanentemente.', null, \core\output\notification::NOTIFY_SUCCESS);
                exit;
            }
        }
    }

    // Obtener imagen actual de portada
    $courseobj = new core_course_list_element($course);
    $current_img_url = '';
    foreach ($courseobj->get_course_overviewfiles() as $file) {
        if ($file->is_valid_image()) {
            $current_img_url = moodle_url::make_file_url(
                '/pluginfile.php',
                '/' . $file->get_contextid() . '/' . $file->get_component() . '/' .
                $file->get_filearea() . $file->get_filepath() . $file->get_filename(),
                false
            )->out();
            break;
        }
    }

    // Obtener profesor y alumnos inscritos actualmente
    $current_teacher = null;
    $enrolled_students = [];
    $all_enrolled_ids = [];

    $enrolled_users = get_enrolled_users($context);
    foreach ($enrolled_users as $u) {
        $all_enrolled_ids[$u->id] = true;
        $uroles = get_user_roles($context, $u->id);
        foreach ($uroles as $ur) {
            if ($ur->roleid == 3 || $ur->roleid == 4) {
                $current_teacher = $u;
            }
            if ($ur->roleid == 5) {
                $enrolled_students[$u->id] = $u;
            }
        }
    }

    // Obtener ÚNICAMENTE usuarios con rol de profesor / maestro (excluyendo alumnos y admins)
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

    // Obtener ÚNICAMENTE alumnos (excluyendo a profesores y admins)
    $all_students = $DB->get_records_sql("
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

    // Lista de alumnos disponibles para inscribir (no inscritos aún)
    $available_students = [];
    foreach ($all_students as $st) {
        if (!isset($all_enrolled_ids[$st->id])) {
            $available_students[] = $st;
        }
    }
    ?>
    <div class="iinicia-course-admin-container mb-5 mt-2">
        <!-- Barra superior con regreso y título (Modo Claro) -->
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-4 pb-3 gap-3" style="border-bottom: 1px solid #e2e8f0;">
            <div>
                <?php if (is_siteadmin()): ?>
                    <a href="/course/management.php" class="btn btn-sm mb-2 d-inline-flex align-items-center gap-1.5 shadow-xs" style="border-radius: 0.5rem; color: #334155; border: 1px solid #cbd5e1; background-color: #ffffff; font-weight: 500;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Volver a Clases</span>
                    </a>
                <?php else: ?>
                    <a href="/course/view.php?id=<?php echo $course->id; ?>" class="btn btn-sm mb-2 d-inline-flex align-items-center gap-1.5 shadow-xs" style="border-radius: 0.5rem; color: #334155; border: 1px solid #cbd5e1; background-color: #ffffff; font-weight: 500;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Volver al Aula</span>
                    </a>
                <?php endif; ?>
                <h2 class="h3 fw-bold mb-0" style="letter-spacing: -0.02em; color: #0f172a !important;">Gestión de la Clase</h2>
                <p class="small mb-0" style="color: #64748b !important;">Configura la información básica, portada<?php echo is_siteadmin() ? ', profesor titular' : ''; ?> y alumnos inscritos.</p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge px-3 py-2 rounded-pill font-monospace" style="font-size: 0.82rem; background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe;">
                    ID: <?php echo $course->id; ?> | <?php echo s($course->shortname); ?>
                </span>
            </div>
        </div>

        <?php if ($action_msg): ?>
            <div class="alert alert-<?php echo ($action_msg['type'] === 'info' ? 'info' : ($action_msg['type'] === 'danger' ? 'danger' : 'success')); ?> d-flex align-items-center gap-2 py-2.5 px-3 mb-4 rounded-3 shadow-xs" style="<?php echo ($action_msg['type'] === 'info' ? 'background-color: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af;' : ($action_msg['type'] === 'danger' ? 'background-color: #fef2f2; border: 1px solid #fecaca; color: #991b1b;' : 'background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46;')); ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                <div><?php echo $action_msg['text']; ?></div>
            </div>
        <?php endif; ?>

        <!-- SECCIÓN 1: DATOS GENERALES E IMAGEN DE PORTADA -->
        <form method="post" action="/course/view.php?id=<?php echo $course->id; ?><?php echo !is_siteadmin() ? '&tab=editar' : ''; ?>" enctype="multipart/form-data" class="iinicia-course-admin-form mb-4">
            <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
            <input type="hidden" name="iinicia_save_course" value="1">

            <div class="row g-4">
                <!-- Columna Izquierda: Nombre y Descripción -->
                <div class="col-lg-7">
                    <div class="iinicia-admin-card p-4 rounded-4 h-100" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                        <h5 class="fw-bold mb-3 d-flex align-items-center gap-2" style="color: #0f172a;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                            Datos Generales
                        </h5>

                        <!-- 1. Nombre del curso -->
                        <div class="mb-3">
                            <label class="form-label text-uppercase fw-bold small mb-1" style="font-size: 0.75rem; letter-spacing: 0.05em; color: #475569;">
                                Nombre del Curso / Materia
                            </label>
                            <input type="text" name="iinicia_fullname" class="form-control form-control-lg fs-6 py-2.5" value="<?php echo s($course->fullname); ?>" required placeholder="Ej. Arquitectura de Software y Cloud Computing" style="background-color: #ffffff; border: 1px solid #cbd5e1; color: #0f172a; border-radius: 0.5rem;">
                            <div class="form-text small" style="color: #64748b;">El nombre oficial de la materia para alumnos y profesores.</div>
                        </div>

                        <!-- 2. Código / Clave -->
                        <div class="mb-3">
                            <label class="form-label text-uppercase fw-bold small mb-1" style="font-size: 0.75rem; letter-spacing: 0.05em; color: #475569;">
                                Código o Clave del Curso
                            </label>
                            <input type="text" name="iinicia_shortname" class="form-control py-2" value="<?php echo s($course->shortname); ?>" required placeholder="Ej. 2026-1 INF-ARQ" style="background-color: #ffffff; border: 1px solid #cbd5e1; color: #0f172a; border-radius: 0.5rem;">
                            <div class="form-text small" style="color: #64748b;">Clave única del plan de estudios (ej. INF-404).</div>
                        </div>

                        <!-- 3. Descripción del curso -->
                        <div class="mb-2">
                            <label class="form-label text-uppercase fw-bold small mb-1" style="font-size: 0.75rem; letter-spacing: 0.05em; color: #475569;">
                                Descripción del Curso
                            </label>
                            <textarea name="iinicia_summary" rows="4" class="form-control" placeholder="Escribe un resumen con los objetivos de aprendizaje, temario general y competencias de esta materia..." style="background-color: #ffffff; border: 1px solid #cbd5e1; color: #0f172a; border-radius: 0.5rem; font-size: 0.875rem; line-height: 1.5;"><?php echo s(strip_tags($course->summary)); ?></textarea>
                            <div class="form-text small" style="color: #64748b;">Esta descripción aparecerá en el catálogo y perfil de la materia.</div>
                        </div>
                    </div>
                </div>

                <!-- Columna Derecha: Imagen de Portada -->
                <div class="col-lg-5">
                    <div class="iinicia-admin-card p-4 rounded-4 h-100 d-flex flex-column justify-content-between" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                        <div>
                            <h5 class="fw-bold mb-3 d-flex align-items-center gap-2" style="color: #0f172a;">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                Imagen de Portada
                            </h5>

                            <!-- Preview de la imagen -->
                            <div class="iinicia-image-preview-wrapper mb-3 text-center position-relative rounded-3 overflow-hidden" style="border: 1px dashed #cbd5e1; background: #f8fafc;">
                                <?php if (!empty($current_img_url)): ?>
                                    <img src="<?php echo s($current_img_url); ?>" id="course-img-preview" alt="Portada" style="width: 100%; height: 180px; object-fit: cover; display: block;">
                                <?php else: ?>
                                    <div id="course-img-preview-placeholder" class="d-flex flex-column align-items-center justify-content-center py-4" style="color: #94a3b8;">
                                        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                        <span class="small mt-2" style="color: #64748b;">Sin portada asignada</span>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Input para subir nueva imagen -->
                            <div class="mb-3">
                                <label class="form-label small fw-bold mb-1" style="font-size: 0.75rem; color: #475569;">
                                    Subir o Cambiar Portada (JPG, PNG, WebP)
                                </label>
                                <input type="file" name="iinicia_image" id="iinicia_image_input" class="form-control form-control-sm" accept="image/*" style="background-color: #ffffff; border: 1px solid #cbd5e1; color: #0f172a; border-radius: 0.5rem;" onchange="
                                    if (this.files && this.files[0]) {
                                        var reader = new FileReader();
                                        reader.onload = function(e) {
                                            var img = document.getElementById('course-img-preview');
                                            if (img) {
                                                img.src = e.target.result;
                                            } else {
                                                var placeholder = document.getElementById('course-img-preview-placeholder');
                                                if (placeholder) {
                                                    placeholder.outerHTML = '<img src=\'' + e.target.result + '\' id=\'course-img-preview\' style=\'width: 100%; height: 180px; object-fit: cover; display: block;\'>';
                                                }
                                            }
                                        };
                                        reader.readAsDataURL(this.files[0]);
                                    }
                                ">
                                <div class="form-text small" style="color: #64748b;">Resolución sugerida: 1200 x 600 px (2:1).</div>
                            </div>
                        </div>

                        <!-- Botón de Guardar Cambios -->
                        <button type="submit" class="btn btn-primary w-100 py-2.5 fw-bold d-flex align-items-center justify-content-center gap-2 shadow-sm mt-3" style="background-color: #2563eb; color: #ffffff; border: none; border-radius: 0.75rem; font-size: 0.95rem; transition: background-color 0.2s;" onmouseover="this.style.backgroundColor='#1d4ed8'" onmouseout="this.style.backgroundColor='#2563eb'">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                            <span>Guardar Información Básica</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <!-- SECCIÓN 2: PROFESOR ASIGNADO Y ALUMNOS INSCRITOS -->
        <div class="row g-4">
            <!-- COLUMNA IZQUIERDA: PROFESOR ASIGNADO -->
            <div class="col-lg-5">
                <div class="iinicia-admin-card p-4 rounded-4" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h5 class="fw-bold mb-0 d-flex align-items-center gap-2" style="color: #0f172a;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"></path><path d="M6 12v5c3 3 9 3 12 0v-5"></path></svg>
                            Profesor de la Materia
                        </h5>
                    </div>

                    <!-- Ficha del Profesor Actual -->
                    <?php if ($current_teacher): 
                        $t_words = preg_split('/\s+/', trim(fullname($current_teacher)));
                        $t_initials = strtoupper(substr($t_words[0] ?? 'P', 0, 1) . substr($t_words[1] ?? 'T', 0, 1));
                    ?>
                        <div class="p-3 rounded-3 mb-3 d-flex align-items-center gap-3" style="background-color: #f8fafc; border: 1px solid #e2e8f0;">
                            <div class="d-flex align-items-center justify-content-center fw-bold text-white rounded-circle shadow-xs" style="width: 48px; height: 48px; min-width: 48px; background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%); font-size: 1rem;">
                                <?php echo s($t_initials); ?>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex align-items-center gap-2">
                                    <h6 class="fw-bold mb-0 text-truncate" style="color: #0f172a; font-size: 0.95rem;"><?php echo s(fullname($current_teacher)); ?></h6>
                                    <span class="badge rounded-pill" style="background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.7rem;">Titular</span>
                                </div>
                                <div class="small text-truncate" style="color: #64748b; font-size: 0.8rem;"><?php echo s($current_teacher->email); ?></div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="p-3 rounded-3 mb-3 text-center" style="background-color: #f8fafc; border: 1px dashed #cbd5e1;">
                            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="mb-1"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                            <div class="small fw-semibold" style="color: #64748b;">No hay profesor titular asignado a esta clase.</div>
                        </div>
                    <?php endif; ?>

                    <?php if (is_siteadmin()): ?>
                    <!-- Formulario para Asignar o Cambiar Maestro (Solo Administrador) -->
                    <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>" class="pt-2">
                        <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                        <input type="hidden" name="iinicia_assign_teacher" value="1">

                        <label class="form-label text-uppercase fw-bold small mb-1" style="font-size: 0.72rem; letter-spacing: 0.05em; color: #475569;">
                            <?php echo $current_teacher ? 'Cambiar Profesor Asignado' : 'Asignar Nuevo Profesor'; ?>
                        </label>
                        <select name="iinicia_teacher_id" class="form-select form-select-sm mb-3" style="border: 1px solid #cbd5e1; border-radius: 0.5rem; color: #0f172a; font-size: 0.85rem;" required>
                            <option value="">-- Selecciona un profesor del sistema --</option>
                            <?php if ($current_teacher): ?>
                                <option value="0">❌ Dejar materia sin profesor (Desasignar)</option>
                            <?php endif; ?>
                            <?php foreach ($available_teachers as $su): ?>
                                <option value="<?php echo $su->id; ?>" <?php echo ($current_teacher && $current_teacher->id == $su->id) ? 'selected' : ''; ?>>
                                    <?php echo s(fullname($su)); ?> (<?php echo s($su->email); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit" class="btn btn-sm btn-primary w-100 fw-semibold d-flex align-items-center justify-content-center gap-1.5 shadow-xs" style="background-color: #2563eb; border: none; border-radius: 0.5rem; padding: 0.45rem 1rem;">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><polyline points="17 11 19 13 23 9"></polyline></svg>
                            <span><?php echo $current_teacher ? 'Actualizar Profesor' : 'Asignar como Profesor'; ?></span>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- COLUMNA DERECHA: ALUMNOS INSCRITOS -->
            <div class="col-lg-7">
                <div class="iinicia-admin-card p-4 rounded-4" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <h5 class="fw-bold mb-0 d-flex align-items-center gap-2" style="color: #0f172a;">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                                Alumnos Inscritos
                            </h5>
                            <span class="badge rounded-pill" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.78rem;">
                                <?php echo count($enrolled_students); ?> <?php echo count($enrolled_students) === 1 ? 'alumno' : 'alumnos'; ?>
                            </span>
                        </div>
                    </div>

                    <!-- Barra para Agregar / Inscribir Alumno -->
                    <form method="post" action="/course/view.php?id=<?php echo $course->id; ?><?php echo !is_siteadmin() ? '&tab=editar' : ''; ?>" class="p-2.5 rounded-3 mb-3 d-flex flex-wrap align-items-center gap-2" style="background-color: #f8fafc; border: 1px solid #e2e8f0;">
                        <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                        <input type="hidden" name="iinicia_enrol_student" value="1">

                        <div class="flex-grow-1" style="min-width: 220px;">
                            <?php if (count($available_students) > 0): ?>
                                <select name="iinicia_student_id" class="form-select form-select-sm" style="border: 1px solid #cbd5e1; border-radius: 0.5rem; color: #0f172a; font-size: 0.825rem;" required>
                                    <option value="">-- Seleccionar alumno para inscribir --</option>
                                    <?php foreach ($available_students as $as): ?>
                                        <option value="<?php echo $as->id; ?>">
                                            <?php echo s(fullname($as)); ?> (<?php echo s($as->email); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <div class="form-control form-control-sm text-muted bg-light border-0" style="font-size: 0.8rem;">
                                    Todos los alumnos registrados ya están inscritos en esta materia.
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (count($available_students) > 0): ?>
                            <button type="submit" class="btn btn-sm btn-primary fw-semibold d-inline-flex align-items-center gap-1.5 shadow-xs" style="background-color: #2563eb; border: none; border-radius: 0.5rem; padding: 0.4rem 0.85rem; font-size: 0.825rem;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                                <span>Inscribir a la Clase</span>
                            </button>
                        <?php endif; ?>
                    </form>

                    <!-- Lista de Alumnos en Tabla -->
                    <?php if (count($enrolled_students) > 0): ?>
                        <div class="table-responsive rounded-3 overflow-hidden" style="border: 1px solid #e2e8f0;">
                            <table class="table table-hover align-middle mb-0" style="font-size: 0.85rem;">
                                <thead>
                                    <tr style="background-color: #f8fafc; border-bottom: 2px solid #e2e8f0; color: #475569; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em;">
                                        <th class="ps-3 py-2.5">Alumno</th>
                                        <th class="py-2.5">Correo Electrónico</th>
                                        <th class="text-end pe-3 py-2.5">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($enrolled_students as $st): 
                                        $s_words = preg_split('/\s+/', trim(fullname($st)));
                                        $s_initials = strtoupper(substr($s_words[0] ?? 'E', 0, 1) . substr($s_words[1] ?? 'A', 0, 1));
                                    ?>
                                        <tr>
                                            <td class="ps-3 py-2.5">
                                                <div class="d-flex align-items-center gap-2.5">
                                                    <div class="d-flex align-items-center justify-content-center fw-bold rounded-circle" style="width: 32px; height: 32px; min-width: 32px; background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.75rem;">
                                                        <?php echo s($s_initials); ?>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold" style="color: #0f172a;"><?php echo s(fullname($st)); ?></div>
                                                        <div class="small text-muted" style="font-size: 0.72rem;">@<?php echo s($st->username); ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="py-2.5" style="color: #64748b; font-size: 0.82rem;">
                                                <?php echo s($st->email); ?>
                                            </td>
                                            <td class="text-end pe-3 py-2.5">
                                                <form method="post" action="/course/view.php?id=<?php echo $course->id; ?><?php echo !is_siteadmin() ? '&tab=editar' : ''; ?>" class="d-inline" onsubmit="return confirm('¿Estás seguro de que deseas expulsar a <?php echo s(addslashes(fullname($st))); ?> de esta clase?');">
                                                    <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                                    <input type="hidden" name="iinicia_unenrol_student" value="1">
                                                    <input type="hidden" name="iinicia_unenrol_id" value="<?php echo $st->id; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1 py-1 px-2.5" style="border-radius: 0.375rem; font-size: 0.75rem; font-weight: 500;" title="Dar de baja / expulsar alumno">
                                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                                        <span>Expulsar</span>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="p-4 rounded-3 text-center" style="background-color: #f8fafc; border: 1px dashed #cbd5e1;">
                            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="mb-2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                            <div class="fw-semibold" style="color: #64748b; font-size: 0.875rem;">Aún no hay alumnos inscritos en esta materia.</div>
                            <div class="small text-muted mt-1">Utiliza el selector superior para inscribir al primer alumno.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if (is_siteadmin()): ?>
        <!-- SECCIÓN 3: ZONA DE PELIGRO - ELIMINAR CLASE -->
        <div class="row mt-4 mb-4">
            <div class="col-12">
                <div class="card border-0 rounded-4 p-4 shadow-sm" style="background-color: #ffffff; border: 1px solid #fee2e2 !important;">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                        <div>
                            <div class="d-flex align-items-center gap-2 text-danger fw-bold fs-5">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="3 6 5 6 21 6"></polyline>
                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                    <line x1="10" y1="11" x2="10" y2="17"></line>
                                    <line x1="14" y1="11" x2="14" y2="17"></line>
                                </svg>
                                <span>Zona de Peligro: Eliminar Clase</span>
                            </div>
                            <div class="text-muted small mt-1">
                                Esta acción eliminará permanentemente la materia, contenidos asociados y matrículas de alumnos. Requiere doble confirmación de seguridad.
                            </div>
                        </div>
                        <button type="button" class="btn btn-outline-danger fw-bold px-4 py-2.5 rounded-3 d-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalDeleteStep1" style="border-width: 1.5px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="3 6 5 6 21 6"></polyline>
                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                            </svg>
                            <span>Eliminar Clase</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL 1: PRIMERA CONFIRMACIÓN -->
        <div class="modal fade" id="modalDeleteStep1" tabindex="-1" aria-labelledby="modalDeleteStep1Label" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow">
                    <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                        <div class="d-flex align-items-center gap-2 text-danger fw-bold fs-5" id="modalDeleteStep1Label">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="12" y1="8" x2="12" y2="12"></line>
                                <line x1="12" y1="16" x2="12.01" y2="16"></line>
                            </svg>
                            Confirmación (Paso 1 de 2)
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body px-4 py-3">
                        <p class="text-secondary mb-3">
                            ¿Estás seguro de que deseas eliminar la materia <strong class="text-dark">"<?php echo s($course->fullname); ?>"</strong>?
                        </p>
                        <div class="alert alert-warning d-flex align-items-start gap-2 rounded-3 small mb-0 border-0" style="background-color: #fffbeb; color: #b45309;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-0.5"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                            <div>
                                Al hacer clic en continuar, se requerirá una <strong>segunda confirmación obligatoria</strong> antes de borrar definitivamente los datos del sistema.
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-top-0 pt-0 pb-4 px-4 d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-light border fw-semibold px-3 py-2 rounded-3 text-secondary" data-bs-dismiss="modal">
                            Cancelar
                        </button>
                        <button type="button" class="btn btn-danger fw-bold px-3 py-2 rounded-3 d-flex align-items-center gap-2" data-bs-target="#modalDeleteStep2" data-bs-toggle="modal">
                            <span>Continuar a Confirmación Final (2/2)</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL 2: SEGUNDA CONFIRMACIÓN DEFINITIVA -->
        <div class="modal fade" id="modalDeleteStep2" tabindex="-1" aria-labelledby="modalDeleteStep2Label" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content rounded-4 border-0 shadow">
                    <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                        <div class="d-flex align-items-center gap-2 text-danger fw-bold fs-5" id="modalDeleteStep2Label">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                                <line x1="12" y1="9" x2="12" y2="13"></line>
                                <line x1="12" y1="17" x2="12.01" y2="17"></line>
                            </svg>
                            Confirmación Definitiva (Paso 2 de 2)
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>">
                        <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                        <input type="hidden" name="iinicia_delete_course" value="1">
                        <input type="hidden" name="confirm_step_1" value="1">
                        <input type="hidden" name="confirm_step_2" value="1">

                        <div class="modal-body px-4 py-3">
                            <div class="p-3 rounded-3 mb-3" style="background-color: #fef2f2; border: 1px solid #fecaca; color: #991b1b;">
                                <div class="fw-bold fs-6 mb-1">¡Esta acción no se puede deshacer!</div>
                                <div class="small">
                                    Se borrarán por completo la materia <strong>"<?php echo s($course->fullname); ?>"</strong>, todos los contenidos creados, calificaciones y desmatriculará a los <strong><?php echo count($enrolled_students); ?></strong> alumnos inscritos.
                                </div>
                            </div>
                            <p class="text-secondary small mb-0">
                                ¿Estás absolutamente seguro de proceder con el borrado permanente?
                            </p>
                        </div>
                        <div class="modal-footer border-top-0 pt-0 pb-4 px-4 d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-light border fw-semibold px-3 py-2 rounded-3 text-secondary" data-bs-dismiss="modal">
                                Cancelar
                            </button>
                            <button type="submit" class="btn btn-danger fw-bold px-4 py-2 rounded-3 d-flex align-items-center gap-2 shadow-sm" style="background-color: #dc2626; border: none;">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="3 6 5 6 21 6"></polyline>
                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                    <line x1="10" y1="11" x2="10" y2="17"></line>
                                    <line x1="14" y1="11" x2="14" y2="17"></line>
                                </svg>
                                <span>Sí, Eliminar Clase Definitivamente</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php
    echo $OUTPUT->footer();
    exit;
}

// =========================================================================
// VISTA MICROSOFT TEAMS - CLASE PARA PROFESORES Y ALUMNOS (MODO CLARO)
// =========================================================================
$current_channel = optional_param('channel', 'general', PARAM_ALPHA);
$current_tab = optional_param('tab', 'publicaciones', PARAM_ALPHA);
$current_task_id = optional_param('task_id', 0, PARAM_INT);
$current_exam_id = optional_param('exam_id', 0, PARAM_INT);
$exam_action = optional_param('action', 'list', PARAM_ALPHA);
$exam_student_id = optional_param('student_id', 0, PARAM_INT);
$channel_titles = [
    'general' => 'General',
    'dudas' => 'Dudas y Asesorías',
    'material' => 'Material y Recursos'
];
if (!array_key_exists($current_channel, $channel_titles)) {
    $current_channel = 'general';
}

// Determinar si el usuario actual es profesor
$is_teacher = false;
if (is_siteadmin()) {
    $is_teacher = true;
} else {
    $user_roles = get_user_roles($context, $USER->id);
    foreach ($user_roles as $r) {
        if ($r->roleid == 3 || $r->roleid == 4 || $r->roleid == 2 || $r->roleid == 1) {
            $is_teacher = true;
            break;
        }
    }
    if (!$is_teacher) {
        $approved_maestro = $DB->record_exists('iinicia_solicitudes', ['email' => $USER->email, 'requested_role' => 'maestro', 'status' => 'aprobado']);
        if ($approved_maestro) {
            $is_teacher = true;
        }
    }
}

// 1. Procesar Acciones POST de Teams (Publicaciones, Respuestas y Archivos)
if (file_exists($CFG->dirroot . '/iinicia_supabase.php')) {
    require_once($CFG->dirroot . '/iinicia_supabase.php');
} else if (file_exists('/var/www/html/iinicia_supabase.php')) {
    require_once('/var/www/html/iinicia_supabase.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey()) {
    // 1.1 Nueva Publicación
    if (isset($_POST['iinicia_teams_new_post'])) {
        $title = trim(optional_param('post_title', '', PARAM_TEXT));
        $message = trim(required_param('post_message', PARAM_RAW));
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);
        
        $attachment = null;
        $attachment_url = null;
        if (!empty($_FILES['post_attachment']['tmp_name']) && is_uploaded_file($_FILES['post_attachment']['tmp_name'])) {
            $orig_name = clean_param($_FILES['post_attachment']['name'], PARAM_FILE);
            $ext = pathinfo($orig_name, PATHINFO_EXTENSION);
            $safe_name = 'post_' . $course->id . '_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
            $uploaddir = $CFG->dirroot . '/uploads/courses/';
            if (!is_dir($uploaddir)) {
                mkdir($uploaddir, 0777, true);
            }
            $target = $uploaddir . $safe_name;
            if (move_uploaded_file($_FILES['post_attachment']['tmp_name'], $target)) {
                $attachment = $orig_name;
                $attachment_url = $CFG->wwwroot . '/uploads/courses/' . $safe_name;

                // Registrar también en Compartido
                $sh = new stdClass();
                $sh->courseid = $course->id;
                $sh->channel = $post_channel;
                $sh->userid = $USER->id;
                $sh->filename = $orig_name;
                $sh->filesize = filesize($target);
                $sh->filetype = $_FILES['post_attachment']['type'];
                $sh->fileurl = $attachment_url;
                $sh->timecreated = time();
                $DB->insert_record('iinicia_shared_files', $sh);
            }
        }

        if (!empty($message)) {
            $p = new stdClass();
            $p->courseid = $course->id;
            $p->parentid = 0;
            $p->channel = $post_channel;
            $p->userid = $USER->id;
            $p->title = $title;
            $p->message = $message;
            $p->attachment = $attachment;
            $p->attachment_url = $attachment_url;
            $p->timecreated = time();
            $p->timemodified = time();
            $DB->insert_record('iinicia_posts', $p);
            if (function_exists('iinicia_supabase_sync_post')) {
                iinicia_supabase_sync_post($course->id, 0, $post_channel, $USER, $message, $attachment_url, $attachment);
            }
        }

        redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'publicaciones']));
        exit;
    }

    // 1.2 Responder a Publicación
    if (isset($_POST['iinicia_teams_reply_post'])) {
        $parentid = required_param('parent_id', PARAM_INT);
        $message = trim(required_param('reply_message', PARAM_RAW));
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);

        if (!empty($message)) {
            $p = new stdClass();
            $p->courseid = $course->id;
            $p->parentid = $parentid;
            $p->channel = $post_channel;
            $p->userid = $USER->id;
            $p->title = '';
            $p->message = $message;
            $p->attachment = null;
            $p->attachment_url = null;
            $p->timecreated = time();
            $p->timemodified = time();
            $DB->insert_record('iinicia_posts', $p);
            if (function_exists('iinicia_supabase_sync_post')) {
                iinicia_supabase_sync_post($course->id, 0, $post_channel, $USER, $message, $attachment_url, $attachment);
            }
        }

        redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'publicaciones']));
        exit;
    }

    // 1.3 Subir Archivo a Compartido
    if (isset($_POST['iinicia_teams_upload_file'])) {
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);
        if (!empty($_FILES['shared_file']['tmp_name']) && is_uploaded_file($_FILES['shared_file']['tmp_name'])) {
            $orig_name = clean_param($_FILES['shared_file']['name'], PARAM_FILE);
            $ext = pathinfo($orig_name, PATHINFO_EXTENSION);
            $safe_name = 'shared_' . $course->id . '_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
            $uploaddir = $CFG->dirroot . '/uploads/courses/';
            if (!is_dir($uploaddir)) {
                mkdir($uploaddir, 0777, true);
            }
            $target = $uploaddir . $safe_name;
            $size = filesize($_FILES['shared_file']['tmp_name']);
            $type = $_FILES['shared_file']['type'];
            if (move_uploaded_file($_FILES['shared_file']['tmp_name'], $target)) {
                $sh = new stdClass();
                $sh->courseid = $course->id;
                $sh->channel = $post_channel;
                $sh->userid = $USER->id;
                $sh->filename = $orig_name;
                $sh->filesize = $size;
                $sh->filetype = $type;
                $sh->fileurl = $CFG->wwwroot . '/uploads/courses/' . $safe_name;
                $sh->timecreated = time();
                $DB->insert_record('iinicia_shared_files', $sh);
            }
        }
        redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'compartido']));
        exit;
    }

    // 1.4 Crear Tarea (Profesor)
    if (isset($_POST['iinicia_teams_create_task']) && $is_teacher) {
        $task_title = trim(required_param('task_title', PARAM_TEXT));
        $task_desc = trim(optional_param('task_description', '', PARAM_RAW));
        $task_points = optional_param('task_points', 100, PARAM_INT);
        $task_duedate_str = optional_param('task_duedate', '', PARAM_TEXT);
        $task_duedate = !empty($task_duedate_str) ? strtotime($task_duedate_str) : (time() + 7 * 86400);
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);

        $attachment = null;
        $attachment_url = null;
        if (!empty($_FILES['task_attachment']['tmp_name']) && is_uploaded_file($_FILES['task_attachment']['tmp_name'])) {
            $orig_name = clean_param($_FILES['task_attachment']['name'], PARAM_FILE);
            $ext = pathinfo($orig_name, PATHINFO_EXTENSION);
            $safe_name = 'task_' . $course->id . '_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
            $uploaddir = $CFG->dirroot . '/uploads/courses/';
            if (!is_dir($uploaddir)) {
                mkdir($uploaddir, 0777, true);
            }
            $target = $uploaddir . $safe_name;
            if (move_uploaded_file($_FILES['task_attachment']['tmp_name'], $target)) {
                $attachment = $orig_name;
                $attachment_url = $CFG->wwwroot . '/uploads/courses/' . $safe_name;
            }
        }

        $t = new stdClass();
        $t->courseid = $course->id;
        $t->channel = $post_channel;
        $t->teacherid = $USER->id;
        $t->title = $task_title;
        $t->description = $task_desc;
        $t->attachment = $attachment;
        $t->attachment_url = $attachment_url;
        $t->duedate = $task_duedate;
        $t->points = $task_points;
        $t->timecreated = time();
        $t->timemodified = time();
        $new_task_id = $DB->insert_record('iinicia_tasks', $t);
        if (function_exists('iinicia_supabase_sync_task')) {
            iinicia_supabase_sync_task($course->id, $post_channel, $USER, $task_title, $task_desc, $task_duedate, $task_points, $attachment_url, $attachment);
        }

        redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'tareas', 'task_id' => $new_task_id]));
        exit;
    }

    // 1.5 Entregar Tarea (Alumno)
    if (isset($_POST['iinicia_teams_submit_task'])) {
        $task_id = required_param('task_id', PARAM_INT);
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);
        $sub_type = optional_param('submission_type', 'file', PARAM_ALPHA);
        $sub_link = trim(optional_param('submission_link', '', PARAM_URL));
        
        $content = null;
        $fileurl = null;

        if ($sub_type === 'link') {
            $content = $sub_link;
            $fileurl = $sub_link;
        } else {
            if (!empty($_FILES['submission_file']['tmp_name']) && is_uploaded_file($_FILES['submission_file']['tmp_name'])) {
                $orig_name = clean_param($_FILES['submission_file']['name'], PARAM_FILE);
                $ext = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));
                $safe_name = 'sub_' . $course->id . '_' . $task_id . '_' . $USER->id . '_' . time() . '.' . $ext;
                $uploaddir = $CFG->dirroot . '/uploads/courses/';
                if (!is_dir($uploaddir)) {
                    mkdir($uploaddir, 0777, true);
                }
                $target = $uploaddir . $safe_name;
                if (move_uploaded_file($_FILES['submission_file']['tmp_name'], $target)) {
                    $content = $orig_name;
                    $fileurl = $CFG->wwwroot . '/uploads/courses/' . $safe_name;
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) {
                        $sub_type = 'image';
                    } else {
                        $sub_type = 'file';
                    }
                }
            }
        }

        if (!empty($content) || !empty($fileurl)) {
            $existing = $DB->get_record('iinicia_task_submissions', ['taskid' => $task_id, 'userid' => $USER->id]);
            if ($existing) {
                $existing->submission_type = $sub_type;
                $existing->content = $content;
                $existing->fileurl = $fileurl;
                $existing->status = 'submitted';
                $existing->timemodified = time();
                $DB->update_record('iinicia_task_submissions', $existing);
            } else {
                $sub = new stdClass();
                $sub->taskid = $task_id;
                $sub->userid = $USER->id;
                $sub->submission_type = $sub_type;
                $sub->content = $content;
                $sub->fileurl = $fileurl;
                $sub->status = 'submitted';
                $sub->grade = null;
                $sub->feedback = null;
                $sub->timecreated = time();
                $sub->timemodified = time();
                $DB->insert_record('iinicia_task_submissions', $sub);
            }
            if (function_exists('iinicia_supabase_sync_submission')) {
                iinicia_supabase_sync_submission($task_id, $USER, $content, $fileurl, $orig_name ?? $content);
            }
        }

        redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'tareas', 'task_id' => $task_id]));
        exit;
    }

    // 1.6 Deshacer Entrega (Alumno)
    if (isset($_POST['iinicia_teams_unsubmit_task'])) {
        $task_id = required_param('task_id', PARAM_INT);
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);
        $existing = $DB->get_record('iinicia_task_submissions', ['taskid' => $task_id, 'userid' => $USER->id]);
        if ($existing && $existing->status !== 'graded') {
            $DB->delete_records('iinicia_task_submissions', ['id' => $existing->id]);
        }
        redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'tareas', 'task_id' => $task_id]));
        exit;
    }

    // 1.7 Calificar Entrega (Profesor)
    if (isset($_POST['iinicia_teams_grade_submission']) && $is_teacher) {
        $submission_id = required_param('submission_id', PARAM_INT);
        $task_id = required_param('task_id', PARAM_INT);
        $grade = trim(optional_param('grade', '', PARAM_TEXT));
        $feedback = trim(optional_param('feedback', '', PARAM_RAW));
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);

        $sub = $DB->get_record('iinicia_task_submissions', ['id' => $submission_id]);
        if ($sub) {
            $sub->grade = $grade;
            $sub->feedback = $feedback;
            $sub->status = 'graded';
            $sub->timemodified = time();
            $DB->update_record('iinicia_task_submissions', $sub);
        }

        redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'tareas', 'task_id' => $task_id]));
        exit;
    }

    // 1.8 Crear Examen (Profesor)
    if (isset($_POST['iinicia_teams_create_exam']) && $is_teacher) {
        $exam_title = trim(required_param('exam_title', PARAM_TEXT));
        $exam_desc = trim(optional_param('exam_description', '', PARAM_RAW));
        $exam_duedate_str = optional_param('exam_duedate', '', PARAM_TEXT);
        $exam_duedate = !empty($exam_duedate_str) ? strtotime($exam_duedate_str) : (time() + 7 * 86400);
        $questions_raw = optional_param('questions_json', '', PARAM_RAW);
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);

        $questions = json_decode($questions_raw, true);
        if (!is_array($questions) || empty($questions)) {
            $questions = [
                [
                    'id' => 1,
                    'type' => 'opcion_multiple',
                    'text' => 'Pregunta de opción múltiple inicial',
                    'points' => 50,
                    'options' => ['Opción A (Correcta)', 'Opción B', 'Opción C', 'Opción D'],
                    'correct' => 0
                ],
                [
                    'id' => 2,
                    'type' => 'abierta',
                    'text' => 'Describe detalladamente tu propuesta o desarrollo técnico.',
                    'points' => 50
                ]
            ];
        }

        $total_pts = 0;
        foreach ($questions as $q) {
            $total_pts += floatval($q['points'] ?? 0);
        }
        if ($total_pts <= 0) $total_pts = 100;

        $e = new stdClass();
        $e->courseid = $course->id;
        $e->title = $exam_title;
        $e->description = $exam_desc;
        $e->duedate = $exam_duedate;
        $e->questions = json_encode($questions, JSON_UNESCAPED_UNICODE);
        $e->total_points = $total_pts;
        $e->createdby = $USER->id;
        $e->timecreated = time();
        $e->timemodified = time();
        $new_exam_id = $DB->insert_record('iinicia_examenes', $e);

        redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'examenes']));
        exit;
    }

    // 1.9 Eliminar Examen (Profesor)
    if (isset($_POST['iinicia_teams_delete_exam']) && $is_teacher) {
        $del_exam_id = required_param('exam_id', PARAM_INT);
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);
        $DB->delete_records('iinicia_examenes', ['id' => $del_exam_id, 'courseid' => $course->id]);
        $DB->delete_records('iinicia_examen_intentos', ['examid' => $del_exam_id]);
        redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'examenes']));
        exit;
    }

    // 1.10 Presentar / Enviar Respuestas de Examen (Alumno)
    if (isset($_POST['iinicia_teams_submit_exam'])) {
        $sub_exam_id = required_param('exam_id', PARAM_INT);
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);

        $exam = $DB->get_record('iinicia_examenes', ['id' => $sub_exam_id, 'courseid' => $course->id]);
        if ($exam) {
            $questions = json_decode($exam->questions, true) ?: [];
            $answers = [];
            $auto_score = 0;
            $has_open = false;

            foreach ($questions as $q) {
                $qid = $q['id'];
                $qtype = $q['type'];
                $qpoints = floatval($q['points'] ?? 0);

                if ($qtype === 'opcion_multiple') {
                    $selected = isset($_POST['answer_mc_' . $qid]) ? intval($_POST['answer_mc_' . $qid]) : -1;
                    $is_corr = ($selected === intval($q['correct']));
                    $earned = $is_corr ? $qpoints : 0;
                    $auto_score += $earned;
                    $answers[$qid] = [
                        'type' => 'opcion_multiple',
                        'selected' => $selected,
                        'correct' => intval($q['correct']),
                        'is_correct' => $is_corr,
                        'points_earned' => $earned,
                        'max_points' => $qpoints
                    ];
                } else {
                    $has_open = true;
                    $open_text = trim(optional_param('answer_open_' . $qid, '', PARAM_RAW));
                    $answers[$qid] = [
                        'type' => 'abierta',
                        'student_text' => $open_text,
                        'points_earned' => 0,
                        'max_points' => $qpoints,
                        'status' => 'revision_pendiente',
                        'comment' => ''
                    ];
                }
            }

            $attempt_status = $has_open ? 'revision_pendiente' : 'calificado';

            $existing_att = $DB->get_record('iinicia_examen_intentos', ['examid' => $exam->id, 'userid' => $USER->id]);
            if ($existing_att) {
                $existing_att->answers = json_encode($answers, JSON_UNESCAPED_UNICODE);
                $existing_att->score = $auto_score;
                $existing_att->total_points = $exam->total_points;
                $existing_att->status = $attempt_status;
                $existing_att->timemodified = time();
                $DB->update_record('iinicia_examen_intentos', $existing_att);
            } else {
                $att = new stdClass();
                $att->examid = $exam->id;
                $att->courseid = $course->id;
                $att->userid = $USER->id;
                $att->answers = json_encode($answers, JSON_UNESCAPED_UNICODE);
                $att->score = $auto_score;
                $att->total_points = $exam->total_points;
                $att->status = $attempt_status;
                $att->teacher_feedback = '';
                $att->timecreated = time();
                $att->timemodified = time();
                $att->gradedby = null;
                $DB->insert_record('iinicia_examen_intentos', $att);
            }

            redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'examenes', 'exam_id' => $exam->id, 'action' => 'results']));
            exit;
        }
    }

    // 1.11 Calificar Intento de Examen (Profesor)
    if (isset($_POST['iinicia_teams_grade_exam_attempt']) && $is_teacher) {
        $attempt_id = required_param('attempt_id', PARAM_INT);
        $exam_id = required_param('exam_id', PARAM_INT);
        $feedback = trim(optional_param('teacher_feedback', '', PARAM_RAW));
        $post_channel = optional_param('post_channel', 'general', PARAM_ALPHA);

        $att = $DB->get_record('iinicia_examen_intentos', ['id' => $attempt_id]);
        $exam = $DB->get_record('iinicia_examenes', ['id' => $exam_id]);

        if ($att && $exam) {
            $questions = json_decode($exam->questions, true) ?: [];
            $answers = json_decode($att->answers, true) ?: [];
            $final_score = 0;

            foreach ($questions as $q) {
                $qid = $q['id'];
                $qtype = $q['type'];
                $qpoints = floatval($q['points'] ?? 0);

                if ($qtype === 'opcion_multiple') {
                    $final_score += floatval($answers[$qid]['points_earned'] ?? 0);
                } else {
                    $manual_pts = isset($_POST['open_score_' . $qid]) ? floatval($_POST['open_score_' . $qid]) : 0;
                    $manual_pts = max(0, min($qpoints, $manual_pts));
                    $q_comment = trim(optional_param('open_comment_' . $qid, '', PARAM_TEXT));

                    $answers[$qid]['points_earned'] = $manual_pts;
                    $answers[$qid]['status'] = 'calificado';
                    $answers[$qid]['comment'] = $q_comment;
                    $final_score += $manual_pts;
                }
            }

            $att->answers = json_encode($answers, JSON_UNESCAPED_UNICODE);
            $att->score = $final_score;
            $att->status = 'calificado';
            $att->teacher_feedback = $feedback;
            $att->timemodified = time();
            $att->gradedby = $USER->id;
            $DB->update_record('iinicia_examen_intentos', $att);

            redirect(new moodle_url('/course/view.php', ['id' => $course->id, 'channel' => $post_channel, 'tab' => 'examenes', 'exam_id' => $exam_id, 'action' => 'review']));
            exit;
        }
    }
}

// 2. Obtener portada del curso
$courseobj = new core_course_list_element($course);
$current_img_url = '';
foreach ($courseobj->get_course_overviewfiles() as $file) {
    if ($file->is_valid_image()) {
        $current_img_url = moodle_url::make_file_url(
            '/pluginfile.php',
            '/' . $file->get_contextid() . '/' . $file->get_component() . '/' .
            $file->get_filearea() . $file->get_filepath() . $file->get_filename(),
            false
        )->out();
        break;
    }
}

// 3. Consultar publicaciones principales del canal
$main_posts = $DB->get_records_sql("
    SELECT p.*, u.firstname, u.lastname, u.email
    FROM {iinicia_posts} p
    JOIN {user} u ON u.id = p.userid
    WHERE p.courseid = :cid AND p.parentid = 0 AND p.channel = :channel
    ORDER BY p.timecreated ASC
", ['cid' => $course->id, 'channel' => $current_channel]);

// 4. Consultar respuestas de publicaciones
$replies = $DB->get_records_sql("
    SELECT p.*, u.firstname, u.lastname, u.email
    FROM {iinicia_posts} p
    JOIN {user} u ON u.id = p.userid
    WHERE p.courseid = :cid AND p.parentid > 0
    ORDER BY p.timecreated ASC
", ['cid' => $course->id]);

$replies_by_parent = [];
foreach ($replies as $r) {
    $replies_by_parent[$r->parentid][] = $r;
}

// 5. Consultar archivos compartidos
$shared_files = $DB->get_records_sql("
    SELECT f.*, u.firstname, u.lastname, u.email
    FROM {iinicia_shared_files} f
    JOIN {user} u ON u.id = f.userid
    WHERE f.courseid = :cid
    ORDER BY f.timecreated DESC
", ['cid' => $course->id]);

// 6. Consultar Tareas del curso
$course_tasks = $DB->get_records_sql("
    SELECT t.*, u.firstname, u.lastname
    FROM {iinicia_tasks} t
    JOIN {user} u ON u.id = t.teacherid
    WHERE t.courseid = :cid
    ORDER BY t.duedate ASC, t.timecreated DESC
", ['cid' => $course->id]);

// Consultar todas las entregas de tareas del curso
$all_task_subs = $DB->get_records_sql("
    SELECT s.*, u.firstname, u.lastname, u.email
    FROM {iinicia_task_submissions} s
    JOIN {user} u ON u.id = s.userid
    WHERE s.taskid IN (SELECT id FROM {iinicia_tasks} WHERE courseid = :cid)
", ['cid' => $course->id]);

$subs_by_task = [];
foreach ($all_task_subs as $s) {
    $subs_by_task[$s->taskid][$s->userid] = $s;
}

// 7. Consultar Exámenes del curso
$course_exams = $DB->get_records_sql("
    SELECT e.*, u.firstname, u.lastname
    FROM {iinicia_examenes} e
    JOIN {user} u ON u.id = e.createdby
    WHERE e.courseid = :cid
    ORDER BY e.duedate ASC, e.timecreated DESC
", ['cid' => $course->id]);

// Consultar intentos de exámenes
$all_exam_attempts = $DB->get_records_sql("
    SELECT a.*, u.firstname, u.lastname, u.email
    FROM {iinicia_examen_intentos} a
    JOIN {user} u ON u.id = a.userid
    WHERE a.courseid = :cid
    ORDER BY a.timemodified DESC
", ['cid' => $course->id]);

$attempts_by_exam = [];
foreach ($all_exam_attempts as $att) {
    $attempts_by_exam[$att->examid][$att->userid] = $att;
}

// Lista de alumnos matriculados para conteo y revisión
$enrolled_users_all = get_enrolled_users($context);
$course_students_list = [];
foreach ($enrolled_users_all as $u) {
    $uroles = get_user_roles($context, $u->id);
    $is_u_teacher = false;
    foreach ($uroles as $ur) {
        if ($ur->roleid == 3 || $ur->roleid == 4 || $ur->roleid == 2 || $ur->roleid == 1) {
            $is_u_teacher = true;
            break;
        }
    }
    if (!$is_u_teacher && !is_siteadmin($u->id)) {
        $course_students_list[$u->id] = $u;
    }
}
$total_students = count($course_students_list);

// Función helper para rol
function iinicia_user_role_label($uid, $ctx) {
    $roles = get_user_roles($ctx, $uid);
    foreach ($roles as $r) {
        if ($r->roleid == 3 || $r->roleid == 4 || $r->roleid == 2) {
            return '<span class="badge rounded-pill fw-semibold" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.72rem;">Profesor</span>';
        }
    }
    return '<span class="badge rounded-pill fw-semibold" style="background-color: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; font-size: 0.72rem;">Alumno</span>';
}

$curr_words = preg_split('/\s+/', trim(fullname($USER)));
$curr_user_initials = strtoupper(substr($curr_words[0] ?? 'U', 0, 1) . substr($curr_words[1] ?? 'S', 0, 1));
$curr_role_name = $is_teacher ? 'Docente' : 'Estudiante';
$curr_role_color = $is_teacher ? 'background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe;' : 'background-color: #ecfdf5; color: #059669; border: 1px solid #a7f3d0;';
?>

<style>
/* Quitar completamente el espacio vacío entre la navbar superior y el aula virtual */
body.path-course-view #page.drawers {
    padding-top: 0.35rem !important;
    padding-left: 0.75rem !important;
    padding-right: 0.75rem !important;
    margin-top: 55px !important;
}

body.path-course-view #topofscroll,
body.path-course-view #page.drawers .main-inner,
body.path-course-view.limitedwidth #page.drawers .main-inner {
    margin-top: 0 !important;
    margin-bottom: 0 !important;
    padding-top: 0 !important;
    padding-bottom: 0 !important;
    border-top: none !important;
}

body.path-course-view .drawer-toggles,
body.path-course-view #page-header,
body.path-course-view .header-maxwidth,
body.path-course-view .secondary-navigation,
body.path-course-view [data-region="secondary-navigation"] {
    display: none !important;
    height: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
}

body.path-course-view #page-content,
body.path-course-view #region-main-box,
body.path-course-view #region-main {
    margin-top: 0 !important;
    padding-top: 0 !important;
}

.iinicia-teams-wrapper {
    margin-top: 0 !important;
    padding-top: 0 !important;
}

/* Modern Minimalist Teams Styling */
.iinicia-teams-container {
    background-color: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 1.15rem;
    overflow: hidden;
    box-shadow: 0 8px 30px rgba(0, 0, 0, 0.04);
    width: 100% !important;
    min-height: calc(100vh - 100px) !important;
}

.iinicia-teams-sidebar {
    width: 290px;
    min-width: 290px;
    background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
    border-right: 1px solid #e2e8f0;
    transition: all 0.2s ease;
}

.iinicia-back-btn {
    font-size: 0.8rem;
    background-color: #ffffff;
    border: 1px solid #e2e8f0;
    color: #475569;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
}
.iinicia-back-btn:hover {
    background-color: #ffffff;
    color: #1d4ed8;
    border-color: #bfdbfe;
    transform: translateX(-3px);
    box-shadow: 0 3px 8px rgba(37, 99, 235, 0.1);
}

.iinicia-channel-link {
    color: #475569;
    font-size: 0.88rem;
    padding: 0.65rem 0.85rem;
    border-radius: 0.65rem;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    position: relative;
    border: 1px solid transparent;
}
.iinicia-channel-link:hover {
    background-color: #ffffff;
    color: #0f172a;
    border-color: #e2e8f0;
    transform: translateX(3px);
}
.iinicia-channel-link.active {
    background-color: #ffffff !important;
    color: #1d4ed8 !important;
    font-weight: 700;
    border-color: #bfdbfe !important;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.06);
}
.iinicia-channel-link.active::before {
    content: '';
    position: absolute;
    left: -3px;
    top: 22%;
    bottom: 22%;
    width: 3.5px;
    border-radius: 4px;
    background-color: #2563eb;
}

.iinicia-teams-tab {
    padding: 0.85rem 1.15rem;
    font-weight: 600;
    color: #64748b;
    border-bottom: 2.5px solid transparent;
    cursor: pointer;
    text-decoration: none !important;
    font-size: 0.9rem;
    transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    border-radius: 0.5rem 0.5rem 0 0;
}
.iinicia-teams-tab:hover {
    color: #0f172a;
    background-color: #f8fafc;
}
.iinicia-teams-tab.active {
    color: #1d4ed8 !important;
    border-bottom-color: #2563eb !important;
    font-weight: 700;
}

.iinicia-welcome-hero {
    background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
    border: 1px solid #e2e8f0;
    border-radius: 1rem;
    padding: 2.25rem 2rem;
    box-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.03);
    position: relative;
    overflow: hidden;
}
.iinicia-welcome-hero::after {
    content: '';
    position: absolute;
    top: -40px;
    right: -40px;
    width: 160px;
    height: 160px;
    background: radial-gradient(circle, rgba(59, 130, 246, 0.08) 0%, rgba(59, 130, 246, 0) 70%);
    pointer-events: none;
}

.iinicia-composer-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 1rem;
    box-shadow: 0 4px 22px -3px rgba(15, 23, 42, 0.06);
    overflow: hidden;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;
}
.iinicia-composer-card:focus-within {
    border-color: #93c5fd;
    box-shadow: 0 8px 28px -4px rgba(37, 99, 235, 0.12);
}
.iinicia-composer-header {
    background: #f8fafc;
    border-bottom: 1px solid #f1f5f9;
    padding: 0.85rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.iinicia-composer-footer {
    background: #f8fafc;
    border-top: 1px solid #f1f5f9;
    padding: 0.75rem 1.25rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.pulse-dot-live {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background-color: #10b981;
    box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
    animation: iiniciaPulseLive 2s infinite;
}
@keyframes iiniciaPulseLive {
    0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
    70% { transform: scale(1); box-shadow: 0 0 0 5px rgba(16, 185, 129, 0); }
    100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
}
</style>

<div class="iinicia-teams-wrapper p-0 m-0 w-100">
    <div class="iinicia-teams-container d-flex flex-column flex-md-row iinicia-anim-fade">
        <!-- SIDEBAR IZQUIERDA: INFORMACIÓN Y CANALES DEL EQUIPO -->
        <div class="iinicia-teams-sidebar p-3 d-flex flex-column">
            <!-- Regresar a Clases -->
            <a href="/my/" class="btn btn-sm btn-light border mb-3 iinicia-back-btn d-inline-flex align-items-center gap-1.5 fw-semibold px-2.5 py-1.5 rounded-3 align-self-start">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                <span>Volver a mis Clases</span>
            </a>

            <!-- Header de la Clase / Equipo -->
            <div class="d-flex align-items-center gap-2.5 mb-3.5 pb-3 border-bottom">
                <?php if (!empty($current_img_url)): ?>
                    <img src="<?php echo $current_img_url; ?>" alt="Portada" style="width: 46px; height: 46px; min-width: 46px; border-radius: 0.65rem; object-fit: cover; border: 1px solid #cbd5e1; box-shadow: 0 2px 6px rgba(0,0,0,0.05);">
                <?php else: ?>
                    <div class="d-flex align-items-center justify-content-center text-white fw-bold rounded-3 shadow-xs" style="width: 46px; height: 46px; min-width: 46px; background: linear-gradient(135deg, #3b82f6, #1d4ed8); font-size: 1rem;">
                        <?php echo strtoupper(substr($course->shortname, 0, 2)); ?>
                    </div>
                <?php endif; ?>
                <div class="overflow-hidden" style="min-width: 0;">
                    <div class="fw-bold text-dark text-truncate" style="font-size: 0.95rem;" title="<?php echo s($course->fullname); ?>">
                        <?php echo s($course->fullname); ?>
                    </div>
                    <div class="d-inline-block mt-0.5" style="background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; font-size: 0.68rem; font-weight: 700; padding: 1px 6px; border-radius: 4px; letter-spacing: 0.03em;">
                        <?php echo s($course->shortname); ?>
                    </div>
                </div>
            </div>

            <!-- Navegación de Canales Principales -->
            <div class="d-flex align-items-center justify-content-between mb-2 px-1">
                <span class="text-uppercase fw-bold" style="font-size: 0.72rem; color: #64748b; letter-spacing: 0.06em;">
                    Canales Principales
                </span>
                <span class="badge bg-light text-muted fw-semibold rounded-pill" style="font-size: 0.68rem;">3 canales</span>
            </div>
            <div class="d-flex flex-column gap-1.5">
                <a href="?id=<?php echo $course->id; ?>&channel=general&tab=<?php echo $current_tab; ?>" class="iinicia-channel-link d-flex align-items-center gap-2.5 text-decoration-none <?php echo $current_channel === 'general' ? 'active' : ''; ?>">
                    <span class="d-flex align-items-center justify-content-center rounded-2 fw-bold" style="width: 24px; height: 24px; min-width: 24px; background-color: rgba(37, 99, 235, 0.1); color: #2563eb; font-size: 0.85rem;">#</span>
                    <div style="min-width: 0;">
                        <div class="fw-semibold text-truncate" style="font-size: 0.88rem;">General</div>
                        <div class="text-muted text-truncate" style="font-size: 0.7rem;">Anuncios y avisos</div>
                    </div>
                </a>
                <a href="?id=<?php echo $course->id; ?>&channel=dudas&tab=<?php echo $current_tab; ?>" class="iinicia-channel-link d-flex align-items-center gap-2.5 text-decoration-none <?php echo $current_channel === 'dudas' ? 'active' : ''; ?>">
                    <span class="d-flex align-items-center justify-content-center rounded-2 fw-bold" style="width: 24px; height: 24px; min-width: 24px; background-color: rgba(124, 58, 237, 0.1); color: #7c3aed; font-size: 0.85rem;">#</span>
                    <div style="min-width: 0;">
                        <div class="fw-semibold text-truncate" style="font-size: 0.88rem;">Dudas y Asesorías</div>
                        <div class="text-muted text-truncate" style="font-size: 0.7rem;">Preguntas al docente</div>
                    </div>
                </a>
                <a href="?id=<?php echo $course->id; ?>&channel=material&tab=<?php echo $current_tab; ?>" class="iinicia-channel-link d-flex align-items-center gap-2.5 text-decoration-none <?php echo $current_channel === 'material' ? 'active' : ''; ?>">
                    <span class="d-flex align-items-center justify-content-center rounded-2 fw-bold" style="width: 24px; height: 24px; min-width: 24px; background-color: rgba(5, 150, 105, 0.1); color: #059669; font-size: 0.85rem;">#</span>
                    <div style="min-width: 0;">
                        <div class="fw-semibold text-truncate" style="font-size: 0.88rem;">Material y Recursos</div>
                        <div class="text-muted text-truncate" style="font-size: 0.7rem;">Lecturas y guías</div>
                    </div>
                </a>
            </div>

            <!-- Identidad del Usuario en el Aula -->
            <div class="mt-auto pt-3 border-top d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2 overflow-hidden">
                    <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-xs" style="width: 32px; height: 32px; min-width: 32px; background: linear-gradient(135deg, #1e3a8a, #2563eb); font-size: 0.75rem;">
                        <?php echo $curr_user_initials; ?>
                    </div>
                    <div class="overflow-hidden" style="min-width: 0;">
                        <div class="fw-bold text-dark text-truncate" style="font-size: 0.8rem;"><?php echo s(fullname($USER)); ?></div>
                        <div class="d-flex align-items-center gap-1">
                            <span class="pulse-dot-live"></span>
                            <span class="text-muted" style="font-size: 0.68rem;"><?php echo $curr_role_name; ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (is_siteadmin()): ?>
                <div class="pt-2">
                    <a href="/course/view.php?id=<?php echo $course->id; ?>" class="btn btn-sm btn-outline-secondary w-100 fw-semibold d-flex align-items-center justify-content-center gap-1.5 rounded-3" style="font-size: 0.75rem;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                        <span>Ajustes Admin</span>
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <!-- ÁREA CENTRAL: CANAL -->
        <div class="iinicia-teams-main flex-grow-1 d-flex flex-column" style="min-width: 0; background-color: #ffffff;">
            <!-- Barra Superior del Canal -->
            <div class="px-4 pt-3 pb-0 border-bottom d-flex align-items-center justify-content-between flex-wrap gap-3" style="background-color: #ffffff;">
                <div class="d-flex align-items-center gap-4 flex-wrap">
                    <div class="d-flex align-items-center gap-2 flex-nowrap py-1">
                        <span class="d-inline-flex align-items-center justify-content-center rounded-3 bg-primary bg-opacity-10 text-primary fw-bold" style="width: 32px; height: 32px; font-size: 1.1rem;">#</span>
                        <h4 class="fw-bold mb-0 text-dark text-nowrap" style="letter-spacing: -0.02em;"><?php echo $channel_titles[$current_channel]; ?></h4>
                    </div>

                    <!-- Pestañas Publicaciones / Compartido / Tareas / Exámenes / Editar Clase -->
                    <div class="d-flex align-items-center gap-1">
                        <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=publicaciones" class="iinicia-teams-tab <?php echo $current_tab === 'publicaciones' ? 'active' : ''; ?>">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                            <span>Publicaciones</span>
                        </a>
                        <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=compartido" class="iinicia-teams-tab <?php echo $current_tab === 'compartido' ? 'active' : ''; ?>">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>
                            <span>Compartido</span>
                        </a>
                        <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=tareas" class="iinicia-teams-tab <?php echo $current_tab === 'tareas' ? 'active' : ''; ?>">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect></svg>
                            <span>Tareas</span>
                        </a>
                        <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes" class="iinicia-teams-tab <?php echo $current_tab === 'examenes' ? 'active' : ''; ?>">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                            <span>Exámenes</span>
                        </a>
                        <?php if ($is_teacher): ?>
                            <a href="?id=<?php echo $course->id; ?>&tab=editar" class="iinicia-teams-tab <?php echo $current_tab === 'editar' ? 'active' : ''; ?>">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                                <span>Editar Clase</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div>
                    <div class="d-inline-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill shadow-xs" style="background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #047857; font-size: 0.75rem; font-weight: 700;">
                        <span class="pulse-dot-live"></span>
                        <span>Clase Activa</span>
                    </div>
                </div>
            </div>

            <!-- CONTENIDO DE LA PESTAÑA -->
            <div class="p-4 flex-grow-1 overflow-auto" style="background-color: #ffffff;">

                <!-- =========================================================
                     PESTAÑA 1: PUBLICACIONES (FEED + COMPOSER)
                     ========================================================= -->
                <?php if ($current_tab === 'publicaciones'): ?>
                    
                    <!-- Feed de Publicaciones -->
                    <div class="d-flex flex-column gap-3 mb-4">
                        <?php if (!empty($main_posts)): ?>
                            <?php foreach ($main_posts as $post): 
                                $author_words = preg_split('/\s+/', trim($post->firstname . ' ' . $post->lastname));
                                $author_initials = strtoupper(substr($author_words[0] ?? 'U', 0, 1) . substr($author_words[1] ?? 'S', 0, 1));
                                $post_replies = $replies_by_parent[$post->id] ?? [];
                                $is_img_attachment = false;
                                if (!empty($post->attachment_url)) {
                                    $ext = strtolower(pathinfo($post->attachment, PATHINFO_EXTENSION));
                                    $is_img_attachment = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif']);
                                }
                            ?>
                                <div class="iinicia-post-card iinicia-anim-fade-up">
                                    <!-- Cabecera del Post -->
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <div class="d-flex align-items-center gap-2.5">
                                            <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-xs" style="width: 38px; height: 38px; background-color: #1e40af; font-size: 0.825rem;">
                                                <?php echo $author_initials; ?>
                                            </div>
                                            <div>
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="fw-bold text-dark" style="font-size: 0.95rem;"><?php echo s($post->firstname . ' ' . $post->lastname); ?></span>
                                                    <?php echo iinicia_user_role_label($post->userid, $context); ?>
                                                </div>
                                                <div class="text-muted" style="font-size: 0.75rem;">
                                                    <?php echo userdate($post->timecreated, '%d de %B, %I:%M %p'); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Título y Mensaje -->
                                    <?php if (!empty($post->title)): ?>
                                        <h5 class="fw-bold mb-1 text-dark" style="font-size: 1.05rem;"><?php echo s($post->title); ?></h5>
                                    <?php endif; ?>
                                    <div class="text-secondary mb-3" style="font-size: 0.925rem; line-height: 1.55;">
                                        <?php echo nl2br(s($post->message)); ?>
                                    </div>

                                    <!-- Archivo / Imagen Adjunta -->
                                    <?php if (!empty($post->attachment_url)): ?>
                                        <div class="mb-3">
                                            <?php if ($is_img_attachment): ?>
                                                <div class="rounded-3 overflow-hidden border d-inline-block" style="max-width: 480px; max-height: 280px;">
                                                    <a href="<?php echo $post->attachment_url; ?>" target="_blank">
                                                        <img src="<?php echo $post->attachment_url; ?>" alt="Adjunto" style="width: 100%; height: auto; object-fit: contain; max-height: 280px;">
                                                    </a>
                                                </div>
                                            <?php else: ?>
                                                <a href="<?php echo $post->attachment_url; ?>" target="_blank" download class="btn btn-sm btn-light border d-inline-flex align-items-center gap-2 px-3 py-2 rounded-3 text-dark text-decoration-none shadow-xs" style="background-color: #f8fafc; font-size: 0.85rem;">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="12" y1="18" x2="12" y2="12"></line><line x1="9" y1="15" x2="15" y2="15"></line></svg>
                                                    <span class="fw-semibold"><?php echo s($post->attachment); ?></span>
                                                    <span class="text-muted small">📥 Descargar</span>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Lista de Respuestas -->
                                    <?php if (!empty($post_replies)): ?>
                                        <div class="d-flex flex-column gap-2 mb-3 ps-2 ps-md-4 border-start" style="border-color: #e2e8f0 !important;">
                                            <?php foreach ($post_replies as $reply): 
                                                $r_words = preg_split('/\s+/', trim($reply->firstname . ' ' . $reply->lastname));
                                                $r_initials = strtoupper(substr($r_words[0] ?? 'U', 0, 1) . substr($r_words[1] ?? 'S', 0, 1));
                                            ?>
                                                <div class="iinicia-reply-card">
                                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                                        <div class="d-flex align-items-center gap-2">
                                                            <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" style="width: 26px; height: 26px; background-color: #475569; font-size: 0.7rem;">
                                                                <?php echo $r_initials; ?>
                                                            </div>
                                                            <span class="fw-bold text-dark small"><?php echo s($reply->firstname . ' ' . $reply->lastname); ?></span>
                                                            <?php echo iinicia_user_role_label($reply->userid, $context); ?>
                                                        </div>
                                                        <span class="text-muted" style="font-size: 0.72rem;">
                                                            <?php echo userdate($reply->timecreated, '%d %b, %I:%M %p'); ?>
                                                        </span>
                                                    </div>
                                                    <div class="text-secondary small ps-4" style="line-height: 1.45;">
                                                        <?php echo nl2br(s($reply->message)); ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>

                                    <!-- Botón / Caja para Responder -->
                                    <div class="pt-2 border-top">
                                        <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>" class="d-flex align-items-center gap-2">
                                            <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                            <input type="hidden" name="iinicia_teams_reply_post" value="1">
                                            <input type="hidden" name="parent_id" value="<?php echo $post->id; ?>">
                                            <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">
                                            
                                            <input type="text" name="reply_message" class="form-control form-control-sm" placeholder="Escribe una respuesta para esta publicación..." required style="background-color: #f8fafc; border: 1px solid #cbd5e1; border-radius: 0.5rem; font-size: 0.85rem;">
                                            <button type="submit" class="btn btn-sm btn-outline-primary fw-semibold px-3 rounded-3" style="font-size: 0.825rem;">
                                                Responder
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <!-- Estado de Bienvenida Moderno y Minimalista -->
                            <div class="iinicia-welcome-hero text-center mb-2">
                                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3 shadow-xs" style="width: 58px; height: 58px; background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%); color: #2563eb; border: 1px solid #bfdbfe;">
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                                </div>
                                <h4 class="fw-bold mb-1.5 text-dark" style="letter-spacing: -0.02em;">¡Te damos la bienvenida al canal #<?php echo $channel_titles[$current_channel]; ?>! 👋</h4>
                                <p class="text-muted small mx-auto mb-3.5" style="max-width: 620px; font-size: 0.88rem; line-height: 1.55;">
                                    Espacio central de comunicación y trabajo colaborativo para <strong><?php echo s($course->fullname); ?></strong>. Comparte publicaciones, resuelve dudas con tus compañeros y mantente al día con los avisos del curso.
                                </p>
                                <div class="d-flex align-items-center justify-content-center flex-wrap gap-2">
                                    <span class="badge bg-white border text-secondary px-3 py-1.5 rounded-pill shadow-xs d-inline-flex align-items-center gap-1.5" style="font-size: 0.75rem;">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                                        <span>Avisos de clase</span>
                                    </span>
                                    <span class="badge bg-white border text-secondary px-3 py-1.5 rounded-pill shadow-xs d-inline-flex align-items-center gap-1.5" style="font-size: 0.75rem;">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#059669" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                                        <span>Dudas y respuestas</span>
                                    </span>
                                    <span class="badge bg-white border text-secondary px-3 py-1.5 rounded-pill shadow-xs d-inline-flex align-items-center gap-1.5" style="font-size: 0.75rem;">
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#7c3aed" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"></path></svg>
                                        <span>Archivos y recursos</span>
                                    </span>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- CAJA DE NUEVA PUBLICACIÓN AL PIE (COMPOSER ELEVADO Y MINIMALISTA) -->
                    <div class="iinicia-composer-card mt-3">
                        <div class="iinicia-composer-header">
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-xs" style="width: 28px; height: 28px; background: linear-gradient(135deg, #1e40af, #2563eb); font-size: 0.75rem;">
                                    <?php echo $curr_user_initials; ?>
                                </div>
                                <div class="d-flex align-items-center gap-1.5 flex-wrap">
                                    <span class="fw-bold text-dark small">Publicando como <?php echo s(fullname($USER)); ?></span>
                                    <span class="badge rounded-pill fw-semibold" style="<?php echo $curr_role_color; ?> font-size: 0.68rem; padding: 0.15rem 0.5rem;"><?php echo $curr_role_name; ?></span>
                                </div>
                            </div>
                            <div class="d-none d-sm-flex align-items-center gap-1 text-muted small" style="font-size: 0.75rem;">
                                <span class="badge bg-light text-secondary rounded-pill border">Canal #<?php echo $channel_titles[$current_channel]; ?></span>
                            </div>
                        </div>
                        <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>" enctype="multipart/form-data">
                            <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                            <input type="hidden" name="iinicia_teams_new_post" value="1">
                            <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">

                            <div class="p-3.5">
                                <div class="mb-2.5">
                                    <input type="text" name="post_title" class="form-control form-control-sm fw-bold border-0 bg-light px-3 py-2" placeholder="Título o tema de la publicación (opcional)..." style="border-radius: 0.5rem; font-size: 0.925rem; color: #0f172a;">
                                </div>
                                <div>
                                    <textarea name="post_message" class="form-control border-0 bg-white px-3 py-2" rows="3" placeholder="Escribe tu mensaje, aviso o consulta para toda la clase aquí..." required style="border-radius: 0.5rem; font-size: 0.9rem; resize: vertical; min-height: 85px;"></textarea>
                                </div>
                            </div>

                            <div class="iinicia-composer-footer">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <label class="btn btn-sm btn-white border d-inline-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill text-secondary mb-0 shadow-xs" style="cursor: pointer; font-size: 0.8rem; background: #ffffff;">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"></path></svg>
                                        <span id="attachment_label">Adjuntar archivo o imagen</span>
                                        <input type="file" name="post_attachment" id="post_attachment_input" style="display: none;" onchange="document.getElementById('attachment_label').textContent = this.files[0] ? this.files[0].name : 'Adjuntar archivo o imagen';">
                                    </label>
                                    <span class="text-muted small d-none d-md-inline" style="font-size: 0.72rem;">Soporta imágenes, PDFs y documentos</span>
                                </div>
                                <button type="submit" class="btn btn-primary fw-bold px-4 py-2 rounded-pill d-flex align-items-center gap-2 shadow-sm" style="background-color: #2563eb; border: none; font-size: 0.875rem; transition: transform 0.15s ease, box-shadow 0.15s ease;">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                                    <span>Publicar en el canal</span>
                                </button>
                            </div>
                        </form>
                    </div>

                <!-- =========================================================
                     PESTAÑA 2: COMPARTIDO (ARCHIVOS, IMÁGENES Y RECURSOS)
                     ========================================================= -->
                <?php elseif ($current_tab === 'compartido'): ?>

                    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
                        <div>
                            <h5 class="fw-bold mb-0 text-dark">Archivos y Materiales Compartidos</h5>
                            <p class="text-muted small mb-0">Imágenes, documentos y recursos subidos por profesores y alumnos de esta materia.</p>
                        </div>
                        <button type="button" class="btn btn-primary fw-bold px-3.5 py-2 rounded-3 d-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalUploadSharedFile" style="background-color: #2563eb; border: none; font-size: 0.875rem;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                            <span>Subir Archivo o Imagen</span>
                        </button>
                    </div>

                    <?php if (!empty($shared_files)): ?>
                        <div class="table-responsive rounded-3 overflow-hidden" style="border: 1px solid #e2e8f0;">
                            <table class="table table-hover align-middle mb-0" style="font-size: 0.875rem;">
                                <thead style="background-color: #f8fafc; color: #475569; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em;">
                                    <tr>
                                        <th class="ps-3 py-2.5">Nombre del Archivo</th>
                                        <th class="py-2.5">Subido por</th>
                                        <th class="py-2.5">Fecha</th>
                                        <th class="py-2.5">Tamaño</th>
                                        <th class="text-end pe-3 py-2.5">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($shared_files as $f): 
                                        $f_size = $f->filesize > 1048576 ? round($f->filesize / 1048576, 1) . ' MB' : round($f->filesize / 1024, 0) . ' KB';
                                        $ext = strtolower(pathinfo($f->filename, PATHINFO_EXTENSION));
                                        $is_img = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif']);
                                    ?>
                                        <tr>
                                            <td class="ps-3 py-3">
                                                <div class="d-flex align-items-center gap-2.5">
                                                    <div class="d-flex align-items-center justify-content-center rounded-2" style="width: 34px; height: 34px; min-width: 34px; background-color: #eff6ff; color: #2563eb;">
                                                        <?php if ($is_img): ?>
                                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                                        <?php elseif ($ext === 'pdf'): ?>
                                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                                                        <?php else: ?>
                                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"></path><polyline points="13 2 13 9 20 9"></polyline></svg>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div>
                                                        <a href="<?php echo $f->fileurl; ?>" target="_blank" class="fw-semibold text-dark text-decoration-none">
                                                            <?php echo s($f->filename); ?>
                                                        </a>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="py-3 text-secondary">
                                                <div class="d-flex align-items-center gap-1.5">
                                                    <span><?php echo s($f->firstname . ' ' . $f->lastname); ?></span>
                                                    <?php echo iinicia_user_role_label($f->userid, $context); ?>
                                                </div>
                                            </td>
                                            <td class="py-3 text-muted small">
                                                <?php echo userdate($f->timecreated, '%d/%m/%Y %I:%M %p'); ?>
                                            </td>
                                            <td class="py-3 text-muted small font-monospace">
                                                <?php echo $f_size; ?>
                                            </td>
                                            <td class="text-end pe-3 py-3">
                                                <a href="<?php echo $f->fileurl; ?>" target="_blank" download class="btn btn-sm btn-outline-primary fw-semibold px-3 py-1 rounded-3 d-inline-flex align-items-center gap-1.5" style="font-size: 0.8rem;">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                                                    <span>Descargar</span>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <!-- Estado vacío de Compartido -->
                        <div class="card border-0 rounded-4 p-5 text-center shadow-xs" style="background-color: #f8fafc; border: 1px dashed #cbd5e1 !important;">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 58px; height: 58px; background-color: #eff6ff; color: #2563eb;">
                                <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                            </div>
                            <h5 class="fw-bold mb-1 text-dark">Aún no hay archivos compartidos</h5>
                            <p class="text-muted small mb-3">Sé el primero en subir un documento, diapositivas o imágenes para el grupo.</p>
                            <div>
                                <button type="button" class="btn btn-sm btn-primary fw-bold px-3 py-2 rounded-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalUploadSharedFile" style="background-color: #2563eb; border: none;">
                                    Subir archivo ahora
                                </button>
                            </div>
                        </div>
                    <?php endif; ?>

                <!-- =========================================================
                     PESTAÑA 3: TAREAS Y ASIGNACIONES (MODO CLARO)
                     ========================================================= -->
                <?php elseif ($current_tab === 'tareas'): ?>
                    <?php
                    $active_task = ($current_task_id > 0 && isset($course_tasks[$current_task_id])) ? $course_tasks[$current_task_id] : null;
                    ?>

                    <?php if ($active_task): ?>
                        <!-- =========================================================
                             VISTA DETALLE DE TAREA (ESTILO MICROSOFT TEAMS)
                             ========================================================= -->
                        <?php
                        $task_subs = $subs_by_task[$active_task->id] ?? [];
                        $my_sub = $task_subs[$USER->id] ?? null;
                        $is_closed = (time() > $active_task->duedate);
                        $due_formatted = userdate($active_task->duedate, '%A, %d de %B de %Y a las %I:%M %p');
                        ?>

                        <!-- BARRA SUPERIOR DE LA TAREA: VOLVER Y ESTADO -->
                        <div class="d-flex align-items-center justify-content-between mb-4 pb-3 border-bottom">
                            <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=tareas" class="btn btn-sm btn-light border text-secondary d-inline-flex align-items-center gap-1.5 fw-semibold px-3 py-1.5 rounded-3" style="background-color: #ffffff;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                                <span>Volver a Tareas</span>
                            </a>

                            <?php if (!$is_teacher): ?>
                                <div class="d-flex align-items-center gap-3">
                                    <?php if (!$my_sub): ?>
                                        <span class="text-secondary fw-semibold small d-flex align-items-center gap-1.5">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                            <span>No entregada</span>
                                        </span>
                                    <?php elseif ($my_sub->status === 'graded'): ?>
                                        <span class="badge rounded-pill fw-semibold px-3 py-2" style="background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.85rem;">
                                            ✓ Calificada: <?php echo s($my_sub->grade); ?> / <?php echo $active_task->points; ?> pts
                                        </span>
                                    <?php else: ?>
                                        <span class="badge rounded-pill fw-semibold px-3 py-2" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.85rem;">
                                            ✓ Entregada (Pendiente de calificación)
                                        </span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div>
                                    <span class="badge rounded-pill fw-semibold px-3 py-2" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.85rem;">
                                        <?php echo count($task_subs); ?> de <?php echo $total_students; ?> alumnos han entregado
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- TARJETA PRINCIPAL DE LA TAREA (ESTILO TEAMS CLARO) -->
                        <div class="iinicia-teams-assignment-card mb-4">
                            <!-- Encabezado de la Tarea -->
                            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4 pb-3 border-bottom">
                                <div style="max-width: 800px;">
                                    <h2 class="h3 fw-bold text-dark mb-1" style="letter-spacing: -0.02em;">
                                        <?php echo s($active_task->title); ?>
                                    </h2>
                                    <div class="text-muted small d-flex align-items-center flex-wrap gap-2">
                                        <span>Vence <?php echo $due_formatted; ?></span>
                                        <span>•</span>
                                        <span>Se cierra <?php echo $due_formatted; ?></span>
                                        <?php if ($is_closed): ?>
                                            <span class="badge bg-danger text-white rounded-pill ms-2" style="font-size: 0.72rem;">Cerrada</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="text-md-end">
                                    <span class="text-muted small d-block">Puntos</span>
                                    <span class="fw-bold fs-5 text-dark">
                                        <?php echo $active_task->points > 0 ? $active_task->points . ' puntos' : 'Sin puntuación'; ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Instrucciones -->
                            <div class="mb-4">
                                <h6 class="fw-bold text-dark mb-2" style="font-size: 0.95rem;">Instrucciones</h6>
                                <div class="text-secondary" style="font-size: 0.925rem; line-height: 1.6; white-space: pre-line;">
                                    <?php echo s($active_task->description); ?>
                                </div>
                            </div>

                            <!-- Material de Referencia (si el maestro adjuntó archivo) -->
                            <?php if (!empty($active_task->attachment_url)): 
                                $att_ext = strtolower(pathinfo($active_task->attachment, PATHINFO_EXTENSION));
                            ?>
                                <div class="mb-4 pt-3 border-top">
                                    <h6 class="fw-bold text-dark mb-2" style="font-size: 0.9rem;">Material de Referencia</h6>
                                    <div class="d-inline-flex align-items-center gap-2 p-2.5 rounded-3 border bg-light">
                                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                                        <span class="fw-semibold small text-dark"><?php echo s($active_task->attachment); ?></span>
                                        <a href="<?php echo $active_task->attachment_url; ?>" target="_blank" download class="btn btn-sm btn-outline-primary fw-semibold px-2.5 py-1 rounded-2 ms-2" style="font-size: 0.78rem;">
                                            Descargar
                                        </a>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!$is_teacher): ?>
                                <!-- =========================================================
                                     SECCIÓN: MI TRABAJO (ALUMNO)
                                     ========================================================= -->
                                <div class="pt-4 border-top">
                                    <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2" style="font-size: 1.05rem;">
                                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>
                                        <span>Mi trabajo</span>
                                    </h5>

                                    <?php if (!$my_sub): ?>
                                        <!-- Formulario para Entregar Trabajo -->
                                        <div class="card border rounded-3 p-4 bg-light shadow-xs" style="border-color: #cbd5e1 !important;">
                                            <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>" enctype="multipart/form-data">
                                                <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                                <input type="hidden" name="iinicia_teams_submit_task" value="1">
                                                <input type="hidden" name="task_id" value="<?php echo $active_task->id; ?>">
                                                <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">

                                                <div class="mb-3">
                                                    <label class="form-label fw-bold text-dark small">Tipo de Entrega</label>
                                                    <div class="d-flex align-items-center gap-4">
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="submission_type" id="sub_type_file" value="file" checked onchange="toggleSubmissionType('file')">
                                                            <label class="form-check-label fw-semibold small text-dark" for="sub_type_file">
                                                                📁 Subir Archivo o Imagen
                                                            </label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="submission_type" id="sub_type_link" value="link" onchange="toggleSubmissionType('link')">
                                                            <label class="form-check-label fw-semibold small text-dark" for="sub_type_link">
                                                                🔗 Enlace o Link Web
                                                            </label>
                                                        </div>
                                                    </div>
                                                </div>

                                                <div id="sub_file_container" class="mb-3">
                                                    <label class="form-label fw-bold text-dark small">Adjuntar Archivo o Imagen</label>
                                                    <input type="file" name="submission_file" id="sub_file_input" class="form-control" style="border-radius: 0.5rem;">
                                                    <div class="form-text small text-muted">Puedes subir imágenes (PNG, JPG), documentos (PDF, Word) o archivos.</div>
                                                </div>

                                                <div id="sub_link_container" class="mb-3 d-none">
                                                    <label class="form-label fw-bold text-dark small">Enlace / URL de la Entrega</label>
                                                    <input type="url" name="submission_link" id="sub_link_input" class="form-control" placeholder="https://github.com/... o https://drive.google.com/..." style="border-radius: 0.5rem;">
                                                    <div class="form-text small text-muted">Pega el link de Google Drive, GitHub, Figma o cualquier recurso online.</div>
                                                </div>

                                                <div class="d-flex align-items-center justify-content-end">
                                                    <button type="submit" class="btn btn-primary fw-bold px-4 py-2 rounded-3 d-inline-flex align-items-center gap-2 shadow-sm" style="background-color: #2563eb; border: none;">
                                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                                                        <span>Entregar Tarea</span>
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <!-- Trabajo ya entregado por el alumno -->
                                        <div class="card border rounded-3 p-4 mb-3 shadow-xs" style="background-color: #f8fafc; border-color: #cbd5e1 !important;">
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3 pb-3 border-bottom">
                                                <div class="d-flex align-items-center gap-3">
                                                    <div class="d-flex align-items-center justify-content-center rounded-circle" style="width: 42px; height: 42px; background-color: #ecfdf5; color: #059669;">
                                                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold text-dark">Trabajo Entregado con Éxito</div>
                                                        <div class="text-muted small">
                                                            Entregado el <?php echo userdate($my_sub->timecreated, '%d de %B de %Y a las %I:%M %p'); ?>
                                                        </div>
                                                    </div>
                                                </div>

                                                <?php if ($my_sub->status === 'graded'): ?>
                                                    <span class="badge rounded-pill fw-semibold px-3 py-2" style="background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.9rem;">
                                                        Calificación: <?php echo s($my_sub->grade); ?> / <?php echo $active_task->points; ?> pts
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge rounded-pill fw-semibold px-3 py-2" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.85rem;">
                                                        Pendiente de calificación
                                                    </span>
                                                <?php endif; ?>
                                            </div>

                                            <!-- Contenido del trabajo entregado -->
                                            <div class="mb-3">
                                                <span class="text-muted small d-block mb-1">Archivo o Enlace adjunto:</span>
                                                <?php if ($my_sub->submission_type === 'link'): ?>
                                                    <a href="<?php echo s($my_sub->fileurl); ?>" target="_blank" class="btn btn-sm btn-light border fw-semibold d-inline-flex align-items-center gap-2 px-3 py-2 rounded-3 text-primary text-decoration-none shadow-xs" style="background-color: #ffffff;">
                                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                                                        <span><?php echo s($my_sub->content); ?></span>
                                                        <span class="text-muted small">↗ Abrir enlace</span>
                                                    </a>
                                                <?php elseif ($my_sub->submission_type === 'image'): ?>
                                                    <div class="d-flex align-items-center gap-3">
                                                        <a href="<?php echo $my_sub->fileurl; ?>" target="_blank" class="d-inline-block rounded-3 overflow-hidden border shadow-xs" style="max-width: 220px; max-height: 140px;">
                                                            <img src="<?php echo $my_sub->fileurl; ?>" alt="Entrega" style="width: 100%; height: auto; object-fit: cover;">
                                                        </a>
                                                        <div>
                                                            <div class="fw-semibold text-dark small"><?php echo s($my_sub->content); ?></div>
                                                            <a href="<?php echo $my_sub->fileurl; ?>" download target="_blank" class="btn btn-sm btn-outline-primary mt-1 rounded-2" style="font-size: 0.78rem;">Descargar imagen</a>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <a href="<?php echo $my_sub->fileurl; ?>" download target="_blank" class="btn btn-sm btn-light border fw-semibold d-inline-flex align-items-center gap-2 px-3 py-2 rounded-3 text-dark text-decoration-none shadow-xs" style="background-color: #ffffff;">
                                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                                                        <span><?php echo s($my_sub->content); ?></span>
                                                        <span class="text-muted small">📥 Descargar</span>
                                                    </a>
                                                <?php endif; ?>
                                            </div>

                                            <!-- Retroalimentación / Calificación del Profesor si ya fue calificada -->
                                            <?php if ($my_sub->status === 'graded'): ?>
                                                <div class="p-3.5 rounded-3 border bg-white mt-3" style="border-left: 4px solid #10b981 !important;">
                                                    <div class="fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                                                        <span style="color: #059669;">★</span>
                                                        <span>Retroalimentación del Profesor</span>
                                                        <span class="badge bg-success ms-2"><?php echo s($my_sub->grade); ?> / <?php echo $active_task->points; ?> pts</span>
                                                    </div>
                                                    <p class="mb-0 text-secondary small" style="line-height: 1.5;">
                                                        <?php echo !empty($my_sub->feedback) ? nl2br(s($my_sub->feedback)) : 'Sin comentarios adicionales.'; ?>
                                                    </p>
                                                </div>
                                            <?php else: ?>
                                                <!-- Botón para deshacer entrega si aún no fue calificada -->
                                                <div class="d-flex align-items-center justify-content-end pt-2 border-top">
                                                    <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>" onsubmit="return confirm('¿Seguro que deseas deshacer la entrega para subir una nueva versión?');">
                                                        <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                                        <input type="hidden" name="iinicia_teams_unsubmit_task" value="1">
                                                        <input type="hidden" name="task_id" value="<?php echo $active_task->id; ?>">
                                                        <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold px-3 py-1.5 rounded-3" style="font-size: 0.82rem;">
                                                            Deshacer entrega
                                                        </button>
                                                    </form>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($is_teacher): ?>
                            <!-- =========================================================
                                 SECCIÓN: ENTREGAS DE ALUMNOS (VISTA PROFESOR)
                                 ========================================================= -->
                            <div class="iinicia-teams-assignment-card">
                                <div class="d-flex align-items-center justify-content-between mb-3 pb-3 border-bottom">
                                    <div>
                                        <h4 class="fw-bold text-dark mb-1" style="font-size: 1.15rem;">Entregas de los Alumnos</h4>
                                        <p class="text-muted small mb-0">Revisa los trabajos enviados, asigna calificaciones y escribe comentarios de retroalimentación.</p>
                                    </div>
                                    <span class="badge rounded-pill fw-semibold px-3 py-1.5 font-monospace" style="background-color: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; font-size: 0.8rem;">
                                        <?php echo count($task_subs); ?> de <?php echo $total_students; ?> entregadas
                                    </span>
                                </div>

                                <?php if (empty($course_students_list)): ?>
                                    <div class="text-center py-4 text-muted small">No hay alumnos inscritos en este curso aún.</div>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table align-middle mb-0" style="font-size: 0.88rem;">
                                            <thead class="table-light text-muted" style="font-size: 0.78rem; text-transform: uppercase;">
                                                <tr>
                                                    <th class="ps-3 py-2.5">Alumno</th>
                                                    <th class="py-2.5">Estado</th>
                                                    <th class="py-2.5">Trabajo Entregado</th>
                                                    <th class="py-2.5">Calificación</th>
                                                    <th class="text-end pe-3 py-2.5">Acción</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($course_students_list as $st): 
                                                    $st_sub = $task_subs[$st->id] ?? null;
                                                    $st_words = preg_split('/\s+/', trim($st->firstname . ' ' . $st->lastname));
                                                    $st_inits = strtoupper(substr($st_words[0] ?? 'A', 0, 1) . substr($st_words[1] ?? 'L', 0, 1));
                                                ?>
                                                    <tr>
                                                        <td class="ps-3 py-3">
                                                            <div class="d-flex align-items-center gap-2.5">
                                                                <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold shadow-xs" style="width: 34px; height: 34px; background-color: #3b82f6; font-size: 0.78rem;">
                                                                    <?php echo $st_inits; ?>
                                                                </div>
                                                                <div>
                                                                    <div class="fw-bold text-dark"><?php echo s($st->firstname . ' ' . $st->lastname); ?></div>
                                                                    <div class="text-muted small" style="font-size: 0.75rem;"><?php echo s($st->email); ?></div>
                                                                </div>
                                                            </div>
                                                        </td>
                                                        <td class="py-3">
                                                            <?php if (!$st_sub): ?>
                                                                <span class="badge rounded-pill fw-semibold" style="background-color: #f1f5f9; color: #64748b; border: 1px solid #cbd5e1; font-size: 0.75rem;">
                                                                    Sin entregar
                                                                </span>
                                                            <?php elseif ($st_sub->status === 'graded'): ?>
                                                                <span class="badge rounded-pill fw-semibold" style="background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.75rem;">
                                                                    ✓ Calificada
                                                                </span>
                                                            <?php else: ?>
                                                                <span class="badge rounded-pill fw-semibold" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.75rem;">
                                                                    Entregada
                                                                </span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="py-3">
                                                            <?php if ($st_sub): ?>
                                                                <?php if ($st_sub->submission_type === 'link'): ?>
                                                                    <a href="<?php echo s($st_sub->fileurl); ?>" target="_blank" class="text-decoration-none fw-semibold text-primary d-inline-flex align-items-center gap-1">
                                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                                                                        <span>Link adjunto</span>
                                                                    </a>
                                                                <?php elseif ($st_sub->submission_type === 'image'): ?>
                                                                    <a href="<?php echo $st_sub->fileurl; ?>" target="_blank" class="text-decoration-none fw-semibold text-primary d-inline-flex align-items-center gap-1">
                                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                                                        <span>Ver imagen</span>
                                                                    </a>
                                                                <?php else: ?>
                                                                    <a href="<?php echo $st_sub->fileurl; ?>" download target="_blank" class="text-decoration-none fw-semibold text-primary d-inline-flex align-items-center gap-1">
                                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                                                                        <span><?php echo s($st_sub->content); ?></span>
                                                                    </a>
                                                                <?php endif; ?>
                                                                <div class="text-muted small" style="font-size: 0.72rem;">
                                                                    <?php echo userdate($st_sub->timecreated, '%d/%m %I:%M %p'); ?>
                                                                </div>
                                                            <?php else: ?>
                                                                <span class="text-muted small">—</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="py-3">
                                                            <?php if ($st_sub && $st_sub->grade !== null): ?>
                                                                <span class="fw-bold text-dark"><?php echo s($st_sub->grade); ?> / <?php echo $active_task->points; ?></span>
                                                            <?php else: ?>
                                                                <span class="text-muted small">Sin calificar</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-end pe-3 py-3">
                                                            <?php if ($st_sub): ?>
                                                                <button type="button" class="btn btn-sm btn-primary fw-bold px-3 py-1 rounded-2 shadow-xs" data-bs-toggle="modal" data-bs-target="#modalGradeSub<?php echo $st_sub->id; ?>" style="font-size: 0.78rem; background-color: #2563eb; border: none;">
                                                                    <?php echo $st_sub->status === 'graded' ? 'Modificar Nota' : 'Calificar'; ?>
                                                                </button>

                                                                <!-- Modal para Calificar Entrega -->
                                                                <div class="modal fade text-start" id="modalGradeSub<?php echo $st_sub->id; ?>" tabindex="-1" aria-hidden="true">
                                                                    <div class="modal-dialog modal-dialog-centered">
                                                                        <div class="modal-content rounded-4 border-0 shadow">
                                                                            <div class="modal-header border-bottom py-3 px-4">
                                                                                <h5 class="modal-title fw-bold text-dark mb-0">Calificar Entrega: <?php echo s($st->firstname . ' ' . $st->lastname); ?></h5>
                                                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                                            </div>
                                                                            <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>">
                                                                                <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                                                                <input type="hidden" name="iinicia_teams_grade_submission" value="1">
                                                                                <input type="hidden" name="submission_id" value="<?php echo $st_sub->id; ?>">
                                                                                <input type="hidden" name="task_id" value="<?php echo $active_task->id; ?>">
                                                                                <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">

                                                                                <div class="modal-body p-4">
                                                                                    <div class="mb-3">
                                                                                        <label class="form-label fw-bold text-dark small">Calificación (Puntos sobre <?php echo $active_task->points; ?>)</label>
                                                                                        <input type="text" name="grade" value="<?php echo s($st_sub->grade ?? ''); ?>" class="form-control" required placeholder="Ej. 90" style="border-radius: 0.5rem;">
                                                                                    </div>
                                                                                    <div class="mb-3">
                                                                                        <label class="form-label fw-bold text-dark small">Comentarios y Retroalimentación</label>
                                                                                        <textarea name="feedback" rows="3" class="form-control" placeholder="Escribe observaciones para el alumno..." style="border-radius: 0.5rem; font-size: 0.88rem;"><?php echo s($st_sub->feedback ?? ''); ?></textarea>
                                                                                    </div>
                                                                                </div>
                                                                                <div class="modal-footer border-top py-2.5 px-4 d-flex justify-content-end gap-2">
                                                                                    <button type="button" class="btn btn-sm btn-light border fw-semibold px-3 py-2 rounded-3 text-secondary" data-bs-dismiss="modal">
                                                                                        Cancelar
                                                                                    </button>
                                                                                    <button type="submit" class="btn btn-sm btn-primary fw-bold px-4 py-2 rounded-3 shadow-sm" style="background-color: #2563eb; border: none;">
                                                                                        Guardar Calificación
                                                                                    </button>
                                                                                </div>
                                                                            </form>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            <?php else: ?>
                                                                <button type="button" class="btn btn-sm btn-light border text-muted px-2.5 py-1 rounded-2" disabled style="font-size: 0.78rem;">
                                                                    Esperando
                                                                </button>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                    <?php else: ?>
                        <!-- =========================================================
                             VISTA LISTA DE TAREAS (ESTILO MICROSOFT TEAMS)
                             ========================================================= -->
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 pb-3 border-bottom">
                            <div>
                                <h4 class="fw-bold mb-1 text-dark" style="letter-spacing: -0.01em;">Tareas y Asignaciones</h4>
                                <p class="text-muted small mb-0">Revisa las entregas pendientes, fechas límite y calificaciones.</p>
                            </div>
                            <?php if ($is_teacher): ?>
                                <button type="button" class="btn btn-primary fw-bold px-3.5 py-2 rounded-3 d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalCreateTask" style="background-color: #2563eb; border: none; font-size: 0.875rem;">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                                    <span>Agregar Tarea</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($course_tasks)): ?>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($course_tasks as $t): 
                                    $t_subs = $subs_by_task[$t->id] ?? [];
                                    $sub_count = count($t_subs);
                                    $my_sub = $t_subs[$USER->id] ?? null;
                                    $is_closed = (time() > $t->duedate);
                                ?>
                                    <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=tareas&task_id=<?php echo $t->id; ?>" class="iinicia-task-card iinicia-anim-fade-up">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="iinicia-task-icon-box shadow-xs">
                                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect><path d="M9 14l2 2 4-4"></path></svg>
                                                </div>
                                                <div>
                                                    <h5 class="fw-bold mb-1 text-dark" style="font-size: 1.05rem;">
                                                        <?php echo s($t->title); ?>
                                                    </h5>
                                                    <div class="text-muted small d-flex align-items-center flex-wrap gap-2">
                                                        <span class="d-flex align-items-center gap-1">
                                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                                            <span>Vence <?php echo userdate($t->duedate, '%d de %B a las %I:%M %p'); ?></span>
                                                        </span>
                                                        <span>•</span>
                                                        <span><?php echo $t->points > 0 ? $t->points . ' pts' : 'Sin puntuación'; ?></span>
                                                        <?php if ($is_closed): ?>
                                                            <span class="badge bg-light text-danger border border-danger-subtle ms-1" style="font-size: 0.72rem;">Cerrada</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="d-flex align-items-center gap-3">
                                                <?php if ($is_teacher): ?>
                                                    <span class="badge rounded-pill fw-semibold px-3 py-1.5" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.8rem;">
                                                        <?php echo $sub_count; ?> de <?php echo $total_students; ?> entregaron
                                                    </span>
                                                    <span class="btn btn-sm btn-outline-primary fw-semibold px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1" style="font-size: 0.82rem;">
                                                        <span>Revisar</span>
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                                    </span>
                                                <?php else: ?>
                                                    <?php if (!$my_sub): ?>
                                                        <span class="badge rounded-pill fw-semibold px-3 py-1.5" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fde68a; font-size: 0.8rem;">
                                                            Sin entregar
                                                        </span>
                                                    <?php elseif ($my_sub->status === 'graded'): ?>
                                                        <span class="badge rounded-pill fw-semibold px-3 py-1.5" style="background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.8rem;">
                                                            Calificada: <?php echo s($my_sub->grade); ?> / <?php echo $t->points; ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge rounded-pill fw-semibold px-3 py-1.5" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.8rem;">
                                                            Entregada (Pendiente)
                                                        </span>
                                                    <?php endif; ?>
                                                    <span class="btn btn-sm btn-outline-secondary fw-semibold px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1" style="font-size: 0.82rem;">
                                                        <span>Ver tarea</span>
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <!-- Estado vacío de Tareas -->
                            <div class="card border-0 rounded-4 p-5 text-center shadow-xs" style="background-color: #f8fafc; border: 1px dashed #cbd5e1 !important;">
                                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 58px; height: 58px; background-color: #eff6ff; color: #2563eb;">
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect><path d="M9 14l2 2 4-4"></path></svg>
                                </div>
                                <h5 class="fw-bold mb-1 text-dark">No hay tareas asignadas todavía</h5>
                                <p class="text-muted small mb-3">Las actividades, prácticas y proyectos programados aparecerán aquí.</p>
                                <?php if ($is_teacher): ?>
                                    <div>
                                        <button type="button" class="btn btn-sm btn-primary fw-bold px-3 py-2 rounded-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalCreateTask" style="background-color: #2563eb; border: none;">
                                            + Agregar primera tarea
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>

                <!-- =========================================================
                     PESTAÑA 4: EXÁMENES Y EVALUACIONES (IINICIA CLASSROOM)
                     ========================================================= -->
                <?php elseif ($current_tab === 'examenes'): ?>
                    <?php
                    $active_exam = ($current_exam_id > 0 && isset($course_exams[$current_exam_id])) ? $course_exams[$current_exam_id] : null;
                    ?>

                    <?php if ($active_exam && $exam_action === 'take'): ?>
                        <!-- =========================================================
                             VISTA: PRESENTAR EXAMEN (ALUMNO)
                             ========================================================= -->
                        <?php
                        $exam_questions = json_decode($active_exam->questions, true) ?: [];
                        $is_closed = (time() > $active_exam->duedate);
                        $my_attempt = $attempts_by_exam[$active_exam->id][$USER->id] ?? null;
                        ?>
                        <div class="d-flex align-items-center justify-content-between mb-4 pb-3 border-bottom flex-wrap gap-2">
                            <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes" class="btn btn-sm btn-light border text-secondary d-inline-flex align-items-center gap-1.5 fw-semibold px-3 py-1.5 rounded-3" style="background-color: #ffffff;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                                <span>Volver a Exámenes</span>
                            </a>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge rounded-pill fw-semibold px-3 py-2" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.85rem;">
                                    Total: <?php echo $active_exam->total_points; ?> puntos
                                </span>
                            </div>
                        </div>

                        <div class="iinicia-teams-assignment-card mb-4 p-4 rounded-4" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                            <div class="mb-4 pb-3 border-bottom">
                                <span class="badge rounded-pill fw-semibold px-3 py-1 mb-2" style="background-color: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; font-size: 0.75rem;">EVALUACIÓN EN CURSO</span>
                                <h2 class="h3 fw-bold text-dark mb-1"><?php echo s($active_exam->title); ?></h2>
                                <p class="text-muted small mb-2">Fecha Límite: <strong><?php echo userdate($active_exam->duedate, '%A, %d de %B de %Y a las %I:%M %p'); ?></strong></p>
                                <?php if (!empty($active_exam->description)): ?>
                                    <div class="p-3 rounded-3" style="background-color: #f8fafc; border: 1px solid #f1f5f9; font-size: 0.9rem; color: #334155;">
                                        <?php echo nl2br(s($active_exam->description)); ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <?php if ($my_attempt && $my_attempt->status === 'calificado'): ?>
                                <div class="alert alert-info d-flex align-items-center justify-content-between p-3 rounded-3">
                                    <div>Ya has completado y enviado este examen anteriormente.</div>
                                    <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes&exam_id=<?php echo $active_exam->id; ?>&action=results" class="btn btn-sm btn-primary">Ver Resultados</a>
                                </div>
                            <?php else: ?>
                                <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>">
                                    <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                    <input type="hidden" name="iinicia_teams_submit_exam" value="1">
                                    <input type="hidden" name="exam_id" value="<?php echo $active_exam->id; ?>">
                                    <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">

                                    <div class="d-flex flex-column gap-4 mb-4">
                                        <?php foreach ($exam_questions as $idx => $q): 
                                            $num = $idx + 1;
                                            $qtype = $q['type'] ?? 'opcion_multiple';
                                            $qpoints = floatval($q['points'] ?? 0);
                                        ?>
                                            <div class="p-4 rounded-4" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);">
                                                <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom flex-wrap gap-2">
                                                    <div class="d-flex align-items-center gap-2">
                                                        <span class="badge rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" style="width: 28px; height: 28px; background-color: #2563eb; font-size: 0.8rem;"><?php echo $num; ?></span>
                                                        <span class="fw-bold text-dark" style="font-size: 0.95rem;">Pregunta <?php echo $num; ?></span>
                                                        <span class="badge bg-light text-secondary border ms-1" style="font-size: 0.72rem;">
                                                            <?php echo $qtype === 'opcion_multiple' ? 'Opción Múltiple (Auto-calificable)' : 'Pregunta Abierta'; ?>
                                                        </span>
                                                    </div>
                                                    <span class="badge rounded-pill fw-semibold" style="background-color: #f1f5f9; color: #475569; font-size: 0.8rem;">
                                                        <?php echo $qpoints; ?> pts
                                                    </span>
                                                </div>

                                                <div class="fw-semibold text-dark mb-3" style="font-size: 1.02rem; line-height: 1.5;">
                                                    <?php echo nl2br(s($q['text'])); ?>
                                                </div>

                                                <?php if ($qtype === 'opcion_multiple'): ?>
                                                    <div class="d-flex flex-column gap-2 mt-2">
                                                        <?php 
                                                        $opts = $q['options'] ?? [];
                                                        foreach ($opts as $oidx => $opt): 
                                                            $letters = ['A', 'B', 'C', 'D', 'E'];
                                                            $letter = $letters[$oidx] ?? chr(65 + $oidx);
                                                        ?>
                                                            <label class="d-flex align-items-center gap-3 p-3 rounded-3 border" style="cursor: pointer; transition: all 0.2s ease; background-color: #f8fafc;">
                                                                <input type="radio" name="answer_mc_<?php echo $q['id']; ?>" value="<?php echo $oidx; ?>" required class="form-check-input mt-0" style="width: 1.25rem; height: 1.25rem;">
                                                                <span class="fw-bold text-primary" style="font-size: 0.9rem;"><?php echo $letter; ?>)</span>
                                                                <span class="text-dark" style="font-size: 0.925rem;"><?php echo s($opt); ?></span>
                                                            </label>
                                                        <?php endforeach; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <!-- Pregunta Abierta -->
                                                    <div class="mt-2">
                                                        <textarea name="answer_open_<?php echo $q['id']; ?>" rows="4" class="form-control rounded-3" placeholder="Escribe aquí tu respuesta reflexiva, procedimiento o justificación..." required style="border: 1px solid #cbd5e1; font-size: 0.9rem; line-height: 1.5;"></textarea>
                                                        <div class="form-text small text-muted mt-1">El profesor evaluará y retroalimentará tu respuesta manualmente.</div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <div class="d-flex justify-content-between align-items-center pt-3 border-top flex-wrap gap-2">
                                        <span class="text-muted small">Asegúrate de responder todas las preguntas antes de enviar.</span>
                                        <button type="submit" class="btn btn-primary fw-bold px-4 py-2.5 rounded-3 shadow-sm d-inline-flex align-items-center gap-2" style="background-color: #2563eb; border: none; font-size: 0.95rem;">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                                            <span>Finalizar y Enviar Examen</span>
                                        </button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>

                    <?php elseif ($active_exam && $exam_action === 'results'): ?>
                        <!-- =========================================================
                             VISTA: RESULTADOS DEL EXAMEN (ALUMNO)
                             ========================================================= -->
                        <?php
                        $exam_questions = json_decode($active_exam->questions, true) ?: [];
                        $my_attempt = $attempts_by_exam[$active_exam->id][$USER->id] ?? null;
                        $my_answers = $my_attempt ? (json_decode($my_attempt->answers, true) ?: []) : [];
                        ?>
                        <div class="d-flex align-items-center justify-content-between mb-4 pb-3 border-bottom flex-wrap gap-2">
                            <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes" class="btn btn-sm btn-light border text-secondary d-inline-flex align-items-center gap-1.5 fw-semibold px-3 py-1.5 rounded-3" style="background-color: #ffffff;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                                <span>Volver a Exámenes</span>
                            </a>
                            <span class="badge rounded-pill fw-semibold px-3 py-2" style="<?php echo ($my_attempt && $my_attempt->status === 'calificado') ? 'background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;' : 'background-color: #fffbeb; color: #b45309; border: 1px solid #fde68a;'; ?>">
                                <?php echo ($my_attempt && $my_attempt->status === 'calificado') ? '✓ Examen Calificado' : '⏳ En Revisión por el Docente'; ?>
                            </span>
                        </div>

                        <?php if ($my_attempt): ?>
                            <!-- Hero Card de Calificación -->
                            <div class="card border-0 rounded-4 p-4 mb-4 text-center shadow-xs" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #ffffff;">
                                <div class="text-uppercase fw-bold text-info small mb-1" style="letter-spacing: 0.08em;">Tu Resultado Oficial</div>
                                <h1 class="display-5 fw-bold mb-1 text-white">
                                    <?php echo $my_attempt->score; ?> <span class="fs-4 text-white-50">/ <?php echo $my_attempt->total_points; ?> pts</span>
                                </h1>
                                <p class="mb-0 text-light small">
                                    <?php if ($my_attempt->status === 'calificado'): ?>
                                        ¡Examen completamente evaluado y retroalimentado!
                                    <?php else: ?>
                                        Las preguntas de opción múltiple ya están calificadas. Las preguntas abiertas están pendientes de revisión por tu maestro.
                                    <?php endif; ?>
                                </p>
                                <?php if (!empty($my_attempt->teacher_feedback)): ?>
                                    <div class="mt-3 p-3 rounded-3 text-start bg-dark border border-secondary" style="font-size: 0.9rem;">
                                        <div class="fw-bold text-info small mb-1">Retroalimentación del Docente:</div>
                                        <div><?php echo nl2br(s($my_attempt->teacher_feedback)); ?></div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Desglose por pregunta -->
                            <h5 class="fw-bold text-dark mb-3">Desglose de Respuestas</h5>
                            <div class="d-flex flex-column gap-3 mb-4">
                                <?php foreach ($exam_questions as $idx => $q): 
                                    $num = $idx + 1;
                                    $qid = $q['id'];
                                    $qtype = $q['type'] ?? 'opcion_multiple';
                                    $qpoints = floatval($q['points'] ?? 0);
                                    $ans_info = $my_answers[$qid] ?? null;
                                ?>
                                    <div class="p-4 rounded-4" style="background-color: #ffffff; border: 1px solid #e2e8f0;">
                                        <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom flex-wrap gap-2">
                                            <span class="fw-bold text-dark">Pregunta <?php echo $num; ?> (<?php echo $qtype === 'opcion_multiple' ? 'Opción Múltiple' : 'Pregunta Abierta'; ?>)</span>
                                            <?php if ($qtype === 'opcion_multiple'): ?>
                                                <?php if ($ans_info && !empty($ans_info['is_correct'])): ?>
                                                    <span class="badge rounded-pill bg-success text-white px-3 py-1.5">✓ Correcta: +<?php echo $qpoints; ?> pts</span>
                                                <?php else: ?>
                                                    <span class="badge rounded-pill bg-danger text-white px-3 py-1.5">✗ Incorrecta: 0 pts</span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <?php if ($ans_info && ($ans_info['status'] ?? '') === 'calificado'): ?>
                                                    <span class="badge rounded-pill bg-success text-white px-3 py-1.5">✓ Calificada: +<?php echo floatval($ans_info['points_earned']); ?> / <?php echo $qpoints; ?> pts</span>
                                                <?php else: ?>
                                                    <span class="badge rounded-pill bg-warning text-dark px-3 py-1.5">⏳ En Revisión por el Profesor</span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>

                                        <div class="fw-semibold text-dark mb-3"><?php echo nl2br(s($q['text'])); ?></div>

                                        <?php if ($qtype === 'opcion_multiple'): ?>
                                            <?php
                                            $opts = $q['options'] ?? [];
                                            $sel = $ans_info['selected'] ?? -1;
                                            $corr = intval($q['correct'] ?? 0);
                                            ?>
                                            <div class="small">
                                                <div class="mb-1"><strong>Tu respuesta:</strong> <span class="<?php echo ($sel === $corr) ? 'text-success fw-bold' : 'text-danger fw-bold'; ?>"><?php echo isset($opts[$sel]) ? s($opts[$sel]) : 'Sin respuesta'; ?></span></div>
                                                <div class="text-muted"><strong>Respuesta correcta:</strong> <span class="text-success fw-bold"><?php echo isset($opts[$corr]) ? s($opts[$corr]) : ''; ?></span></div>
                                            </div>
                                        <?php else: ?>
                                            <div class="small">
                                                <div class="mb-2">
                                                    <div class="text-muted mb-1"><strong>Tu respuesta redactada:</strong></div>
                                                    <div class="p-3 rounded-3 bg-light border text-dark" style="font-size: 0.9rem; line-height: 1.5;">
                                                        <?php echo nl2br(s($ans_info['student_text'] ?? 'Sin respuesta')); ?>
                                                    </div>
                                                </div>
                                                <?php if (!empty($ans_info['comment'])): ?>
                                                    <div class="p-2.5 rounded-3 border" style="background-color: #eff6ff; border-color: #bfdbfe !important; color: #1e40af;">
                                                        <strong>Comentario del profesor:</strong> <?php echo s($ans_info['comment']); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                    <?php elseif ($active_exam && $exam_action === 'review' && $is_teacher): ?>
                        <!-- =========================================================
                             VISTA: REVISIÓN Y CALIFICACIÓN DOCENTE (PROFESOR)
                             ========================================================= -->
                        <?php
                        $exam_questions = json_decode($active_exam->questions, true) ?: [];
                        $exam_attempts = $attempts_by_exam[$active_exam->id] ?? [];
                        ?>
                        <div class="d-flex align-items-center justify-content-between mb-4 pb-3 border-bottom flex-wrap gap-2">
                            <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes" class="btn btn-sm btn-light border text-secondary d-inline-flex align-items-center gap-1.5 fw-semibold px-3 py-1.5 rounded-3" style="background-color: #ffffff;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                                <span>Volver a Exámenes</span>
                            </a>
                            <div class="d-flex align-items-center gap-2">
                                <span class="badge rounded-pill fw-semibold px-3 py-2" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.85rem;">
                                    <?php echo count($exam_attempts); ?> de <?php echo $total_students; ?> alumnos han presentado
                                </span>
                            </div>
                        </div>

                        <!-- Si el profesor seleccionó a un alumno específico para calificar sus preguntas abiertas -->
                        <?php if ($exam_student_id > 0 && isset($exam_attempts[$exam_student_id])): 
                            $target_att = $exam_attempts[$exam_student_id];
                            $target_user = $DB->get_record('user', ['id' => $exam_student_id]);
                            $t_answers = json_decode($target_att->answers, true) ?: [];
                        ?>
                            <div class="iinicia-teams-assignment-card mb-4 p-4 rounded-4" style="background-color: #ffffff; border: 1px solid #e2e8f0; box-shadow: 0 4px 14px rgba(0, 0, 0, 0.04);">
                                <div class="d-flex align-items-center justify-content-between mb-4 pb-3 border-bottom flex-wrap gap-2">
                                    <div>
                                        <span class="badge rounded-pill fw-semibold px-3 py-1 mb-1" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.75rem;">CALIFICACIÓN DOCENTE</span>
                                        <h4 class="fw-bold mb-0 text-dark">Evaluando a: <?php echo s(fullname($target_user)); ?></h4>
                                        <div class="text-muted small">Correo: <?php echo s($target_user->email); ?> • Examen: <?php echo s($active_exam->title); ?></div>
                                    </div>
                                    <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes&exam_id=<?php echo $active_exam->id; ?>&action=review" class="btn btn-sm btn-outline-secondary">Cancelar</a>
                                </div>

                                <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>">
                                    <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                    <input type="hidden" name="iinicia_teams_grade_exam_attempt" value="1">
                                    <input type="hidden" name="attempt_id" value="<?php echo $target_att->id; ?>">
                                    <input type="hidden" name="exam_id" value="<?php echo $active_exam->id; ?>">
                                    <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">

                                    <div class="d-flex flex-column gap-4 mb-4">
                                        <?php foreach ($exam_questions as $idx => $q): 
                                            $num = $idx + 1;
                                            $qid = $q['id'];
                                            $qtype = $q['type'] ?? 'opcion_multiple';
                                            $qpoints = floatval($q['points'] ?? 0);
                                            $u_ans = $t_answers[$qid] ?? null;
                                        ?>
                                            <div class="p-4 rounded-4" style="background-color: #ffffff; border: 1px solid #e2e8f0;">
                                                <div class="d-flex align-items-center justify-content-between mb-2 pb-2 border-bottom flex-wrap gap-2">
                                                    <span class="fw-bold text-dark">Pregunta <?php echo $num; ?> (<?php echo $qtype === 'opcion_multiple' ? 'Opción Múltiple (Auto-calificada)' : 'Pregunta Abierta (Revisión manual)'; ?>)</span>
                                                    <span class="badge rounded-pill bg-light text-dark border">Máx: <?php echo $qpoints; ?> pts</span>
                                                </div>

                                                <div class="fw-semibold text-dark mb-3"><?php echo nl2br(s($q['text'])); ?></div>

                                                <?php if ($qtype === 'opcion_multiple'): ?>
                                                    <?php
                                                    $opts = $q['options'] ?? [];
                                                    $sel = $u_ans['selected'] ?? -1;
                                                    $corr = intval($q['correct'] ?? 0);
                                                    $is_corr = ($sel === $corr);
                                                    ?>
                                                    <div class="p-3 rounded-3 mb-2" style="background-color: <?php echo $is_corr ? '#ecfdf5' : '#fef2f2'; ?>; border: 1px solid <?php echo $is_corr ? '#a7f3d0' : '#fecaca'; ?>;">
                                                        <div class="small mb-1"><strong>Respuesta del alumno:</strong> <?php echo isset($opts[$sel]) ? s($opts[$sel]) : 'Sin respuesta'; ?></div>
                                                        <div class="small"><strong>Respuesta esperada:</strong> <?php echo isset($opts[$corr]) ? s($opts[$corr]) : ''; ?></div>
                                                        <div class="fw-bold mt-2" style="color: <?php echo $is_corr ? '#065f46' : '#991b1b'; ?>;">
                                                            Puntos asignados automáticamente: <?php echo $is_corr ? $qpoints : 0; ?> / <?php echo $qpoints; ?> pts
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <!-- Campo de Calificación de Pregunta Abierta -->
                                                    <div class="mb-3">
                                                        <label class="form-label text-muted small fw-bold mb-1">Respuesta escrita del alumno:</label>
                                                        <div class="p-3 rounded-3 bg-light border text-dark mb-3" style="font-size: 0.95rem; line-height: 1.5;">
                                                            <?php echo nl2br(s($u_ans['student_text'] ?? 'Sin respuesta')); ?>
                                                        </div>

                                                        <div class="row g-3">
                                                            <div class="col-sm-4">
                                                                <label class="form-label fw-bold text-dark small mb-1">Calificación asignada (0 - <?php echo $qpoints; ?> pts) <span class="text-danger">*</span></label>
                                                                <input type="number" step="0.5" min="0" max="<?php echo $qpoints; ?>" name="open_score_<?php echo $qid; ?>" class="form-control fw-bold fs-6" value="<?php echo floatval($u_ans['points_earned'] ?? $qpoints); ?>" required>
                                                            </div>
                                                            <div class="col-sm-8">
                                                                <label class="form-label fw-bold text-dark small mb-1">Comentario / Justificación de la nota</label>
                                                                <input type="text" name="open_comment_<?php echo $qid; ?>" class="form-control" placeholder="Ej. Excelente análisis y justificación técnica..." value="<?php echo s($u_ans['comment'] ?? ''); ?>">
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <div class="mb-4">
                                        <label class="form-label fw-bold text-dark small mb-1">Retroalimentación General del Examen (opcional)</label>
                                        <textarea name="teacher_feedback" rows="3" class="form-control" placeholder="Escribe observaciones generales para el alumno..."><?php echo s($target_att->teacher_feedback ?? ''); ?></textarea>
                                    </div>

                                    <div class="d-flex justify-content-end gap-2 pt-3 border-top">
                                        <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes&exam_id=<?php echo $active_exam->id; ?>&action=review" class="btn btn-light border">Cancelar</a>
                                        <button type="submit" class="btn btn-success fw-bold px-4 py-2 rounded-3 shadow-sm" style="background-color: #059669; border: none;">
                                            Guardar Calificación y Publicar Nota
                                        </button>
                                    </div>
                                </form>
                            </div>

                        <?php else: ?>
                            <!-- Tabla de Alumnos que presentaron el Examen -->
                            <div class="table-responsive rounded-3 overflow-hidden" style="border: 1px solid #e2e8f0;">
                                <table class="table table-hover align-middle mb-0" style="font-size: 0.875rem;">
                                    <thead style="background-color: #f8fafc; border-bottom: 2px solid #e2e8f0; color: #475569; font-size: 0.72rem; text-transform: uppercase;">
                                        <tr>
                                            <th class="ps-3 py-2.5">Estudiante</th>
                                            <th class="py-2.5">Fecha de Envío</th>
                                            <th class="py-2.5">Puntuación</th>
                                            <th class="py-2.5">Estado</th>
                                            <th class="py-2.5 text-center pe-3">Acciones</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($exam_attempts)): ?>
                                            <?php foreach ($exam_attempts as $uid => $att): 
                                                $student = $course_students_list[$uid] ?? $DB->get_record('user', ['id' => $uid]);
                                                if (!$student) continue;
                                                $words = preg_split('/\s+/', trim(fullname($student)));
                                                $inits = strtoupper(substr($words[0] ?? 'A', 0, 1) . substr($words[1] ?? 'L', 0, 1));
                                                $is_pending_review = ($att->status === 'revision_pendiente');
                                            ?>
                                                <tr>
                                                    <td class="ps-3 py-2.5">
                                                        <div class="d-flex align-items-center gap-2.5">
                                                            <div class="d-flex align-items-center justify-content-center fw-bold rounded-circle" style="width: 32px; height: 32px; background-color: #eff6ff; color: #2563eb; font-size: 0.8rem;">
                                                                <?php echo $inits; ?>
                                                            </div>
                                                            <div>
                                                                <div class="fw-bold text-dark"><?php echo s(fullname($student)); ?></div>
                                                                <div class="small text-muted"><?php echo s($student->email); ?></div>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td class="py-2.5 text-muted small">
                                                        <?php echo userdate($att->timemodified, '%d/%m/%Y %I:%M %p'); ?>
                                                    </td>
                                                    <td class="py-2.5 fw-bold text-dark">
                                                        <?php echo $att->score; ?> / <?php echo $att->total_points; ?> pts
                                                    </td>
                                                    <td class="py-2.5">
                                                        <?php if ($is_pending_review): ?>
                                                            <span class="badge rounded-pill fw-semibold" style="background-color: #fffbeb; color: #b45309; border: 1px solid #fde68a;">
                                                                ⏳ Requiere Revisión
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge rounded-pill fw-semibold" style="background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;">
                                                                ✓ Calificado
                                                            </span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="py-2.5 text-center pe-3">
                                                        <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes&exam_id=<?php echo $active_exam->id; ?>&action=review&student_id=<?php echo $student->id; ?>" class="btn btn-sm btn-outline-primary fw-semibold px-3 py-1 rounded-3 d-inline-flex align-items-center gap-1" style="font-size: 0.82rem;">
                                                            <span><?php echo $is_pending_review ? 'Revisar Respuestas' : 'Ver / Ajustar Nota'; ?></span>
                                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="5" class="text-center py-4 text-muted small">
                                                    Ningún estudiante ha enviado este examen todavía.
                                                </td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                    <?php else: ?>
                        <!-- =========================================================
                             VISTA LISTA DE EXÁMENES (DEFAULT)
                             ========================================================= -->
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 pb-3 border-bottom">
                            <div>
                                <h4 class="fw-bold mb-1 text-dark" style="letter-spacing: -0.01em;">Exámenes y Evaluaciones</h4>
                                <p class="text-muted small mb-0">Evaluaciones de opción múltiple con calificación automática y preguntas abiertas con retroalimentación docente.</p>
                            </div>
                            <?php if ($is_teacher): ?>
                                <button type="button" class="btn btn-primary fw-bold px-3.5 py-2 rounded-3 d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalCreateExam" style="background-color: #2563eb; border: none; font-size: 0.875rem;">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                                    <span>Crear Examen</span>
                                </button>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($course_exams)): ?>
                            <div class="d-flex flex-column gap-3">
                                <?php foreach ($course_exams as $e): 
                                    $e_attempts = $attempts_by_exam[$e->id] ?? [];
                                    $att_count = count($e_attempts);
                                    $my_att = $e_attempts[$USER->id] ?? null;
                                    $is_closed = (time() > $e->duedate);
                                    $questions = json_decode($e->questions, true) ?: [];
                                    $q_count = count($questions);
                                ?>
                                    <div class="iinicia-task-card iinicia-anim-fade-up">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="iinicia-task-icon-box shadow-xs" style="background-color: #f0f9ff; color: #0284c7;">
                                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                                                </div>
                                                <div>
                                                    <h5 class="fw-bold mb-1 text-dark" style="font-size: 1.05rem;">
                                                        <?php echo s($e->title); ?>
                                                    </h5>
                                                    <div class="text-muted small d-flex align-items-center flex-wrap gap-2">
                                                        <span class="d-flex align-items-center gap-1">
                                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                                            <span>Vence <?php echo userdate($e->duedate, '%d de %B a las %I:%M %p'); ?></span>
                                                        </span>
                                                        <span>•</span>
                                                        <span><?php echo $q_count; ?> <?php echo $q_count === 1 ? 'pregunta' : 'preguntas'; ?></span>
                                                        <span>•</span>
                                                        <span class="fw-semibold"><?php echo $e->total_points; ?> pts</span>
                                                        <?php if ($is_closed): ?>
                                                            <span class="badge bg-light text-danger border border-danger-subtle ms-1" style="font-size: 0.72rem;">Cerrado</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="d-flex align-items-center gap-2">
                                                <?php if ($is_teacher): ?>
                                                    <span class="badge rounded-pill fw-semibold px-3 py-1.5" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.8rem;">
                                                        <?php echo $att_count; ?> de <?php echo $total_students; ?> presentaron
                                                    </span>
                                                    <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes&exam_id=<?php echo $e->id; ?>&action=review" class="btn btn-sm btn-outline-primary fw-semibold px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1" style="font-size: 0.82rem;">
                                                        <span>Revisar y Calificar</span>
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                                    </a>
                                                    <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>" class="d-inline" onsubmit="return confirm('¿Seguro que deseas eliminar este examen? Se borrarán las calificaciones asociadas.');">
                                                        <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                                        <input type="hidden" name="iinicia_teams_delete_exam" value="1">
                                                        <input type="hidden" name="exam_id" value="<?php echo $e->id; ?>">
                                                        <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger p-1.5 rounded-3" title="Eliminar examen">
                                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <?php if ($my_att): ?>
                                                        <?php if ($my_att->status === 'calificado'): ?>
                                                            <span class="badge rounded-pill fw-semibold px-3 py-1.5" style="background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.8rem;">
                                                                ✓ Calificado: <?php echo $my_att->score; ?> / <?php echo $my_att->total_points; ?> pts
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge rounded-pill fw-semibold px-3 py-1.5" style="background-color: #fffbeb; color: #b45309; border: 1px solid #fde68a; font-size: 0.8rem;">
                                                                ⏳ En revisión
                                                            </span>
                                                        <?php endif; ?>
                                                        <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes&exam_id=<?php echo $e->id; ?>&action=results" class="btn btn-sm btn-outline-primary fw-semibold px-3 py-1.5 rounded-3">
                                                            Ver Resultados
                                                        </a>
                                                    <?php else: ?>
                                                        <?php if ($is_closed): ?>
                                                            <span class="badge rounded-pill bg-light text-danger border px-3 py-1.5" style="font-size: 0.8rem;">Cerrado</span>
                                                        <?php else: ?>
                                                            <span class="badge rounded-pill fw-semibold px-3 py-1.5" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fde68a; font-size: 0.8rem;">
                                                                Sin presentar
                                                            </span>
                                                            <a href="?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes&exam_id=<?php echo $e->id; ?>&action=take" class="btn btn-sm btn-primary fw-bold px-3 py-1.5 rounded-3" style="background-color: #2563eb; border: none; font-size: 0.82rem;">
                                                                Presentar Examen
                                                            </a>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <!-- Estado vacío de Exámenes -->
                            <div class="card border-0 rounded-4 p-5 text-center shadow-xs" style="background-color: #f8fafc; border: 1px dashed #cbd5e1 !important;">
                                <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 58px; height: 58px; background-color: #f0f9ff; color: #0284c7;">
                                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                                </div>
                                <h5 class="fw-bold mb-1 text-dark">No hay exámenes programados</h5>
                                <p class="text-muted small mb-3">Las evaluaciones parciales, exámenes rápidos y pruebas de conocimiento aparecerán aquí.</p>
                                <?php if ($is_teacher): ?>
                                    <div>
                                        <button type="button" class="btn btn-sm btn-primary fw-bold px-3 py-2 rounded-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#modalCreateExam" style="background-color: #2563eb; border: none;">
                                            + Crear primer examen
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: SUBIR ARCHIVO COMPARTIDO -->
<div class="modal fade" id="modalUploadSharedFile" tabindex="-1" aria-labelledby="modalUploadSharedFileLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                    <h5 class="modal-title fw-bold mb-0 text-dark" id="modalUploadSharedFileLabel">Subir Archivo a Compartido</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>" enctype="multipart/form-data">
                <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                <input type="hidden" name="iinicia_teams_upload_file" value="1">
                <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark small mb-1">Seleccionar Archivo o Imagen</label>
                        <input type="file" name="shared_file" class="form-control" required style="border: 1px solid #cbd5e1; border-radius: 0.5rem; font-size: 0.875rem;">
                        <div class="form-text small text-muted">Puedes subir imágenes (PNG, JPG), documentos (PDF, Word, Excel, PPT) o archivos comprimidos.</div>
                    </div>
                </div>
                <div class="modal-footer border-top py-2.5 px-4 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-sm btn-light border fw-semibold px-3 py-2 rounded-3 text-secondary" data-bs-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-sm btn-primary fw-bold px-4 py-2 rounded-3 shadow-sm" style="background-color: #2563eb; border: none;">
                        Subir y Compartir
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: AGREGAR TAREA (PROFESOR) -->
<div class="modal fade" id="modalCreateTask" tabindex="-1" aria-labelledby="modalCreateTaskLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect><line x1="12" y1="11" x2="12" y2="17"></line><line x1="9" y1="14" x2="15" y2="14"></line></svg>
                    <h5 class="modal-title fw-bold mb-0 text-dark" id="modalCreateTaskLabel">Nueva Asignación / Tarea</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>" enctype="multipart/form-data">
                <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                <input type="hidden" name="iinicia_teams_create_task" value="1">
                <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark small mb-1">Título de la Tarea <span class="text-danger">*</span></label>
                        <input type="text" name="task_title" class="form-control" placeholder="Ej. Parcial 3 Asignación 1 - Arquitectura de Software" required style="border-radius: 0.5rem; font-weight: 600;">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold text-dark small mb-1">Instrucciones y Descripción detallada</label>
                        <textarea name="task_description" rows="5" class="form-control" placeholder="Escribe las especificaciones, requisitos y criterios de entrega de la tarea..." style="border-radius: 0.5rem; font-size: 0.9rem;"></textarea>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark small mb-1">Fecha y Hora de Cierre <span class="text-danger">*</span></label>
                            <input type="datetime-local" name="task_duedate" class="form-control" required style="border-radius: 0.5rem;" value="<?php echo date('Y-m-d\TH:i', time() + 7 * 86400); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark small mb-1">Puntos Máximos</label>
                            <input type="number" name="task_points" class="form-control" value="100" min="0" max="1000" style="border-radius: 0.5rem;">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-bold text-dark small mb-1">Adjuntar archivo o imagen de referencia (opcional)</label>
                        <input type="file" name="task_attachment" class="form-control" style="border-radius: 0.5rem;">
                        <div class="form-text small text-muted">Rúbricas, diagramas, formatos PDF o material complementario.</div>
                    </div>
                </div>

                <div class="modal-footer border-top py-2.5 px-4 d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-sm btn-light border fw-semibold px-3 py-2 rounded-3 text-secondary" data-bs-dismiss="modal">
                        Cancelar
                    </button>
                    <button type="submit" class="btn btn-sm btn-primary fw-bold px-4 py-2 rounded-3 shadow-sm" style="background-color: #2563eb; border: none;">
                        Crear y Asignar Tarea
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL: CREAR EXAMEN (PROFESOR) -->
<div class="modal fade" id="modalCreateExam" tabindex="-1" aria-labelledby="modalCreateExamLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" style="max-width: 820px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header bg-light border-bottom py-3 px-4">
                <div class="d-flex align-items-center gap-2.5">
                    <div class="d-inline-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary rounded-circle" style="width: 36px; height: 36px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark fs-6 mb-0" id="modalCreateExamLabel">Nuevo Examen / Evaluación</h5>
                        <div class="text-muted small" style="font-size: 0.78rem;">Combina preguntas abiertas y de opción múltiple con auto-calificación</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" action="/course/view.php?id=<?php echo $course->id; ?>&channel=<?php echo $current_channel; ?>&tab=examenes" id="formCreateExam" onsubmit="return serializeExamQuestions()">
                <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                <input type="hidden" name="iinicia_teams_create_exam" value="1">
                <input type="hidden" name="post_channel" value="<?php echo $current_channel; ?>">
                <input type="hidden" name="questions_json" id="exam_questions_json">

                <div class="modal-body p-4" style="max-height: 70vh; overflow-y: auto; background-color: #f8fafc;">
                    <!-- Datos generales -->
                    <div class="bg-white p-3.5 rounded-3 border mb-3 shadow-xs">
                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark small mb-1">Título del Examen <span class="text-danger">*</span></label>
                            <input type="text" name="exam_title" id="exam_title_input" class="form-control" placeholder="Ej. Examen Parcial: Arquitectura de Software y APIs" required style="border-radius: 0.5rem; font-weight: 600;">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-bold text-dark small mb-1">Instrucciones y Especificaciones</label>
                            <textarea name="exam_description" rows="2" class="form-control" placeholder="Instrucciones para los alumnos, temas evaluados, consideraciones importantes..." style="border-radius: 0.5rem; font-size: 0.88rem;"></textarea>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-7">
                                <label class="form-label fw-bold text-dark small mb-1">Fecha y Hora Límite <span class="text-danger">*</span></label>
                                <input type="datetime-local" name="exam_duedate" class="form-control" required style="border-radius: 0.5rem;" value="<?php echo date('Y-m-d\TH:i', time() + 7 * 86400); ?>">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label fw-bold text-dark small mb-1">Puntuación Total</label>
                                <div class="p-2 border rounded-3 bg-light d-flex align-items-center justify-content-between">
                                    <span class="text-muted small fw-semibold">Suma calculada:</span>
                                    <span class="badge bg-primary text-white fs-6 px-2.5 py-1 rounded-pill fw-bold" id="exam_total_points_display">0 pts</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Constructor de Preguntas -->
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div>
                            <span class="fw-bold text-dark small text-uppercase letter-spacing-wide">Preguntas del Examen</span>
                            <span class="badge bg-secondary bg-opacity-10 text-secondary ms-1 fw-bold rounded-pill" id="exam_badge_qcount">0</span>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-sm btn-white border border-primary text-primary fw-semibold rounded-pill px-3 py-1 d-inline-flex align-items-center gap-1 shadow-xs hover-bg-light" onclick="addMultipleChoiceQuestion()">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><polyline points="12 8 12 12 14 14"></polyline></svg>
                                <span>+ Opción Múltiple</span>
                            </button>
                            <button type="button" class="btn btn-sm btn-white border border-secondary text-secondary fw-semibold rounded-pill px-3 py-1 d-inline-flex align-items-center gap-1 shadow-xs hover-bg-light" onclick="addOpenQuestion()">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                                <span>+ Pregunta Abierta</span>
                            </button>
                        </div>
                    </div>

                    <!-- Dynamic container -->
                    <div id="exam_questions_container" class="d-flex flex-column gap-3"></div>
                </div>

                <div class="modal-footer border-top py-2.5 px-4 bg-white d-flex justify-content-between align-items-center">
                    <div class="small text-muted" id="exam_footer_summary">
                        0 preguntas | 0 pts
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-light border fw-semibold px-3 py-2 rounded-3 text-secondary" data-bs-dismiss="modal">
                            Cancelar
                        </button>
                        <button type="submit" class="btn btn-sm btn-primary fw-bold px-4 py-2 rounded-3 shadow-sm" style="background-color: #2563eb; border: none;">
                            Publicar Examen
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleSubmissionType(type) {
    var fileCont = document.getElementById('sub_file_container');
    var linkCont = document.getElementById('sub_link_container');
    var fileInput = document.getElementById('sub_file_input');
    var linkInput = document.getElementById('sub_link_input');
    if (type === 'link') {
        if (fileCont) fileCont.classList.add('d-none');
        if (linkCont) linkCont.classList.remove('d-none');
        if (fileInput) fileInput.value = '';
    } else {
        if (linkCont) linkCont.classList.add('d-none');
        if (fileCont) fileCont.classList.remove('d-none');
        if (linkInput) linkInput.value = '';
    }
}

// -------------------------------------------------------------
// CONSTRUCTOR DINÁMICO DE EXÁMENES
// -------------------------------------------------------------
let examQuestions = [];

function initDefaultExamQuestions() {
    if (examQuestions.length === 0) {
        examQuestions = [
            {
                id: 1,
                type: 'opcion_multiple',
                text: '¿Cuál de las siguientes es una característica fundamental de una API RESTful?',
                points: 50,
                options: [
                    'Comunicación sin estado (Stateless) entre cliente y servidor',
                    'Uso exclusivo de conexiones TCP persistentes',
                    'No utiliza métodos estándar como GET o POST',
                    'Solo es compatible con bases de datos relacionales'
                ],
                correct: 0
            },
            {
                id: 2,
                type: 'abierta',
                text: 'Explica con tus propias palabras la diferencia entre autenticación y autorización en una aplicación web moderna.',
                points: 50
            }
        ];
        renderExamQuestions();
    }
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function renderExamQuestions() {
    const container = document.getElementById('exam_questions_container');
    if (!container) return;

    if (examQuestions.length === 0) {
        container.innerHTML = `
            <div class="text-center py-5 border border-dashed rounded-3 bg-white text-muted">
                <p class="mb-2 fw-semibold">No has agregado ninguna pregunta todavía.</p>
                <div class="d-flex justify-content-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" onclick="addMultipleChoiceQuestion()">+ Opción Múltiple</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="addOpenQuestion()">+ Pregunta Abierta</button>
                </div>
            </div>
        `;
        updateExamTotals();
        return;
    }

    let html = '';
    examQuestions.forEach((q, idx) => {
        const isMC = (q.type === 'opcion_multiple');
        const typeBadge = isMC 
            ? '<span class="badge rounded-pill fw-semibold" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.72rem;"><i class="fa fa-dot-circle-o me-1"></i>Opción Múltiple (Auto-calificable)</span>'
            : '<span class="badge rounded-pill fw-semibold" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fde68a; font-size: 0.72rem;"><i class="fa fa-pencil me-1"></i>Pregunta Abierta (Revisión Docente)</span>';

        html += `
        <div class="bg-white border rounded-3 p-3.5 shadow-xs" style="position: relative;">
            <div class="d-flex align-items-center justify-content-between mb-2.5 pb-2 border-bottom flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-dark bg-opacity-10 text-dark fw-bold rounded-circle px-2 py-1" style="font-size: 0.8rem; width: 24px; height: 24px; display: inline-flex; align-items: center; justify-content: center;">${idx + 1}</span>
                    <span class="fw-bold text-dark small">Pregunta #${idx + 1}</span>
                    ${typeBadge}
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="input-group input-group-sm" style="width: 140px;">
                        <span class="input-group-text bg-light text-muted small py-0 px-2 fw-semibold" style="font-size: 0.75rem;">Puntos</span>
                        <input type="number" min="1" max="1000" class="form-control text-center fw-bold py-0" value="${q.points || 10}" onchange="updateExamQPoints(${idx}, this.value)" style="font-size: 0.85rem;">
                    </div>
                    <button type="button" class="btn btn-sm btn-light border text-danger px-2 py-1 rounded-2" title="Eliminar pregunta" onclick="deleteExamQuestion(${idx})">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                    </button>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold text-muted mb-1">Enunciado de la pregunta</label>
                <textarea rows="2" class="form-control form-control-sm" placeholder="Escribe aquí la pregunta o problema a resolver..." onchange="updateExamQText(${idx}, this.value)" style="border-radius: 0.4rem; font-size: 0.88rem;">${escapeHtml(q.text || '')}</textarea>
            </div>
        `;

        if (isMC) {
            html += `
            <div class="mb-2">
                <div class="d-flex align-items-center justify-content-between mb-1.5">
                    <span class="small fw-semibold text-muted" style="font-size: 0.75rem;">Opciones de respuesta (Marca el círculo de la opción correcta):</span>
                    <button type="button" class="btn btn-link btn-sm p-0 text-primary text-decoration-none fw-semibold small" onclick="addExamOption(${idx})">
                        + Añadir opción
                    </button>
                </div>
                <div class="d-flex flex-column gap-2">
            `;

            (q.options || []).forEach((opt, oIdx) => {
                const isChecked = (parseInt(q.correct) === oIdx) ? 'checked' : '';
                html += `
                    <div class="d-flex align-items-center gap-2">
                        <div class="form-check m-0" title="Marcar como respuesta correcta">
                            <input class="form-check-input" type="radio" name="correct_radio_${q.id}" id="q_${q.id}_opt_${oIdx}" value="${oIdx}" ${isChecked} onchange="setExamCorrectOption(${idx}, ${oIdx})" style="cursor: pointer; width: 1.15em; height: 1.15em;">
                        </div>
                        <input type="text" class="form-control form-control-sm" placeholder="Texto de la opción ${oIdx + 1}" value="${escapeHtml(opt)}" onchange="updateExamOptionText(${idx}, ${oIdx}, this.value)" style="border-radius: 0.4rem;">
                        ${(q.options.length > 2) ? `
                            <button type="button" class="btn btn-sm btn-link text-muted p-0 hover-text-danger" title="Quitar opción" onclick="deleteExamOption(${idx}, ${oIdx})">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                            </button>
                        ` : ''}
                    </div>
                `;
            });

            html += `
                </div>
            </div>
            `;
        } else {
            html += `
            <div class="alert alert-light border py-2 px-3 small text-muted mb-0" style="border-radius: 0.4rem; background-color: #f8fafc;">
                <i class="fa fa-info-circle text-warning me-1"></i>
                El estudiante redactará su respuesta libremente. Cuando la envíe, podrás revisarla en la pestaña Exámenes y calificarla de 0 a ${q.points || 10} puntos con retroalimentación personalizada.
            </div>
            `;
        }

        html += `</div>`;
    });

    container.innerHTML = html;
    updateExamTotals();
}

function addMultipleChoiceQuestion() {
    examQuestions.push({
        id: Date.now() + Math.floor(Math.random() * 1000),
        type: 'opcion_multiple',
        text: '',
        points: 25,
        options: ['', '', '', ''],
        correct: 0
    });
    renderExamQuestions();
}

function addOpenQuestion() {
    examQuestions.push({
        id: Date.now() + Math.floor(Math.random() * 1000),
        type: 'abierta',
        text: '',
        points: 25
    });
    renderExamQuestions();
}

function deleteExamQuestion(idx) {
    examQuestions.splice(idx, 1);
    renderExamQuestions();
}

function updateExamQPoints(idx, val) {
    examQuestions[idx].points = Math.max(1, parseFloat(val) || 0);
    updateExamTotals();
}

function updateExamQText(idx, val) {
    examQuestions[idx].text = val;
}

function addExamOption(qIdx) {
    if (!examQuestions[qIdx].options) examQuestions[qIdx].options = [];
    examQuestions[qIdx].options.push('');
    renderExamQuestions();
}

function deleteExamOption(qIdx, optIdx) {
    if (examQuestions[qIdx].options.length <= 2) return;
    examQuestions[qIdx].options.splice(optIdx, 1);
    if (examQuestions[qIdx].correct >= examQuestions[qIdx].options.length) {
        examQuestions[qIdx].correct = 0;
    }
    renderExamQuestions();
}

function updateExamOptionText(qIdx, optIdx, val) {
    examQuestions[qIdx].options[optIdx] = val;
}

function setExamCorrectOption(qIdx, optIdx) {
    examQuestions[qIdx].correct = parseInt(optIdx);
}

function updateExamTotals() {
    let total = 0;
    examQuestions.forEach(q => {
        total += parseFloat(q.points) || 0;
    });
    const disp = document.getElementById('exam_total_points_display');
    if (disp) disp.innerText = total + ' pts';
    const badge = document.getElementById('exam_badge_qcount');
    if (badge) badge.innerText = examQuestions.length;
    const footer = document.getElementById('exam_footer_summary');
    if (footer) footer.innerText = examQuestions.length + ' pregunta(s) | ' + total + ' pts en total';
}

function serializeExamQuestions() {
    const titleInput = document.getElementById('exam_title_input');
    if (!titleInput || !titleInput.value.trim()) {
        alert('Por favor asigna un título al examen.');
        return false;
    }

    if (examQuestions.length === 0) {
        alert('Debes agregar al menos una pregunta al examen.');
        return false;
    }

    for (let i = 0; i < examQuestions.length; i++) {
        const q = examQuestions[i];
        if (!q.text || !q.text.trim()) {
            alert('La pregunta #' + (i + 1) + ' no tiene enunciado. Por favor escribe la pregunta.');
            return false;
        }
        if (q.type === 'opcion_multiple') {
            if (!q.options || q.options.length < 2) {
                alert('La pregunta #' + (i + 1) + ' debe tener al menos 2 opciones.');
                return false;
            }
            for (let j = 0; j < q.options.length; j++) {
                if (!q.options[j] || !q.options[j].trim()) {
                    alert('La opción #' + (j + 1) + ' de la pregunta #' + (i + 1) + ' está vacía.');
                    return false;
                }
            }
        }
    }

    document.getElementById('exam_questions_json').value = JSON.stringify(examQuestions);
    return true;
}

document.addEventListener('DOMContentLoaded', function() {
    var modalExam = document.getElementById('modalCreateExam');
    if (modalExam) {
        modalExam.addEventListener('show.bs.modal', function () {
            if (examQuestions.length === 0) {
                initDefaultExamQuestions();
            }
        });
    }
});
</script>

<?php
echo $OUTPUT->footer();
exit;

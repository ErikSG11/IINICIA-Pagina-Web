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
 * Course and category management interface.
 *
 * @package    core_course
 * @copyright  2013 Sam Hemelryk
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../config.php');
require_once($CFG->dirroot.'/course/lib.php');

$categoryid = optional_param('categoryid', null, PARAM_INT);
$courseid = optional_param('courseid', null, PARAM_INT);
$action = optional_param('action', null, PARAM_ALPHANUMEXT);
$page = optional_param('page', 0, PARAM_INT);
$perpage = optional_param('perpage', null, PARAM_INT);
$viewmode = optional_param('viewmode', 'default', PARAM_ALPHA);
$is_classic = optional_param('classic', 0, PARAM_INT);

// Check access
$systemcontext = context_system::instance();
$PAGE->set_context($systemcontext);
require_login();
if (!is_siteadmin() && !has_capability('moodle/course:create', $systemcontext)) {
    redirect(new moodle_url('/my/'));
}

$PAGE->set_url('/course/management.php', array('categoryid' => $categoryid, 'courseid' => $courseid));
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('coursemgmt', 'admin'));
$PAGE->set_heading(get_string('coursemgmt', 'admin'));

/* @var core_course_management_renderer|core_renderer $renderer */
$renderer = $PAGE->get_renderer('core_course', 'management');

echo $renderer->header();

if (!$is_classic) {
    // =========================================================================
    // VISTA MODERNA IINICIA - GESTIÓN DE CLASES Y CURSOS
    // =========================================================================
    $all_courses = $DB->get_records_select('course', 'id > 1', null, 'sortorder ASC, fullname ASC');
    $create_url = new moodle_url('/course/edit.php', ['category' => 1]);
    $classic_url = new moodle_url('/course/management.php', ['classic' => 1]);

    echo '<div class="iinicia-classes-container my-4">';
    
    // Top Bar: Section Title + Active Count + Create Button
    echo '<div class="d-flex flex-wrap align-items-center justify-content-between mb-4 pb-3 gap-3" style="border-bottom: 1px solid #e2e8f0;">';
    
    echo '<div class="d-flex align-items-center gap-2">';
    echo '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>';
    echo '<h3 class="h4 fw-bold mb-0" style="letter-spacing: -0.02em; color: #0f172a !important;">Clases y Cursos</h3>';
    echo '<span class="badge rounded-pill px-2.5 py-1 ms-2" style="font-size: 0.75rem; background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe;">' . count($all_courses) . ' materias</span>';
    echo '</div>';

    echo '<div class="d-flex align-items-center gap-2">';
    echo '<a href="' . $create_url->out() . '" class="btn btn-primary fw-semibold d-flex align-items-center gap-2 px-3 py-2 shadow-sm" style="border-radius: 0.5rem; background-color: #2563eb; border: none;">';
    echo '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>';
    echo '<span>Crear nueva clase</span>';
    echo '</a>';

    echo '<a href="' . $classic_url->out() . '" class="btn btn-outline-secondary btn-sm px-2.5 py-2 text-muted" title="Cambiar a vista de árbol tradicional de Moodle" style="border-radius: 0.5rem;">';
    echo '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>';
    echo '</a>';
    echo '</div>';

    echo '</div>'; // End Top Bar

    // Grid of Course Cards
    echo '<div class="iinicia-classes-grid">';
    
    $colors = ['#0284c7', '#059669', '#7c3aed', '#db2777', '#d97706', '#4f46e5'];
    $color_idx = 0;

    foreach ($all_courses as $c) {
        $courseobj = new core_course_list_element($c);
        $imgurl = '';
        foreach ($courseobj->get_course_overviewfiles() as $file) {
            if ($file->is_valid_image()) {
                $imgurl = moodle_url::make_file_url(
                    '/pluginfile.php',
                    '/' . $file->get_contextid() . '/' . $file->get_component() . '/' .
                    $file->get_filearea() . $file->get_filepath() . $file->get_filename(),
                    false
                )->out();
                break;
            }
        }

        $context = context_course::instance($c->id);
        $studentcount = count_enrolled_users($context);
        
        $view_url = new moodle_url('/course/view.php', ['id' => $c->id]);
        $edit_url = new moodle_url('/course/edit.php', ['id' => $c->id]);
        $users_url = new moodle_url('/user/index.php', ['id' => $c->id]);
        $grades_url = new moodle_url('/grade/report/grader/index.php', ['id' => $c->id]);
        $delete_url = new moodle_url('/course/delete.php', ['id' => $c->id]);

        $bg_color = $colors[$color_idx % count($colors)];
        $color_idx++;

        // 2-letter initials
        $words = preg_split('/\s+/', trim($c->fullname));
        $initials = strtoupper(substr($words[0] ?? 'C', 0, 1) . substr($words[1] ?? 'I', 0, 1));

        echo '<div class="iinicia-class-card" onclick="window.location.href=\'' . $view_url->out() . '\'">';
        
        // Card Top
        echo '<div class="iinicia-class-card-top">';
        
        // Thumbnail
        if (!empty($imgurl)) {
            echo '<img src="' . s($imgurl) . '" alt="' . s($c->fullname) . '" class="iinicia-class-thumb">';
        } else {
            echo '<div class="iinicia-class-initials" style="background-color: ' . $bg_color . ';">' . s($initials) . '</div>';
        }

        // Details
        echo '<div class="iinicia-class-info">';
        echo '<span class="iinicia-class-code">' . s($c->shortname) . '</span>';
        echo '<h4 class="iinicia-class-title" title="' . s($c->fullname) . '">' . s($c->fullname) . '</h4>';
        echo '</div>';

        // Three Dots Dropdown (stop propagation)
        echo '<div class="dropdown" onclick="event.stopPropagation();">';
        echo '<button class="btn btn-sm btn-icon text-muted p-1" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="border: none; background: transparent;">';
        echo '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"></circle><circle cx="19" cy="12" r="1"></circle><circle cx="5" cy="12" r="1"></circle></svg>';
        echo '</button>';
        echo '<ul class="dropdown-menu dropdown-menu-end shadow-sm" style="background-color: #ffffff; border: 1px solid #e2e8f0;">';
        echo '<li><a class="dropdown-item text-dark" href="' . $view_url->out() . '">🚀 Gestionar clase y contenidos</a></li>';
        echo '<li><a class="dropdown-item text-dark" href="' . $edit_url->out() . '">⚙️ Editar configuración</a></li>';
        echo '<li><a class="dropdown-item text-dark" href="' . $users_url->out() . '">👥 Alumnos y matrícula (' . $studentcount . ')</a></li>';
        echo '<li><a class="dropdown-item text-dark" href="' . $grades_url->out() . '">📊 Libro de calificaciones</a></li>';
        echo '<li><hr class="dropdown-divider" style="border-color: #f1f5f9;"></li>';
        echo '<li><a class="dropdown-item text-danger" href="' . $delete_url->out() . '">🗑️ Eliminar curso</a></li>';
        echo '</ul>';
        echo '</div>';

        echo '</div>'; // End Card Top

        // Card Bottom
        echo '<div class="iinicia-class-card-bottom" onclick="event.stopPropagation();">';
        
        echo '<a href="' . $view_url->out() . '" class="iinicia-quick-action text-primary fw-bold ms-auto" title="Entrar a gestionar clase">';
        echo '<span>Gestionar →</span>';
        echo '</a>';

        echo '</div>'; // End Card Bottom

        echo '</div>'; // End Class Card
    }

    echo '</div>'; // End Grid
    echo '</div>'; // End Container

    echo $renderer->footer();
    exit;
}

// =========================================================================
// FALLBACK A VISTA CLÁSICA DE MOODLE
// =========================================================================
$viewmode = optional_param('viewmode', 'default', PARAM_ALPHA);
$PAGE->set_url('/course/management.php', array('categoryid' => $categoryid, 'courseid' => $courseid, 'classic' => 1));

$category = null;
if ($categoryid) {
    $category = core_course_category::get($categoryid);
}
$course = null;
if ($courseid) {
    $course = get_course($courseid);
}

$displaycategorylisting = ($viewmode === 'default' || $viewmode === 'combined' || $viewmode === 'categories');
$displaycourselisting = ($viewmode === 'default' || $viewmode === 'combined' || $viewmode === 'courses');
$displaycoursedetail = (isset($courseid));

$class = '';
if ($viewmode === 'default' || $viewmode === 'combined') {
    $class .= ' viewmode-combined';
} else {
    $class .= ' viewmode-'.$viewmode;
}

echo $renderer->management_form_start();
echo $renderer->grid_start('course-category-listings', $class);

if ($displaycategorylisting) {
    echo $renderer->grid_column_start(core_course_management_renderer::COURSE_DEFAULT_CATEGORY_SIZE, 'category-listing');
    echo $renderer->category_listing($category);
    echo $renderer->grid_column_end();
}
if ($displaycourselisting) {
    echo $renderer->grid_column_start(core_course_management_renderer::COURSE_DEFAULT_COURSE_SIZE, 'course-listing');
    echo $renderer->course_listing($category, $course, $page, 20, $viewmode);
    echo $renderer->grid_column_end();
}
echo $renderer->grid_end();
echo $renderer->management_form_end();

echo $renderer->footer();

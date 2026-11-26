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
 * My Moodle -- a user's personal dashboard
 *
 * @package    moodlecore
 * @subpackage my
 * @copyright  2010 Remote-Learner.net
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../config.php');
require_once($CFG->dirroot . '/my/lib.php');

redirect_if_major_upgrade_required();

$edit   = optional_param('edit', null, PARAM_BOOL);
$reset  = optional_param('reset', null, PARAM_BOOL);

require_login();

$hassiteconfig = has_capability('moodle/site:config', context_system::instance());
if ($hassiteconfig && moodle_needs_upgrading()) {
    redirect(new moodle_url('/admin/index.php'));
}

\core\hub\registration::registration_reminder('/my/index.php');

$strmymoodle = get_string('myhome');

if (empty($CFG->enabledashboard)) {
    $defaultpage = get_default_home_page();
    if ($defaultpage == HOMEPAGE_MYCOURSES) {
        redirect(new moodle_url('/my/courses.php'));
    } else if ($defaultpage == HOMEPAGE_SITE) {
        redirect(new moodle_url('/'));
    } else if ($defaultpage == HOMEPAGE_USER) {
        redirect(new moodle_url('/user/preferences.php'));
    } else {
        throw new moodle_exception('error:dashboardisdisabled', 'my');
    }
}

if (isguestuser()) {
    if (empty($CFG->allowguestmymoodle)) {
        redirect(new moodle_url('/', array('redirect' => 0)));
    }
    $userid = null;
    $USER->editing = $edit = 0;
    $context = context_system::instance();
    $PAGE->set_blocks_editing_capability('moodle/my:configsyspages');
    $strguest = get_string('guest');
    $pagetitle = "$strmymoodle ($strguest)";
} else {
    $userid = $USER->id;
    $context = context_user::instance($USER->id);
    $PAGE->set_blocks_editing_capability('moodle/my:manageblocks');
    $pagetitle = $strmymoodle;
}

if (!$currentpage = my_get_page($userid, MY_PAGE_PRIVATE)) {
    throw new \moodle_exception('mymoodlesetup');
}

$params = array();
$PAGE->set_context($context);
$PAGE->set_url('/my/index.php', $params);
$PAGE->set_pagelayout('mydashboard');
$PAGE->set_docs_path('dashboard');
$is_teacher = false;
if (!is_siteadmin() && !empty($USER->id) && $USER->id > 2) {
    $is_teacher = $DB->record_exists_sql("
        SELECT 1 FROM {role_assignments} ra
        JOIN {role} r ON r.id = ra.roleid
        WHERE ra.userid = :userid AND r.shortname IN ('editingteacher', 'teacher', 'coursecreator')
    ", ['userid' => $USER->id]);

    if (!$is_teacher) {
        $is_teacher = $DB->record_exists('iinicia_solicitudes', [
            'email' => $USER->email,
            'requested_role' => 'maestro',
            'status' => 'aprobado'
        ]);
    }
}

// Permitir ancho completo a todos los dashboards modernos de IINICIA
// if (!is_siteadmin() && !$is_teacher) {
//     $PAGE->add_body_class('limitedwidth');
// }
$PAGE->set_pagetype('my-index');
$PAGE->blocks->add_region('content');
$PAGE->set_subpage($currentpage->id);
$PAGE->set_title($pagetitle);
$PAGE->set_heading($pagetitle);

if (!isguestuser()) {
    if (get_home_page() != HOMEPAGE_MY) {
        if (optional_param('setdefaulthome', false, PARAM_BOOL) && confirm_sesskey()) {
            set_user_preference('user_home_page_preference', HOMEPAGE_MY);
            redirect($PAGE->url);
        } else if (!empty($CFG->defaulthomepage) && $CFG->defaulthomepage == HOMEPAGE_USER) {
            $frontpagenode = $PAGE->settingsnav->add(get_string('frontpagesettings'), null, navigation_node::TYPE_SETTING, null);
            $frontpagenode->force_open();
            $frontpagenode->add(
                get_string('makethismyhome'),
                new moodle_url('/my/', ['setdefaulthome' => 1, 'sesskey' => sesskey()]),
                navigation_node::TYPE_SETTING,
            );
        }
    }
}

if (empty($CFG->forcedefaultmymoodle) && $PAGE->user_allowed_editing()) {
    if ($reset !== null) {
        if (!is_null($userid)) {
            require_sesskey();
            if (!$currentpage = my_reset_page($userid, MY_PAGE_PRIVATE)) {
                throw new \moodle_exception('reseterror', 'my');
            }
            redirect(new moodle_url('/my'));
        }
    } else if ($edit !== null) {
        $USER->editing = $edit;
    } else {
        if ($currentpage->userid) {
            if (!empty($USER->editing)) {
                $edit = 1;
            } else {
                $edit = 0;
            }
        } else {
            if (!$currentpage = my_copy_page($USER->id, MY_PAGE_PRIVATE)) {
                throw new \moodle_exception('mymoodlesetup');
            }
            $context = context_user::instance($USER->id);
            $PAGE->set_context($context);
            $PAGE->set_subpage($currentpage->id);
            $USER->editing = $edit = 0;
        }
    }

    $params = array('edit' => !$edit);
    $resetbutton = '';
    if (!$currentpage->userid) {
        $editstring = get_string('updatemymoodleon');
        $params['edit'] = 1;
    } else if (empty($edit)) {
        $editstring = get_string('updatemymoodleon');
    } else {
        $editstring = get_string('updatemymoodleoff');
        $resetbutton = $OUTPUT->single_button(
            new moodle_url('/my/index.php', ['edit' => 1, 'reset' => 1]),
            get_string('resetpage', 'my'),
            options: [
                'data-modal' => 'confirmation',
                'data-modal-content-str' => json_encode(['resetpageconfirm', 'my']),
            ],
        );
    }

    $url = new moodle_url("$CFG->wwwroot/my/index.php", $params);
    $button = '';
    if (!$PAGE->theme->haseditswitch) {
        $button = $OUTPUT->single_button($url, $editstring);
    }
    $PAGE->set_button($resetbutton . $button);
} else {
    $USER->editing = $edit = 0;
}

echo $OUTPUT->header();

if (core_userfeedback::should_display_reminder()) {
    core_userfeedback::print_reminder_block();
}

// =========================================================================
// DASHBOARD DEL ADMINISTRADOR - CENTRO DE MANDO IINICIA
// =========================================================================
if (is_siteadmin()) {
    require_once($CFG->dirroot . '/user/lib.php');
    if (file_exists($CFG->dirroot . '/iinicia_supabase.php')) {
        require_once($CFG->dirroot . '/iinicia_supabase.php');
    } else if (file_exists('/var/www/html/iinicia_supabase.php')) {
        require_once('/var/www/html/iinicia_supabase.php');
    }

    $admin_msg = null;

    // Procesar Aprobación o Rechazo de Solicitud de Registro
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey()) {
        if (isset($_POST['iinicia_approve_solicitud'])) {
            $sol_id = clean_param($_POST['solicitud_id'], PARAM_INT);
            $sol = $DB->get_record('iinicia_solicitudes', ['id' => $sol_id]);
            if ($sol && $sol->status === 'pendiente') {
                $existing_user = $DB->get_record('user', ['email' => $sol->email, 'deleted' => 0]);
                if (!$existing_user) {
                    $base_username = strtolower(explode('@', $sol->email)[0]);
                    $base_username = clean_param($base_username, PARAM_ALPHANUM);
                    if (empty($base_username)) {
                        $base_username = 'usuario';
                    }
                    $username = $base_username;
                    $counter = 1;
                    while ($DB->record_exists('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id])) {
                        $username = $base_username . $counter;
                        $counter++;
                    }

                    $parts = preg_split('/\s+/', trim($sol->fullname));
                    $firstname = $parts[0] ?? 'Usuario';
                    $lastname = isset($parts[1]) ? implode(' ', array_slice($parts, 1)) : '.';

                    $new_u = new stdClass();
                    $new_u->auth = 'manual';
                    $new_u->confirmed = 1;
                    $new_u->mnethostid = $CFG->mnet_localhost_id;
                    $new_u->username = $username;
                    $new_u->firstname = $firstname;
                    $new_u->lastname = $lastname;
                    $new_u->email = $sol->email;
                    $new_u->password = $sol->password;
                    $new_u->lang = 'es';
                    $new_u->timecreated = time();
                    $new_u->timemodified = time();

                    $new_user_id = user_create_user($new_u, false, false);
                } else {
                    $new_user_id = $existing_user->id;
                }

                // Asignar rol según solicitud
                $syscontext = context_system::instance();
                if ($sol->requested_role === 'admin') {
                    role_assign(1, $new_user_id, $syscontext->id);
                } else if ($sol->requested_role === 'coordinador') {
                    role_assign(2, $new_user_id, $syscontext->id);
                } else if ($sol->requested_role === 'maestro') {
                    role_assign(3, $new_user_id, $syscontext->id);
                }

                $DB->set_field('iinicia_solicitudes', 'status', 'aprobado', ['id' => $sol->id]);
                $DB->set_field('iinicia_solicitudes', 'timemodified', time(), ['id' => $sol->id]);
                if (function_exists('iinicia_supabase_update_status')) {
                    iinicia_supabase_update_status($sol->email, 'aprobado');
                }

                $role_labels = [
                    'alumno' => 'Alumno',
                    'maestro' => 'Maestro',
                    'coordinador' => 'Coordinador Académico',
                    'aspirante' => 'Aspirante',
                    'admin' => 'Admind'
                ];
                $rlabel = $role_labels[$sol->requested_role] ?? 'Alumno';
                $admin_msg = ['type' => 'success', 'text' => "¡Solicitud de <strong>" . s($sol->fullname) . "</strong> aprobada con éxito! Usuario creado con rol <strong>{$rlabel}</strong>."];
            }
        }

        if (isset($_POST['iinicia_reject_solicitud'])) {
            $sol_id = clean_param($_POST['solicitud_id'], PARAM_INT);
            $sol = $DB->get_record('iinicia_solicitudes', ['id' => $sol_id]);
            if ($sol) {
                $DB->set_field('iinicia_solicitudes', 'status', 'rechazado', ['id' => $sol->id]);
                $DB->set_field('iinicia_solicitudes', 'timemodified', time(), ['id' => $sol->id]);
                if (function_exists('iinicia_supabase_update_status')) {
                    iinicia_supabase_update_status($sol->email, 'rechazado');
                }
                $admin_msg = ['type' => 'info', 'text' => "La solicitud de registro de <strong>" . s($sol->fullname) . "</strong> ha sido rechazada."];
            }
        }

        // Procesar Edición de Usuario y Cambio de Rol
        if (isset($_POST['iinicia_update_user'])) {
            $uid = clean_param($_POST['user_id'], PARAM_INT);
            $fn = clean_param($_POST['firstname'], PARAM_NOTAGS);
            $ln = clean_param($_POST['lastname'], PARAM_NOTAGS);
            $em = clean_param($_POST['email'], PARAM_EMAIL);
            $nrole = clean_param($_POST['role'], PARAM_ALPHA);

            $u = $DB->get_record('user', ['id' => $uid, 'deleted' => 0]);
            if ($u) {
                $u->firstname = $fn;
                $u->lastname = $ln;
                $u->email = $em;
                $DB->update_record('user', $u);

                $syscontext = context_system::instance();
                // Desasignar roles previos a nivel sistema
                role_unassign(1, $u->id, $syscontext->id);
                role_unassign(2, $u->id, $syscontext->id);
                role_unassign(3, $u->id, $syscontext->id);
                role_unassign(5, $u->id, $syscontext->id);

                if ($nrole === 'admin') {
                    role_assign(1, $u->id, $syscontext->id);
                } else if ($nrole === 'coordinador') {
                    role_assign(2, $u->id, $syscontext->id);
                } else if ($nrole === 'maestro') {
                    role_assign(3, $u->id, $syscontext->id);
                } else if ($nrole === 'alumno' || $nrole === 'aspirante') {
                    role_assign(5, $u->id, $syscontext->id);
                }

                // Sincronizar en iinicia_solicitudes
                $sol = $DB->get_record('iinicia_solicitudes', ['email' => $em]);
                if (!$sol) {
                    $sol = $DB->get_record('iinicia_solicitudes', ['email' => $u->email]);
                }
                if ($sol) {
                    $DB->set_field('iinicia_solicitudes', 'fullname', trim($fn . ' ' . $ln), ['id' => $sol->id]);
                    $DB->set_field('iinicia_solicitudes', 'email', $em, ['id' => $sol->id]);
                    $DB->set_field('iinicia_solicitudes', 'requested_role', $nrole, ['id' => $sol->id]);
                    $DB->set_field('iinicia_solicitudes', 'timemodified', time(), ['id' => $sol->id]);
                }

                $role_labels = [
                    'alumno' => 'Alumno',
                    'maestro' => 'Maestro',
                    'coordinador' => 'Coordinador Académico',
                    'aspirante' => 'Aspirante',
                    'admin' => 'Administrador'
                ];
                $rlabel = $role_labels[$nrole] ?? ucfirst($nrole);
                $admin_msg = ['type' => 'success', 'text' => "¡Información y rol de <strong>" . s($fn . ' ' . $ln) . "</strong> actualizados con éxito! Nuevo rol: <strong>{$rlabel}</strong>."];
            }
        }
    }

    // Datos y métricas para el Dashboard
    $total_courses = $DB->count_records_select('course', 'id > 1');
    if (function_exists('iinicia_sync_pending_from_supabase')) {
        iinicia_sync_pending_from_supabase($DB);
    }
    $pending_solicitudes = $DB->get_records('iinicia_solicitudes', ['status' => 'pendiente'], 'timecreated DESC');
    $pending_count = count($pending_solicitudes);

    $all_users = $DB->get_records_select('user', 'deleted = 0 AND suspended = 0 AND id > 1', null, 'firstname ASC, lastname ASC', 'id, firstname, lastname, email, username');
    $all_courses = $DB->get_records_select('course', 'id > 1', null, 'fullname ASC', 'id, fullname, shortname');

    // Mapeo de cursos por usuario
    $user_courses = [];
    foreach ($all_courses as $c) {
        $ccontext = context_course::instance($c->id);
        $cenrolled = get_enrolled_users($ccontext);
        foreach ($cenrolled as $eu) {
            if (!isset($user_courses[$eu->id])) {
                $user_courses[$eu->id] = [];
            }
            $user_courses[$eu->id][$c->id] = $c;
        }
    }

    $syscontext = context_system::instance();
    $coordinators_list = [];
    $teachers_list = [];
    $students_list = [];

    foreach ($all_users as $u) {
        // 1. Determinar rol principal
        $urole = 'alumno';
        if (is_siteadmin($u->id)) {
            $urole = 'admin';
        } else {
            $sysroles = get_user_roles($syscontext, $u->id);
            foreach ($sysroles as $sr) {
                if ($sr->roleid == 1) { $urole = 'admin'; break; }
                if ($sr->roleid == 2) { $urole = 'coordinador'; break; }
                if ($sr->roleid == 3 || $sr->roleid == 4) { $urole = 'maestro'; break; }
                if ($sr->roleid == 5) { $urole = 'alumno'; break; }
            }
        }

        // Consultar solicitud aprobada para roles explícitos
        $sol = $DB->get_record('iinicia_solicitudes', ['email' => $u->email, 'status' => 'aprobado']);
        if ($sol && in_array($sol->requested_role, ['admin', 'coordinador', 'maestro', 'alumno', 'aspirante'])) {
            $urole = $sol->requested_role;
        }

        // Reconocimiento por nombre o prefijos
        if (strpos(strtolower($u->username), 'coordinador') !== false || strpos(strtolower($u->email), 'coordinador') !== false) {
            $urole = 'coordinador';
        } else if ((strpos(strtolower($u->username), 'profesor') !== false || strpos(strtolower($u->firstname), 'dr.') !== false || strpos(strtolower($u->firstname), 'prof.') !== false || strpos(strtolower($u->firstname), 'ing.') !== false) && $urole !== 'coordinador') {
            if ($urole === 'alumno') $urole = 'maestro';
        }

        $uinfo = (object)[
            'user' => $u,
            'role' => $urole,
            'courses' => $user_courses[$u->id] ?? []
        ];

        if ($urole === 'coordinador') {
            $coordinators_list[$u->id] = $uinfo;
        } else if ($urole === 'maestro') {
            $teachers_list[$u->id] = $uinfo;
        } else {
            // Alumnos y Aspirantes
            $students_list[$u->id] = $uinfo;
        }
    }

    $total_coordinators = count($coordinators_list);
    $total_teachers = count($teachers_list);
    $total_students = count($students_list);
    if ($total_students === 0) {
        $total_students = max(1, count($all_users) - $total_teachers - $total_coordinators - 1);
    }

    $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    $meses = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    $current_date_str = $dias[date('w')] . ', ' . date('j') . ' ' . $meses[(int)date('n')] . ' ' . date('Y');
    ?>

    <style>
    /* Estilos del Dashboard Moderno del Administrador */
    .iinicia-admin-dashboard {
        max-width: 1440px;
        margin: 0 auto;
        width: 100%;
        padding: 0.5rem 0.5rem 3rem 0.5rem;
    }
    .iinicia-hero-banner {
        background: linear-gradient(135deg, #090d16 0%, #0f172a 45%, #1e1b4b 100%);
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 1.25rem;
        box-shadow: 0 16px 36px -8px rgba(0, 0, 0, 0.22);
        position: relative;
        overflow: hidden;
    }
    .iinicia-hero-banner::after {
        content: '';
        position: absolute;
        top: -60px;
        right: -60px;
        width: 260px;
        height: 260px;
        background: radial-gradient(circle, rgba(59, 130, 246, 0.2) 0%, rgba(59, 130, 246, 0) 70%);
        pointer-events: none;
    }
    .iinicia-kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
        gap: 1.25rem;
        margin-bottom: 2rem;
    }
    .iinicia-kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1rem;
        padding: 1.25rem 1.35rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
        transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        display: flex;
        align-items: center;
        gap: 1.15rem;
    }
    .iinicia-kpi-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 22px -4px rgba(0, 0, 0, 0.08);
        border-color: #cbd5e1;
    }
    .iinicia-kpi-icon {
        width: 52px;
        height: 52px;
        min-width: 52px;
        border-radius: 0.85rem;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.35rem;
    }
    .iinicia-kpi-num {
        font-size: 1.85rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.1;
        letter-spacing: -0.03em;
    }
    .iinicia-kpi-label {
        font-size: 0.825rem;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        margin-top: 0.15rem;
    }
    .iinicia-kpi-desc {
        font-size: 0.75rem;
        color: #94a3b8;
        margin-top: 0.1rem;
    }
    .iinicia-admin-card-hub {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1.15rem;
        padding: 1.5rem;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        height: 100%;
        min-height: 250px;
        transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.25s ease, border-color 0.25s ease;
        cursor: pointer;
    }
    .iinicia-admin-card-hub:hover {
        transform: translateY(-5px);
        box-shadow: 0 16px 32px -6px rgba(0, 0, 0, 0.08);
        border-color: #93c5fd;
    }
    .iinicia-hub-icon {
        width: 54px;
        height: 54px;
        border-radius: 0.95rem;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 1.25rem;
    }
    .iinicia-hub-title {
        font-size: 1.15rem;
        font-weight: 800;
        color: #0f172a;
        margin-bottom: 0.5rem;
        letter-spacing: -0.02em;
    }
    .iinicia-hub-desc {
        font-size: 0.825rem;
        color: #64748b;
        line-height: 1.5;
        margin-bottom: 1.25rem;
    }
    .iinicia-dashboard-body {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 350px;
        gap: 1.75rem;
    }
    @media (max-width: 1024px) {
        .iinicia-dashboard-body {
            grid-template-columns: 1fr;
        }
    }
    .iinicia-modern-course-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 1.5rem;
    }
    .iinicia-modern-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1.15rem;
        overflow: hidden;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.04);
        transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.25s ease, border-color 0.25s ease;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .iinicia-modern-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 18px 34px -6px rgba(0, 0, 0, 0.1);
        border-color: #93c5fd;
    }
    .iinicia-card-cover {
        height: 140px;
        position: relative;
        overflow: hidden;
        background-color: #1e293b;
    }
    .iinicia-card-cover-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.35s ease;
    }
    .iinicia-modern-card:hover .iinicia-card-cover-img {
        transform: scale(1.06);
    }
    .iinicia-card-cover-overlay {
        position: absolute;
        inset: 0;
        background: linear-gradient(to top, rgba(15, 23, 42, 0.8) 0%, rgba(15, 23, 42, 0.15) 60%, rgba(15, 23, 42, 0) 100%);
    }
    .iinicia-card-code-badge {
        position: absolute;
        top: 12px;
        left: 12px;
        background: rgba(15, 23, 42, 0.75);
        backdrop-filter: blur(6px);
        color: #ffffff;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        padding: 0.3rem 0.65rem;
        border-radius: 0.5rem;
        border: 1px solid rgba(255, 255, 255, 0.15);
    }
    .iinicia-sidebar-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1.15rem;
        padding: 1.4rem;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
    }
    .iinicia-sidebar-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 1.25rem;
        padding-bottom: 0.75rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .iinicia-sidebar-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    </style>

    <div class="iinicia-admin-dashboard my-2">
        <!-- Notificaciones de éxito / alerta -->
        <?php if ($admin_msg): ?>
            <div class="alert alert-<?php echo ($admin_msg['type'] === 'info' ? 'info' : 'success'); ?> d-flex align-items-center gap-2 py-2.5 px-3 mb-4 rounded-3 shadow-xs" style="<?php echo ($admin_msg['type'] === 'info' ? 'background-color: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af;' : 'background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46;'); ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                <div><?php echo $admin_msg['text']; ?></div>
            </div>
        <?php endif; ?>

        <!-- BANNER DE BIENVENIDA ADMINISTRADOR -->
        <div class="iinicia-hero-banner p-4 mb-4">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                <div class="d-flex align-items-center gap-3">
                    <div class="d-flex align-items-center justify-content-center rounded-3 shadow-sm text-white fw-bold fs-4" style="width: 58px; height: 58px; background: linear-gradient(135deg, #1d4ed8 0%, #2563eb 100%); border: 1px solid rgba(255, 255, 255, 0.2);">
                        AD
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <span class="badge rounded-pill fw-bold" style="background: rgba(59, 130, 246, 0.2); color: #93c5fd; border: 1px solid rgba(147, 197, 253, 0.3); font-size: 0.72rem; letter-spacing: 0.05em; padding: 0.2rem 0.65rem;">
                                ADMINISTRACIÓN GENERAL • PERÍODO 2026-1
                            </span>
                        </div>
                        <h3 class="fw-bold text-white mb-0" style="font-size: 1.45rem; letter-spacing: -0.02em;">
                            ¡Bienvenido de nuevo, Administrador Académico! 🛡️
                        </h3>
                        <div class="text-white-50 small mt-0.5" style="font-size: 0.84rem;">
                            Centro de Control, Supervisión y Gestión Global del Campus Virtual IINICIA
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="px-3.5 py-2 rounded-3 text-white d-inline-flex align-items-center gap-2 shadow-xs" style="background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.12); font-size: 0.85rem; font-weight: 600;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-info"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                        <span><?php echo $current_date_str; ?></span>
                    </div>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-3 fw-bold d-inline-flex align-items-center gap-1.5" style="font-size: 0.82rem;">
                        <span class="rounded-circle bg-success d-inline-block" style="width: 8px; height: 8px;"></span>
                        <span>Sistema Activo</span>
                    </span>
                </div>
            </div>
        </div>

        <!-- 4 TARJETAS DE INDICADORES PRINCIPALES (KPIS) -->
        <div class="iinicia-kpi-grid">
            <!-- KPI 1: Materias Activas -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #eff6ff; color: #2563eb;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo count($all_courses); ?></div>
                    <div class="iinicia-kpi-label">Materias Activas</div>
                    <div class="iinicia-kpi-desc">Catálogo institucional</div>
                </div>
            </div>

            <!-- KPI 2: Alumnos -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #f5f3ff; color: #7c3aed;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo $total_students; ?></div>
                    <div class="iinicia-kpi-label">Alumnos Registrados</div>
                    <div class="iinicia-kpi-desc">Población estudiantil</div>
                </div>
            </div>

            <!-- KPI 3: Docentes -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #ecfdf5; color: #059669;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 10v6M2 10l10-5 10 5-10 5z"></path><path d="M6 12v5c3 3 9 3 12 0v-5"></path></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo $total_teachers; ?></div>
                    <div class="iinicia-kpi-label">Plantilla Docente</div>
                    <div class="iinicia-kpi-desc">Claustro académico</div>
                </div>
            </div>

            <!-- KPI 4: Solicitudes Pendientes -->
            <div class="iinicia-kpi-card" style="<?php echo $pending_count > 0 ? 'border-color: #f59e0b; background: #fffdf5;' : ''; ?>">
                <div class="iinicia-kpi-icon" style="background-color: #fffbeb; color: #d97706;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num <?php echo $pending_count > 0 ? 'text-warning' : ''; ?>"><?php echo $pending_count; ?></div>
                    <div class="iinicia-kpi-label">Solicitudes Nuevas</div>
                    <div class="iinicia-kpi-desc"><?php echo $pending_count > 0 ? 'Pendientes de autorizar' : 'Al corriente'; ?></div>
                </div>
            </div>
        </div>

        <!-- 5 GRANDES TARJETAS DEL CENTRO DE MANDO ADMINISTRATIVO -->
        <div class="row g-4 mb-4">
            <!-- 1. Administrar Cursos -->
            <div class="col-12 col-md-6 col-lg-4 col-xl">
                <div class="iinicia-admin-card-hub iinicia-anim-fade-up iinicia-stagger-1" onclick="window.location.href='/course/management.php';">
                    <div>
                        <div class="iinicia-hub-icon shadow-xs" style="background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                        </div>
                        <h4 class="iinicia-hub-title">Administrar Cursos</h4>
                        <p class="iinicia-hub-desc">
                            Supervisa materias, asignaturas, contenidos, claves de grupo y portadas de cada materia.
                        </p>
                    </div>
                    <div class="d-flex flex-column gap-2 mt-auto" onclick="event.stopPropagation();">
                        <a href="/course/management.php" class="btn btn-primary fw-bold d-flex align-items-center justify-content-center gap-2 shadow-xs py-2.5" style="background-color: #2563eb; border: none; border-radius: 0.65rem; font-size: 0.95rem;">
                            <span>Gestionar Cursos</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                        </a>
                        <a href="/course/edit.php?category=1" class="btn btn-sm btn-outline-secondary fw-semibold d-flex align-items-center justify-content-center gap-1 py-1.5" style="border-radius: 0.5rem; font-size: 0.8rem; border-color: #cbd5e1; color: #475569;">
                            <span>+ Crear nueva clase</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- 2. Coordinación Académica (NUEVA TARJETA) -->
            <div class="col-12 col-md-6 col-lg-4 col-xl">
                <div class="iinicia-admin-card-hub iinicia-anim-fade-up iinicia-stagger-2" data-bs-toggle="modal" data-bs-target="#modalCoordinadores">
                    <div>
                        <div class="iinicia-hub-icon shadow-xs" style="background-color: #f0fdf4; color: #0284c7; border: 1px solid #bae6fd; background: #f0f9ff;">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>
                        </div>
                        <h4 class="iinicia-hub-title">Coordinación</h4>
                        <p class="iinicia-hub-desc">
                            Supervisa coordinadores académicos, directores de programa, facultades y edición de roles.
                        </p>
                    </div>
                    <div class="mt-auto" onclick="event.stopPropagation();">
                        <button type="button" class="btn w-100 fw-bold d-flex align-items-center justify-content-center gap-2 shadow-xs py-2.5" style="border-radius: 0.65rem; font-size: 0.95rem; background-color: #0284c7; color: #ffffff; border: none;" data-bs-toggle="modal" data-bs-target="#modalCoordinadores">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><polyline points="17 11 19 13 23 9"></polyline></svg>
                            <span>Ver Coordinadores</span>
                            <span class="badge rounded-pill bg-white text-dark fw-bold ms-1"><?php echo $total_coordinators; ?></span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- 3. Administrar Maestros -->
            <div class="col-12 col-md-6 col-lg-4 col-xl">
                <div class="iinicia-admin-card-hub iinicia-anim-fade-up iinicia-stagger-3" data-bs-toggle="modal" data-bs-target="#modalMaestros">
                    <div>
                        <div class="iinicia-hub-icon shadow-xs" style="background-color: #ecfdf5; color: #059669; border: 1px solid #a7f3d0;">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"></path><path d="M6 12v5c3 3 9 3 12 0v-5"></path></svg>
                        </div>
                        <h4 class="iinicia-hub-title">Maestros</h4>
                        <p class="iinicia-hub-desc">
                            Supervisa la plantilla docente, edita información y asigna o modifica roles de profesores.
                        </p>
                    </div>
                    <div class="mt-auto" onclick="event.stopPropagation();">
                        <button type="button" class="btn btn-outline-success w-100 fw-bold d-flex align-items-center justify-content-center gap-2 shadow-xs py-2.5" style="border-radius: 0.65rem; font-size: 0.95rem; border-color: #059669; color: #059669;" data-bs-toggle="modal" data-bs-target="#modalMaestros">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                            <span>Ver Maestros</span>
                            <span class="badge rounded-pill bg-success text-white fw-bold ms-1"><?php echo $total_teachers; ?></span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- 4. Administrar Alumnos -->
            <div class="col-12 col-md-6 col-lg-4 col-xl">
                <div class="iinicia-admin-card-hub iinicia-anim-fade-up iinicia-stagger-4" data-bs-toggle="modal" data-bs-target="#modalAlumnos">
                    <div>
                        <div class="iinicia-hub-icon shadow-xs" style="background-color: #f5f3ff; color: #7c3aed; border: 1px solid #ddd6fe;">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                        </div>
                        <h4 class="iinicia-hub-title">Alumnos</h4>
                        <p class="iinicia-hub-desc">
                            Directorio de estudiantes y aspirantes matriculados con opción de edición y promoción de rol.
                        </p>
                    </div>
                    <div class="mt-auto" onclick="event.stopPropagation();">
                        <button type="button" class="btn btn-outline-primary w-100 fw-bold d-flex align-items-center justify-content-center gap-2 shadow-xs py-2.5" style="border-radius: 0.65rem; font-size: 0.95rem; border-color: #7c3aed; color: #7c3aed;" data-bs-toggle="modal" data-bs-target="#modalAlumnos">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>
                            <span>Ver Alumnos</span>
                            <span class="badge rounded-pill text-white fw-bold ms-1" style="background-color: #7c3aed;"><?php echo $total_students; ?></span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- 5. Solicitudes de Registro -->
            <div class="col-12 col-md-6 col-lg-4 col-xl">
                <div class="iinicia-admin-card-hub iinicia-anim-fade-up iinicia-stagger-4" data-bs-toggle="modal" data-bs-target="#modalSolicitudes" style="border-color: #e2e8f0;">
                    <div>
                        <div class="iinicia-hub-icon shadow-xs" style="background-color: #fffbeb; color: #d97706; border: 1px solid #fef3c7;">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg>
                        </div>
                        <h4 class="iinicia-hub-title d-flex align-items-center justify-content-between">
                            <span>Solicitudes</span>
                            <?php if ($pending_count > 0): ?>
                                <span class="badge rounded-pill bg-danger iinicia-pulse-badge fs-6 px-2.5 py-1" title="<?php echo $pending_count; ?> solicitudes pendientes"><?php echo $pending_count; ?></span>
                            <?php endif; ?>
                        </h4>
                        <p class="iinicia-hub-desc">
                            Revisa y autoriza las nuevas cuentas de registro para Aspirantes, Maestros y Coordinadores.
                        </p>
                    </div>
                    <div class="mt-auto" onclick="event.stopPropagation();">
                        <button type="button" class="btn w-100 fw-bold d-flex align-items-center justify-content-center gap-2 shadow-xs py-2.5" style="background-color: #f59e0b; color: #ffffff; border: none; border-radius: 0.65rem; font-size: 0.95rem;" data-bs-toggle="modal" data-bs-target="#modalSolicitudes">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                            <span>Revisar</span>
                            <?php if ($pending_count > 0): ?>
                                <span class="badge rounded-pill bg-white text-dark fw-bold ms-1"><?php echo $pending_count; ?></span>
                            <?php endif; ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- CUERPO PRINCIPAL DEL DASHBOARD ADMINISTRATIVO: 2 COLUMNAS -->
        <div class="iinicia-dashboard-body mt-4">
            <!-- COLUMNA PRINCIPAL (IZQUIERDA): CATÁLOGO DE AULAS DEL CAMPUS -->
            <div>
                <div class="d-flex align-items-center justify-content-between mb-3.5 flex-wrap gap-2">
                    <div>
                        <h4 class="fw-bold text-dark mb-0.5 d-flex align-items-center gap-2" style="font-size: 1.2rem;">
                            <span>Aulas Virtuales y Materias del Campus</span>
                            <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle fs-6 px-2.5 py-0.5 fw-bold"><?php echo count($all_courses); ?> activas</span>
                        </h4>
                        <div class="text-muted small" style="font-size: 0.8rem;">
                            Supervisión directa de contenidos, docentes asignados y estudiantes matriculados
                        </div>
                    </div>
                    <a href="/course/edit.php?category=1" class="btn btn-primary btn-sm fw-bold px-3 py-2 rounded-3 d-inline-flex align-items-center gap-1.5 shadow-xs" style="background-color: #2563eb;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                        <span>+ Nueva Asignatura</span>
                    </a>
                </div>

                <div class="iinicia-modern-course-grid mb-4">
                    <?php 
                    require_once($CFG->dirroot . '/course/classes/list_element.php');
                    foreach ($all_courses as $c): 
                        $courseobj = new core_course_list_element($c);
                        $img_url = '';
                        foreach ($courseobj->get_course_overviewfiles() as $file) {
                            if ($file->is_valid_image()) {
                                $img_url = moodle_url::make_file_url(
                                    '/pluginfile.php',
                                    '/' . $file->get_contextid() . '/' . $file->get_component() . '/' .
                                    $file->get_filearea() . $file->get_filepath() . $file->get_filename(),
                                    false
                                )->out();
                                break;
                            }
                        }
                        if (empty($img_url)) {
                            $img_url = $CFG->wwwroot . '/api/image.php?course_id=' . $c->id;
                        }

                        $ccontext = context_course::instance($c->id);
                        $teachers = get_role_users(3, $ccontext);
                        if (empty($teachers)) {
                            $teachers = get_role_users(2, $ccontext);
                        }
                        $tname = !empty($teachers) ? fullname(reset($teachers)) : 'Sin docente asignado';
                        $students_count = count_enrolled_users($ccontext, 'mod/assign:submit');
                        $tasks_count = $DB->get_manager()->table_exists('iinicia_tasks') ? $DB->count_records('iinicia_tasks', ['courseid' => $c->id]) : 0;
                        $exams_count = $DB->get_manager()->table_exists('iinicia_examenes') ? $DB->count_records('iinicia_examenes', ['courseid' => $c->id]) : 0;
                    ?>
                        <div class="iinicia-modern-card">
                            <div class="iinicia-card-cover">
                                <img src="<?php echo $img_url; ?>" alt="<?php echo s($c->fullname); ?>" class="iinicia-card-cover-img" loading="lazy">
                                <div class="iinicia-card-cover-overlay"></div>
                                <span class="iinicia-card-code-badge"><?php echo s($c->shortname); ?></span>
                                <span class="badge rounded-pill fw-bold bg-success-subtle text-success border border-success-subtle position-absolute" style="bottom: 10px; left: 12px; font-size: 0.68rem; padding: 0.2rem 0.55rem;">
                                    ● Aula Activa
                                </span>
                            </div>
                            <div class="p-3.5 d-flex flex-column flex-grow-1 justify-content-between">
                                <div>
                                    <h5 class="fw-bold text-dark mb-1 text-truncate" title="<?php echo s($c->fullname); ?>" style="font-size: 1rem; line-height: 1.3;">
                                        <?php echo s($c->fullname); ?>
                                    </h5>
                                    <div class="d-flex align-items-center gap-1.5 text-muted small mb-2" style="font-size: 0.78rem;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                        <span class="text-truncate"><?php echo s($tname); ?></span>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 pt-2 border-top text-muted small flex-wrap" style="font-size: 0.72rem;">
                                        <span>👥 <strong><?php echo $students_count; ?></strong> Alumnos</span>
                                        <span>•</span>
                                        <span>📝 <strong><?php echo $tasks_count; ?></strong> Tareas</span>
                                        <span>•</span>
                                        <span>📄 <strong><?php echo $exams_count; ?></strong> Exámenes</span>
                                    </div>
                                </div>
                                <div class="d-flex gap-2 mt-3 pt-2 border-top">
                                    <a href="/course/view.php?id=<?php echo $c->id; ?>" class="btn btn-primary btn-sm fw-bold flex-grow-1 rounded-3 py-1.5 d-flex align-items-center justify-content-center gap-1" style="background-color: #2563eb; font-size: 0.82rem;">
                                        <span>Entrar al Aula</span>
                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                    </a>
                                    <a href="/course/edit.php?id=<?php echo $c->id; ?>" class="btn btn-light btn-sm border text-secondary rounded-3 px-2.5 py-1.5" title="Configurar Materia" style="font-size: 0.82rem;">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- COLUMNA LATERAL (DERECHA): WIDGETS Y CONTROL -->
            <div>
                <!-- Widget 1: Solicitudes de Registro Pendientes -->
                <div class="iinicia-sidebar-card mb-3.5">
                    <div class="iinicia-sidebar-header">
                        <h6 class="iinicia-sidebar-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-warning"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg>
                            <span>Solicitudes Nuevas</span>
                        </h6>
                        <span class="badge <?php echo $pending_count > 0 ? 'bg-danger text-white' : 'bg-light text-muted'; ?> rounded-pill fw-bold" style="font-size: 0.72rem;">
                            <?php echo $pending_count; ?> pendientes
                        </span>
                    </div>
                    <?php if ($pending_count > 0): ?>
                        <div class="p-3 rounded-3 border mb-3" style="background-color: #fffdf5; border-color: #fef3c7 !important;">
                            <div class="fw-bold text-dark small mb-1">¡Tienes <?php echo $pending_count; ?> cuentas por autorizar!</div>
                            <div class="text-muted small" style="font-size: 0.75rem;">
                                Nuevos usuarios han solicitado acceso desde la app móvil o web adjuntando su documento de identidad.
                            </div>
                        </div>
                        <button type="button" class="btn btn-warning w-100 fw-bold rounded-3 py-2 text-white d-flex align-items-center justify-content-center gap-1.5 shadow-2xs" style="background-color: #f59e0b; border: none; font-size: 0.85rem;" data-bs-toggle="modal" data-bs-target="#modalSolicitudes">
                            <span>Revisar y Validar Solicitudes</span>
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </button>
                    <?php else: ?>
                        <div class="text-center py-3 text-muted">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light text-success mb-2" style="width: 36px; height: 36px;">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            </div>
                            <div class="fw-bold text-dark small">Todo al día</div>
                            <div class="small text-muted" style="font-size: 0.75rem;">No hay solicitudes pendientes de validación.</div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Widget 2: Distribución de la Comunidad Académica -->
                <div class="iinicia-sidebar-card mb-3.5">
                    <div class="iinicia-sidebar-header">
                        <h6 class="iinicia-sidebar-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-primary"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                            <span>Comunidad Académica</span>
                        </h6>
                        <span class="badge bg-light text-muted rounded-pill fw-bold" style="font-size: 0.72rem;">
                            <?php echo count($all_users); ?> usuarios
                        </span>
                    </div>
                    <div class="d-flex flex-column gap-3">
                        <div>
                            <div class="d-flex justify-content-between text-muted small mb-1" style="font-size: 0.75rem;">
                                <span>Alumnos y Aspirantes</span>
                                <strong class="text-dark"><?php echo $total_students; ?></strong>
                            </div>
                            <div class="progress rounded-pill" style="height: 8px;">
                                <div class="progress-bar bg-primary" style="width: <?php echo min(100, ($total_students / max(1, count($all_users))) * 100); ?>%;"></div>
                            </div>
                        </div>
                        <div>
                            <div class="d-flex justify-content-between text-muted small mb-1" style="font-size: 0.75rem;">
                                <span>Plantilla de Maestros</span>
                                <strong class="text-dark"><?php echo $total_teachers; ?></strong>
                            </div>
                            <div class="progress rounded-pill" style="height: 8px;">
                                <div class="progress-bar bg-success" style="width: <?php echo min(100, ($total_teachers / max(1, count($all_users))) * 100); ?>%;"></div>
                            </div>
                        </div>
                        <div>
                            <div class="d-flex justify-content-between text-muted small mb-1" style="font-size: 0.75rem;">
                                <span>Coordinación Académica</span>
                                <strong class="text-dark"><?php echo $total_coordinators; ?></strong>
                            </div>
                            <div class="progress rounded-pill" style="height: 8px;">
                                <div class="progress-bar bg-info" style="width: <?php echo min(100, ($total_coordinators / max(1, count($all_users))) * 100); ?>%;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Widget 3: Accesos Directos de Administración -->
                <div class="iinicia-sidebar-card">
                    <div class="iinicia-sidebar-header">
                        <h6 class="iinicia-sidebar-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-secondary"><polyline points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polyline></svg>
                            <span>Accesos del Sistema</span>
                        </h6>
                    </div>
                    <div class="d-flex flex-column gap-2">
                        <a href="/admin/search.php" class="btn btn-light btn-sm border text-start py-2 px-3 rounded-3 d-flex align-items-center justify-content-between fw-semibold" style="font-size: 0.8rem; color: #334155;">
                            <span>⚙️ Administración del Sitio</span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </a>
                        <a href="/course/management.php" class="btn btn-light btn-sm border text-start py-2 px-3 rounded-3 d-flex align-items-center justify-content-between fw-semibold" style="font-size: 0.8rem; color: #334155;">
                            <span>📚 Gestión de Categorías</span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </a>
                        <a href="/admin/tool/uploaduser/index.php" class="btn btn-light btn-sm border text-start py-2 px-3 rounded-3 d-flex align-items-center justify-content-between fw-semibold" style="font-size: 0.8rem; color: #334155;">
                            <span>📥 Subida Masiva de Usuarios</span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </a>
                        <a href="/report/log/index.php" class="btn btn-light btn-sm border text-start py-2 px-3 rounded-3 d-flex align-items-center justify-content-between fw-semibold" style="font-size: 0.8rem; color: #334155;">
                            <span>📋 Informes y Logs de Seguridad</span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: SOLICITUDES DE REGISTRO PENDIENTES -->
    <div class="modal fade" id="modalSolicitudes" tabindex="-1" aria-labelledby="modalSolicitudesLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom py-3 px-4">
                    <div class="d-flex align-items-center gap-2">
                        <div class="d-flex align-items-center justify-content-center rounded-circle" style="width: 36px; height: 36px; background-color: #fef3c7; color: #b45309;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold mb-0" id="modalSolicitudesLabel" style="color: #0f172a;">Solicitudes de Registro Pendientes de Aprobación</h5>
                            <p class="small text-muted mb-0">Autoriza o rechaza los accesos solicitados desde la pantalla de login.</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <?php if ($pending_count > 0): ?>
                        <div class="table-responsive rounded-3 overflow-hidden" style="border: 1px solid #e2e8f0;">
                            <table class="table table-hover align-middle mb-0" style="font-size: 0.875rem;">
                                <thead>
                                    <tr style="background-color: #f8fafc; border-bottom: 2px solid #e2e8f0; color: #475569; font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.05em;">
                                        <th class="ps-3 py-2.5">Solicitante</th>
                                        <th class="py-2.5">Correo Electrónico</th>
                                        <th class="py-2.5">Rol Solicitado</th>
                                        <th class="py-2.5">Documento / INE</th>
                                        <th class="py-2.5">Fecha de Registro</th>
                                        <th class="text-end pe-3 py-2.5">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pending_solicitudes as $sol): 
                                        $role_badge = '';
                                        if ($sol->requested_role === 'maestro') {
                                            $role_badge = '<span class="badge rounded-pill" style="background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;">👨‍🏫 Maestro</span>';
                                        } else if ($sol->requested_role === 'coordinador') {
                                            $role_badge = '<span class="badge rounded-pill" style="background-color: #fffbeb; color: #b45309; border: 1px solid #fde68a;">👔 Coordinador</span>';
                                        } else if ($sol->requested_role === 'aspirante') {
                                            $role_badge = '<span class="badge rounded-pill" style="background-color: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0;">📋 Aspirante</span>';
                                        } else if ($sol->requested_role === 'admin') {
                                            $role_badge = '<span class="badge rounded-pill" style="background-color: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe;">🛡️ Admind</span>';
                                        } else {
                                            $role_badge = '<span class="badge rounded-pill" style="background-color: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe;">🎓 Alumno</span>';
                                        }

                                        $words = preg_split('/\s+/', trim($sol->fullname));
                                        $initials = strtoupper(substr($words[0] ?? 'U', 0, 1) . substr($words[1] ?? 'S', 0, 1));
                                    ?>
                                        <tr>
                                            <td class="ps-3 py-3">
                                                <div class="d-flex align-items-center gap-2.5">
                                                    <div class="d-flex align-items-center justify-content-center fw-bold rounded-circle shadow-xs" style="width: 36px; height: 36px; min-width: 36px; background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.8rem;">
                                                        <?php echo s($initials); ?>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold" style="color: #0f172a;"><?php echo s($sol->fullname); ?></div>
                                                        <span class="badge bg-light text-muted border" style="font-size: 0.7rem;">ID #<?php echo $sol->id; ?></span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="py-3">
                                                <span class="font-monospace text-secondary" style="font-size: 0.825rem;"><?php echo s($sol->email); ?></span>
                                            </td>
                                            <td class="py-3">
                                                <?php echo $role_badge; ?>
                                            </td>
                                            <td class="py-3">
                                                <?php if (!empty($sol->document_url)): ?>
                                                    <a href="<?php echo s($sol->document_url); ?>" target="_blank" class="btn btn-xs btn-outline-primary d-inline-flex align-items-center gap-1.5 py-1 px-2.5 rounded-pill fw-semibold shadow-xs" style="font-size: 0.75rem; text-decoration: none;">
                                                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                                                        <span>Ver INE / Doc</span>
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted small" style="font-size: 0.75rem;">Sin archivo</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-3 text-muted small" style="font-size: 0.8rem;">
                                                <?php echo userdate($sol->timecreated, '%d/%m/%Y %H:%M'); ?>
                                            </td>
                                            <td class="text-end pe-3 py-3">
                                                <div class="d-inline-flex align-items-center gap-2">
                                                    <!-- Formulario Aceptar -->
                                                    <form method="post" action="/my/index.php" class="d-inline" onsubmit="return confirm('¿Aprobar solicitud y crear cuenta para <?php echo s(addslashes($sol->fullname)); ?>?');">
                                                        <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                                        <input type="hidden" name="iinicia_approve_solicitud" value="1">
                                                        <input type="hidden" name="solicitud_id" value="<?php echo $sol->id; ?>">
                                                        <button type="submit" class="btn btn-sm btn-success fw-semibold d-inline-flex align-items-center gap-1 shadow-xs px-2.5 py-1.5" style="border-radius: 0.5rem; font-size: 0.78rem;">
                                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                            <span>Aprobar</span>
                                                        </button>
                                                    </form>

                                                    <!-- Formulario Rechazar -->
                                                    <form method="post" action="/my/index.php" class="d-inline" onsubmit="return confirm('¿Rechazar solicitud de <?php echo s(addslashes($sol->fullname)); ?>?');">
                                                        <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                                                        <input type="hidden" name="iinicia_reject_solicitud" value="1">
                                                        <input type="hidden" name="solicitud_id" value="<?php echo $sol->id; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold d-inline-flex align-items-center gap-1 px-2.5 py-1.5" style="border-radius: 0.5rem; font-size: 0.78rem;">
                                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                                            <span>Rechazar</span>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="p-5 rounded-3 text-center" style="background-color: #f8fafc; border: 1px dashed #cbd5e1;">
                            <div class="mb-3 d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 50px; height: 50px; background-color: #ecfdf5; color: #059669;">
                                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                            </div>
                            <h5 class="fw-bold mb-1" style="color: #0f172a;">¡Estás al día!</h5>
                            <p class="small text-muted mb-0">No hay solicitudes de registro pendientes por revisar en este momento.</p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer border-top py-2.5 px-4">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" style="border-radius: 0.5rem;">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
    </div>

    <!-- MODAL: PLANTILLA DE MAESTROS -->
    <div class="modal fade" id="modalMaestros" tabindex="-1" aria-labelledby="modalMaestrosLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom py-3 px-4">
                    <div class="d-flex align-items-center gap-2">
                        <div class="d-flex align-items-center justify-content-center rounded-circle" style="width: 32px; height: 32px; background-color: #ecfdf5; color: #059669;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"></path><path d="M6 12v5c3 3 9 3 12 0v-5"></path></svg>
                        </div>
                        <h5 class="modal-title fw-bold mb-0" id="modalMaestrosLabel" style="color: #0f172a;">Plantilla de Maestros y Docentes</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="table-responsive rounded-3" style="border: 1px solid #e2e8f0;">
                        <table class="table table-hover align-middle mb-0" style="font-size: 0.85rem;">
                            <thead style="background-color: #f8fafc; color: #475569; font-size: 0.72rem; text-transform: uppercase;">
                                <tr>
                                    <th class="ps-3 py-2.5">Docente</th>
                                    <th class="py-2.5">Correo</th>
                                    <th class="py-2.5">Rol Actual</th>
                                    <th class="py-2.5">Clases Asignadas</th>
                                    <th class="py-2.5 text-center pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teachers_list as $tinfo): 
                                    $u = $tinfo->user;
                                    $words = preg_split('/\s+/', trim(fullname($u)));
                                    $initials = strtoupper(substr($words[0] ?? 'D', 0, 1) . substr($words[1] ?? 'T', 0, 1));
                                ?>
                                    <tr>
                                        <td class="ps-3 py-2.5">
                                            <div class="d-flex align-items-center gap-2.5">
                                                <div class="d-flex align-items-center justify-content-center fw-bold rounded-circle" style="width: 34px; height: 34px; min-width: 34px; background-color: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.8rem;">
                                                    <?php echo s($initials); ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold" style="color: #0f172a;"><?php echo s(fullname($u)); ?></div>
                                                    <div class="small text-muted" style="font-size: 0.72rem;">@<?php echo s($u->username); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-2.5 text-secondary" style="font-size: 0.82rem;">
                                            <?php echo s($u->email); ?>
                                        </td>
                                        <td class="py-2.5">
                                            <span class="badge rounded-pill fw-semibold" style="background-color: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; font-size: 0.75rem;">👨‍🏫 Maestro Titular</span>
                                        </td>
                                        <td class="py-2.5">
                                            <?php if (count($tinfo->courses) > 0): ?>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?php foreach ($tinfo->courses as $tc): ?>
                                                        <a href="/course/view.php?id=<?php echo $tc->id; ?>" class="badge text-decoration-none" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.75rem;">
                                                            <?php echo s($tc->shortname); ?>
                                                        </a>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small">Sin clases asignadas</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-2.5 text-center pe-3">
                                            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1.5 py-1 px-2.5 rounded-3 btn-edit-user"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalEditarUsuario"
                                                data-id="<?php echo $u->id; ?>"
                                                data-firstname="<?php echo s($u->firstname); ?>"
                                                data-lastname="<?php echo s($u->lastname); ?>"
                                                data-email="<?php echo s($u->email); ?>"
                                                data-role="<?php echo s($tinfo->role); ?>">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                                <span>Editar</span>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer border-top py-2.5 px-4">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" style="border-radius: 0.5rem;">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: COORDINACIÓN ACADÉMICA (NUEVO) -->
    <div class="modal fade" id="modalCoordinadores" tabindex="-1" aria-labelledby="modalCoordinadoresLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom py-3 px-4">
                    <div class="d-flex align-items-center gap-2">
                        <div class="d-flex align-items-center justify-content-center rounded-circle" style="width: 32px; height: 32px; background-color: #f0f9ff; color: #0284c7;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>
                        </div>
                        <h5 class="modal-title fw-bold mb-0" id="modalCoordinadoresLabel" style="color: #0f172a;">Directorio de Coordinadores Académicos</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <?php if (count($coordinators_list) > 0): ?>
                        <div class="table-responsive rounded-3" style="border: 1px solid #e2e8f0;">
                            <table class="table table-hover align-middle mb-0" style="font-size: 0.85rem;">
                                <thead style="background-color: #f8fafc; color: #475569; font-size: 0.72rem; text-transform: uppercase;">
                                    <tr>
                                        <th class="ps-3 py-2.5">Coordinador</th>
                                        <th class="py-2.5">Correo Institucional</th>
                                        <th class="py-2.5">Rol Oficial</th>
                                        <th class="py-2.5">Cursos Supervisados</th>
                                        <th class="py-2.5 text-center pe-3">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($coordinators_list as $cinfo): 
                                        $u = $cinfo->user;
                                        $words = preg_split('/\s+/', trim(fullname($u)));
                                        $initials = strtoupper(substr($words[0] ?? 'C', 0, 1) . substr($words[1] ?? 'A', 0, 1));
                                    ?>
                                        <tr>
                                            <td class="ps-3 py-2.5">
                                                <div class="d-flex align-items-center gap-2.5">
                                                    <div class="d-flex align-items-center justify-content-center fw-bold rounded-circle" style="width: 34px; height: 34px; min-width: 34px; background-color: #f0f9ff; color: #0284c7; border: 1px solid #bae6fd; font-size: 0.8rem;">
                                                        <?php echo s($initials); ?>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold" style="color: #0f172a;"><?php echo s(fullname($u)); ?></div>
                                                        <div class="small text-muted" style="font-size: 0.72rem;">@<?php echo s($u->username); ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="py-2.5 text-secondary" style="font-size: 0.82rem;">
                                                <?php echo s($u->email); ?>
                                            </td>
                                            <td class="py-2.5">
                                                <span class="badge rounded-pill fw-semibold" style="background-color: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; font-size: 0.75rem;">👔 Coordinador Académico</span>
                                            </td>
                                            <td class="py-2.5">
                                                <span class="badge rounded-pill" style="background-color: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; font-size: 0.75rem;">Supervisión Global</span>
                                            </td>
                                            <td class="py-2.5 text-center pe-3">
                                                <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1.5 py-1 px-2.5 rounded-3 btn-edit-user"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalEditarUsuario"
                                                    data-id="<?php echo $u->id; ?>"
                                                    data-firstname="<?php echo s($u->firstname); ?>"
                                                    data-lastname="<?php echo s($u->lastname); ?>"
                                                    data-email="<?php echo s($u->email); ?>"
                                                    data-role="<?php echo s($cinfo->role); ?>">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                                    <span>Editar</span>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <p class="text-muted small mb-0">No hay coordinadores registrados en este momento.</p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer border-top py-2.5 px-4">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" style="border-radius: 0.5rem;">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: DIRECTORIO DE ALUMNOS Y ASPIRANTES -->
    <div class="modal fade" id="modalAlumnos" tabindex="-1" aria-labelledby="modalAlumnosLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <div class="modal-header border-bottom py-3 px-4">
                    <div class="d-flex align-items-center gap-2">
                        <div class="d-flex align-items-center justify-content-center rounded-circle" style="width: 32px; height: 32px; background-color: #f5f3ff; color: #7c3aed;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                        </div>
                        <h5 class="modal-title fw-bold mb-0" id="modalAlumnosLabel" style="color: #0f172a;">Directorio de Alumnos y Aspirantes</h5>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="table-responsive rounded-3" style="border: 1px solid #e2e8f0;">
                        <table class="table table-hover align-middle mb-0" style="font-size: 0.85rem;">
                            <thead style="background-color: #f8fafc; color: #475569; font-size: 0.72rem; text-transform: uppercase;">
                                <tr>
                                    <th class="ps-3 py-2.5">Estudiante</th>
                                    <th class="py-2.5">Correo</th>
                                    <th class="py-2.5">Rol Actual</th>
                                    <th class="py-2.5">Clases Matriculadas</th>
                                    <th class="py-2.5 text-center pe-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($students_list as $sinfo): 
                                    $u = $sinfo->user;
                                    $words = preg_split('/\s+/', trim(fullname($u)));
                                    $initials = strtoupper(substr($words[0] ?? 'A', 0, 1) . substr($words[1] ?? 'L', 0, 1));
                                    $is_asp = ($sinfo->role === 'aspirante');
                                ?>
                                    <tr>
                                        <td class="ps-3 py-2.5">
                                            <div class="d-flex align-items-center gap-2.5">
                                                <div class="d-flex align-items-center justify-content-center fw-bold rounded-circle" style="width: 34px; height: 34px; min-width: 34px; background-color: <?php echo $is_asp ? '#fffbeb' : '#f5f3ff'; ?>; color: <?php echo $is_asp ? '#b45309' : '#6d28d9'; ?>; border: 1px solid <?php echo $is_asp ? '#fde68a' : '#ddd6fe'; ?>; font-size: 0.8rem;">
                                                    <?php echo s($initials); ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold" style="color: #0f172a;"><?php echo s(fullname($u)); ?></div>
                                                    <div class="small text-muted" style="font-size: 0.72rem;">@<?php echo s($u->username); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-2.5 text-secondary" style="font-size: 0.82rem;">
                                            <?php echo s($u->email); ?>
                                        </td>
                                        <td class="py-2.5">
                                            <?php if ($is_asp): ?>
                                                <span class="badge rounded-pill fw-semibold" style="background-color: #fffbeb; color: #b45309; border: 1px solid #fde68a; font-size: 0.75rem;">📋 Aspirante</span>
                                            <?php else: ?>
                                                <span class="badge rounded-pill fw-semibold" style="background-color: #f5f3ff; color: #6d28d9; border: 1px solid #ddd6fe; font-size: 0.75rem;">🎓 Alumno Oficial</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-2.5">
                                            <?php if (count($sinfo->courses) > 0): ?>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?php foreach ($sinfo->courses as $sc): ?>
                                                        <a href="/course/view.php?id=<?php echo $sc->id; ?>" class="badge text-decoration-none" style="background-color: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-size: 0.75rem;">
                                                            <?php echo s($sc->shortname); ?>
                                                        </a>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small">Sin clases matriculadas</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-2.5 text-center pe-3">
                                            <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1.5 py-1 px-2.5 rounded-3 btn-edit-user"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalEditarUsuario"
                                                data-id="<?php echo $u->id; ?>"
                                                data-firstname="<?php echo s($u->firstname); ?>"
                                                data-lastname="<?php echo s($u->lastname); ?>"
                                                data-email="<?php echo s($u->email); ?>"
                                                data-role="<?php echo s($sinfo->role); ?>">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                                <span>Editar</span>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer border-top py-2.5 px-4">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" style="border-radius: 0.5rem;">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: EDITAR INFORMACIÓN Y ROL DE USUARIO -->
    <div class="modal fade" id="modalEditarUsuario" tabindex="-1" aria-labelledby="modalEditarUsuarioLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow-lg">
                <form method="post" action="/my/">
                    <input type="hidden" name="sesskey" value="<?php echo sesskey(); ?>">
                    <input type="hidden" name="iinicia_update_user" value="1">
                    <input type="hidden" name="user_id" id="edit_user_id" value="">
                    
                    <div class="modal-header border-bottom py-3 px-4">
                        <div class="d-flex align-items-center gap-2">
                            <div class="d-flex align-items-center justify-content-center rounded-circle" style="width: 32px; height: 32px; background-color: #eff6ff; color: #2563eb;">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                            </div>
                            <h5 class="modal-title fw-bold mb-0" id="modalEditarUsuarioLabel" style="color: #0f172a;">Editar Información y Rol</h5>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    
                    <div class="modal-body p-4">
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="form-label text-uppercase fw-bold small text-muted mb-1" style="font-size: 0.72rem;">Nombre(s)</label>
                                <input type="text" name="firstname" id="edit_firstname" class="form-control rounded-3" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label text-uppercase fw-bold small text-muted mb-1" style="font-size: 0.72rem;">Apellidos</label>
                                <input type="text" name="lastname" id="edit_lastname" class="form-control rounded-3" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label text-uppercase fw-bold small text-muted mb-1" style="font-size: 0.72rem;">Correo Electrónico</label>
                                <input type="email" name="email" id="edit_email" class="form-control rounded-3" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label text-uppercase fw-bold small text-muted mb-1" style="font-size: 0.72rem;">Rol en la Plataforma</label>
                                <select name="role" id="edit_role" class="form-select rounded-3 py-2 fw-semibold">
                                    <option value="alumno">🎓 Alumno (Estudiante Oficial)</option>
                                    <option value="aspirante">📋 Aspirante (En Proceso de Admisión)</option>
                                    <option value="maestro">👨‍🏫 Maestro (Docente Titular)</option>
                                    <option value="coordinador">👔 Coordinador Académico</option>
                                    <option value="admin">🛡️ Administrador del Sistema</option>
                                </select>
                                <div class="form-text small mt-1">Al guardar, los permisos y privilegios se actualizarán en toda la plataforma.</div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer border-top py-2.5 px-4 d-flex justify-content-between">
                        <button type="button" class="btn btn-sm btn-light border" data-bs-dismiss="modal" style="border-radius: 0.5rem;">Cancelar</button>
                        <button type="submit" class="btn btn-sm btn-primary fw-bold px-3" style="background-color: #2563eb; border-radius: 0.5rem;">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var editBtns = document.querySelectorAll('.btn-edit-user');
        editBtns.forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                var uid = this.getAttribute('data-id');
                var fn = this.getAttribute('data-firstname');
                var ln = this.getAttribute('data-lastname');
                var em = this.getAttribute('data-email');
                var ro = this.getAttribute('data-role');

                var idField = document.getElementById('edit_user_id');
                var fnField = document.getElementById('edit_firstname');
                var lnField = document.getElementById('edit_lastname');
                var emField = document.getElementById('edit_email');
                var roField = document.getElementById('edit_role');

                if (idField) idField.value = uid || '';
                if (fnField) fnField.value = fn || '';
                if (lnField) lnField.value = ln || '';
                if (emField) emField.value = em || '';
                if (roField) roField.value = ro || 'alumno';
            });
        });
    });
    </script>
    <?php
    echo $OUTPUT->footer();
    exit;
}

// =========================================================================
// DASHBOARD DEL MAESTRO / PROFESOR - IINICIA (DISEÑO MODERNO & EXPANDIDO)
// =========================================================================
if ($is_teacher) {
    require_once($CFG->libdir . '/enrollib.php');
    $teacher_courses = enrol_get_users_courses($USER->id, true, 'id, fullname, shortname, summary, format');
    $course_ids = array_keys($teacher_courses);

    $words = preg_split('/\s+/', trim(fullname($USER)));
    $user_initials = strtoupper(substr($words[0] ?? 'P', 0, 1) . substr($words[1] ?? 'R', 0, 1));

    // Estadísticas generales y por curso
    $total_students = 0;
    $total_exams = 0;
    $total_tasks = 0;
    $course_stats = [];

    foreach ($course_ids as $cid) {
        $course_stats[$cid] = ['students' => 0, 'exams' => 0, 'tasks' => 0];
    }

    if (!empty($course_ids)) {
        list($csql, $cparams) = $DB->get_in_or_equal($course_ids);
        
        // Estudiantes únicos en los cursos del profesor
        $total_students = (int)$DB->count_records_sql("
            SELECT COUNT(DISTINCT ue.userid)
            FROM {user_enrolments} ue
            JOIN {enrol} e ON e.id = ue.enrolid
            JOIN {role_assignments} ra ON ra.userid = ue.userid
            JOIN {role} r ON r.id = ra.roleid
            WHERE e.courseid $csql AND r.shortname = 'student'
        ", $cparams);

        // Estudiantes por cada curso
        $enrol_counts = $DB->get_records_sql("
            SELECT e.courseid, COUNT(DISTINCT ue.userid) as cnt
            FROM {user_enrolments} ue
            JOIN {enrol} e ON e.id = ue.enrolid
            JOIN {role_assignments} ra ON ra.userid = ue.userid
            JOIN {role} r ON r.id = ra.roleid
            WHERE e.courseid $csql AND r.shortname = 'student'
            GROUP BY e.courseid
        ", $cparams);
        foreach ($enrol_counts as $ec) {
            if (isset($course_stats[$ec->courseid])) {
                $course_stats[$ec->courseid]['students'] = (int)$ec->cnt;
            }
        }

        // Exámenes
        if ($DB->get_manager()->table_exists('iinicia_examenes')) {
            $total_exams = (int)$DB->count_records_select('iinicia_examenes', "courseid $csql", $cparams);
            $exam_counts = $DB->get_records_sql("
                SELECT courseid, COUNT(*) as cnt
                FROM {iinicia_examenes}
                WHERE courseid $csql
                GROUP BY courseid
            ", $cparams);
            foreach ($exam_counts as $exc) {
                if (isset($course_stats[$exc->courseid])) {
                    $course_stats[$exc->courseid]['exams'] = (int)$exc->cnt;
                }
            }
        }

        // Tareas
        if ($DB->get_manager()->table_exists('iinicia_tasks')) {
            $total_tasks = (int)$DB->count_records_select('iinicia_tasks', "courseid $csql", $cparams);
            $task_counts = $DB->get_records_sql("
                SELECT courseid, COUNT(*) as cnt
                FROM {iinicia_tasks}
                WHERE courseid $csql
                GROUP BY courseid
            ", $cparams);
            foreach ($task_counts as $tkc) {
                if (isset($course_stats[$tkc->courseid])) {
                    $course_stats[$tkc->courseid]['tasks'] = (int)$tkc->cnt;
                }
            }
        }
    }

    // Próximos vencimientos de exámenes o tareas
    $upcoming_items = [];
    if (!empty($course_ids)) {
        list($csql, $cparams) = $DB->get_in_or_equal($course_ids);
        if ($DB->get_manager()->table_exists('iinicia_examenes')) {
            $recent_exams = $DB->get_records_select('iinicia_examenes', "courseid $csql", $cparams, 'duedate ASC', 'id, courseid, title, duedate, total_points', 0, 4);
            foreach ($recent_exams as $rex) {
                $upcoming_items[] = [
                    'type' => 'examen',
                    'title' => $rex->title,
                    'course' => $teacher_courses[$rex->courseid]->shortname ?? '',
                    'courseid' => $rex->courseid,
                    'duedate' => $rex->duedate,
                    'points' => $rex->total_points
                ];
            }
        }
        if ($DB->get_manager()->table_exists('iinicia_tasks')) {
            $recent_tasks = $DB->get_records_select('iinicia_tasks', "courseid $csql", $cparams, 'duedate ASC', 'id, courseid, title, duedate, points', 0, 4);
            foreach ($recent_tasks as $rtk) {
                $upcoming_items[] = [
                    'type' => 'tarea',
                    'title' => $rtk->title,
                    'course' => $teacher_courses[$rtk->courseid]->shortname ?? '',
                    'courseid' => $rtk->courseid,
                    'duedate' => $rtk->duedate,
                    'points' => $rtk->points
                ];
            }
        }
    }
    usort($upcoming_items, function($a, $b) {
        return $a['duedate'] <=> $b['duedate'];
    });
    $upcoming_items = array_slice($upcoming_items, 0, 5);

    // Paletas de gradientes para portadas
    $cover_gradients = [
        'linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%)', // Azul Real
        'linear-gradient(135deg, #065f46 0%, #059669 100%)', // Esmeralda
        'linear-gradient(135deg, #4c1d95 0%, #7c3aed 100%)', // Púrpura
        'linear-gradient(135deg, #9a3412 0%, #ea580c 100%)', // Ámbar Cálido
        'linear-gradient(135deg, #0f766e 0%, #0d9488 100%)', // Teal Océano
        'linear-gradient(135deg, #9f1239 0%, #e11d48 100%)'  // Rubí
    ];

    $dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    $meses = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    $current_date_str = $dias[date('w')] . ', ' . date('j') . ' ' . $meses[(int)date('n')] . ' ' . date('Y');
?>
    <style>
    /* Estilos del Dashboard Moderno del Docente */
    .iinicia-teacher-dashboard {
        max-width: 1440px;
        margin: 0 auto;
        width: 100%;
        padding: 1.5rem 0.75rem 3rem 0.75rem;
    }
    .pagelayout-mydashboard #page.drawers .main-inner {
        max-width: 100% !important;
        padding-left: 1rem !important;
        padding-right: 1rem !important;
    }
    .iinicia-hero-banner {
        background: linear-gradient(135deg, #090d16 0%, #0f172a 45%, #1e1b4b 100%);
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 1.25rem;
        box-shadow: 0 16px 36px -8px rgba(0, 0, 0, 0.22);
        position: relative;
        overflow: hidden;
    }
    .iinicia-hero-banner::after {
        content: '';
        position: absolute;
        top: -60px;
        right: -60px;
        width: 260px;
        height: 260px;
        background: radial-gradient(circle, rgba(59, 130, 246, 0.2) 0%, rgba(59, 130, 246, 0) 70%);
        pointer-events: none;
    }
    .iinicia-kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
        gap: 1.25rem;
        margin-bottom: 2rem;
    }
    .iinicia-kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1rem;
        padding: 1.25rem 1.35rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
        transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        display: flex;
        align-items: center;
        gap: 1.15rem;
    }
    .iinicia-kpi-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 22px -4px rgba(0, 0, 0, 0.08);
        border-color: #cbd5e1;
    }
    .iinicia-kpi-icon {
        width: 52px;
        height: 52px;
        min-width: 52px;
        border-radius: 0.85rem;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.35rem;
    }
    .iinicia-kpi-num {
        font-size: 1.85rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.1;
        letter-spacing: -0.03em;
    }
    .iinicia-kpi-label {
        font-size: 0.825rem;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        margin-top: 0.15rem;
    }
    .iinicia-kpi-desc {
        font-size: 0.75rem;
        color: #94a3b8;
        margin-top: 0.1rem;
    }
    .iinicia-dashboard-body {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 350px;
        gap: 1.75rem;
    }
    @media (max-width: 1024px) {
        .iinicia-dashboard-body {
            grid-template-columns: 1fr;
        }
    }
    .iinicia-modern-course-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 1.5rem;
    }
    .iinicia-modern-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1.15rem;
        overflow: hidden;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.04);
        transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.25s ease, border-color 0.25s ease;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .iinicia-modern-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 18px 34px -6px rgba(0, 0, 0, 0.1);
        border-color: #93c5fd;
    }
    .iinicia-card-cover {
        height: 140px;
        position: relative;
        overflow: hidden;
        background-color: #1e293b;
    }
    .iinicia-card-cover-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.35s ease;
    }
    .iinicia-modern-card:hover .iinicia-card-cover-img {
        transform: scale(1.06);
    }
    .iinicia-card-cover-overlay {
        position: absolute;
        inset: 0;
        background: linear-gradient(to top, rgba(15, 23, 42, 0.8) 0%, rgba(15, 23, 42, 0.15) 60%, rgba(15, 23, 42, 0) 100%);
    }
    .iinicia-card-code-badge {
        position: absolute;
        top: 12px;
        left: 12px;
        background: rgba(15, 23, 42, 0.75);
        backdrop-filter: blur(6px);
        color: #ffffff;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        padding: 0.3rem 0.65rem;
        border-radius: 0.5rem;
        border: 1px solid rgba(255, 255, 255, 0.15);
    }
    .iinicia-card-status-pill {
        position: absolute;
        bottom: 12px;
        left: 12px;
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        background: rgba(16, 185, 129, 0.2);
        backdrop-filter: blur(6px);
        color: #6ee7b7;
        border: 1px solid rgba(16, 185, 129, 0.35);
        font-size: 0.7rem;
        font-weight: 700;
        padding: 0.2rem 0.55rem;
        border-radius: 9999px;
    }
    .iinicia-card-body {
        padding: 1.35rem;
        flex-grow: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .iinicia-card-title {
        font-size: 1.12rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.35;
        margin-bottom: 0.75rem;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        min-height: 2.7rem;
    }
    .iinicia-card-meta-row {
        display: flex;
        align-items: center;
        gap: 0.85rem;
        padding: 0.75rem 0;
        margin-bottom: 1rem;
        border-top: 1px solid #f1f5f9;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.8rem;
        color: #64748b;
    }
    .iinicia-card-meta-item {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-weight: 600;
    }
    .iinicia-sidebar-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1.15rem;
        padding: 1.35rem;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
        margin-bottom: 1.5rem;
    }
    .iinicia-sidebar-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 1rem;
        padding-bottom: 0.65rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .iinicia-sidebar-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .iinicia-agenda-item {
        display: flex;
        align-items: flex-start;
        gap: 0.85rem;
        padding: 0.65rem 0;
        border-bottom: 1px solid #f8fafc;
        text-decoration: none !important;
        color: inherit;
        transition: background 0.15s ease;
    }
    .iinicia-agenda-item:last-child {
        border-bottom: none;
    }
    .iinicia-agenda-date {
        background: #f1f5f9;
        color: #334155;
        border-radius: 0.5rem;
        padding: 0.35rem 0.55rem;
        text-align: center;
        min-width: 48px;
        line-height: 1.1;
    }
    .iinicia-agenda-day {
        font-size: 1.05rem;
        font-weight: 800;
    }
    .iinicia-agenda-month {
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
    }
    .iinicia-quick-btn {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.75rem 1rem;
        border-radius: 0.75rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #334155;
        text-decoration: none !important;
        font-size: 0.85rem;
        font-weight: 600;
        transition: all 0.2s ease;
        margin-bottom: 0.5rem;
    }
    .iinicia-quick-btn:hover {
        background: #eff6ff;
        border-color: #bfdbfe;
        color: #1d4ed8;
        transform: translateX(3px);
    }
    </style>

    <div class="iinicia-teacher-dashboard">
        <!-- =========================================================
             BANNER HERO DOCENTE
             ========================================================= -->
        <div class="iinicia-hero-banner p-4 p-md-4.5 mb-4">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                <div class="d-flex align-items-center gap-3.5">
                    <div class="position-relative">
                        <div class="d-flex align-items-center justify-content-center rounded-4 shadow-sm" style="width: 64px; height: 64px; background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%); color: #ffffff; font-weight: 800; font-size: 1.35rem; border: 2px solid rgba(255, 255, 255, 0.2);">
                            <?php echo $user_initials; ?>
                        </div>
                        <span class="position-absolute bottom-0 end-0 translate-middle p-1.5 bg-success border border-white rounded-circle" title="En línea">
                            <span class="visually-hidden">En línea</span>
                        </span>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                            <span class="badge px-2.5 py-1 rounded-pill fw-bold" style="background-color: rgba(59, 130, 246, 0.2); color: #93c5fd; border: 1px solid rgba(59, 130, 246, 0.35); font-size: 0.72rem; letter-spacing: 0.06em;">
                                DOCENTE / PROFESOR
                            </span>
                            <span class="text-white-50 small d-none d-sm-inline">•</span>
                            <span class="text-white-50 small fw-semibold d-none d-sm-inline">
                                Período 2026-1
                            </span>
                        </div>
                        <h2 class="fw-bold mb-0 text-white" style="letter-spacing: -0.02em; font-size: 1.65rem;">
                            ¡Bienvenido de nuevo, <?php echo s(fullname($USER)); ?>! 👋
                        </h2>
                        <div class="text-white-50 small mt-1">
                            Centro de Control Docente y Gestión de Aulas Virtuales IINICIA
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="px-3.5 py-2 rounded-3 text-white d-inline-flex align-items-center gap-2 shadow-xs" style="background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.12); font-size: 0.85rem; font-weight: 600;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-info"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                        <span><?php echo $current_date_str; ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- =========================================================
             MÉTRICAS CLAVE / KPI ROW
             ========================================================= -->
        <div class="iinicia-kpi-grid">
            <!-- KPI 1: Materias -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #eff6ff; color: #2563eb;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo count($teacher_courses); ?></div>
                    <div class="iinicia-kpi-label">Materias Asignadas</div>
                    <div class="iinicia-kpi-desc">Carga académica activa</div>
                </div>
            </div>

            <!-- KPI 2: Estudiantes -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #ecfdf5; color: #059669;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo $total_students; ?></div>
                    <div class="iinicia-kpi-label">Alumnos Inscritos</div>
                    <div class="iinicia-kpi-desc">En todos tus grupos</div>
                </div>
            </div>

            <!-- KPI 3: Exámenes -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #f5f3ff; color: #7c3aed;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo $total_exams; ?></div>
                    <div class="iinicia-kpi-label">Exámenes Creados</div>
                    <div class="iinicia-kpi-desc">Evaluaciones del curso</div>
                </div>
            </div>

            <!-- KPI 4: Tareas -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #fffbeb; color: #d97706;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo $total_tasks; ?></div>
                    <div class="iinicia-kpi-label">Tareas Publicadas</div>
                    <div class="iinicia-kpi-desc">Entregas programadas</div>
                </div>
            </div>
        </div>

        <!-- =========================================================
             CUERPO PRINCIPAL: CLASES (IZQUIERDA) + AGENDA / WIDGETS (DERECHA)
             ========================================================= -->
        <div class="iinicia-dashboard-body">
            <!-- COLUMNA PRINCIPAL (CLASES ASIGNADAS) -->
            <div>
                <div class="d-flex align-items-center justify-content-between mb-3.5 flex-wrap gap-2">
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h4 class="fw-bold mb-0 text-dark" style="letter-spacing: -0.02em;">Mis Clases Asignadas</h4>
                            <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill fw-bold px-2.5 py-1" style="font-size: 0.78rem;">
                                <?php echo count($teacher_courses); ?> activas
                            </span>
                        </div>
                        <p class="text-muted small mb-0 mt-0.5">Selecciona un aula para gestionar publicaciones, tareas, exámenes y alumnos.</p>
                    </div>
                </div>

                <?php if (!empty($teacher_courses)): ?>
                    <div class="iinicia-modern-course-grid">
                        <?php 
                        $card_idx = 0;
                        foreach ($teacher_courses as $c): 
                            $courseobj = new core_course_list_element($c);
                            $img_url = '';
                            foreach ($courseobj->get_course_overviewfiles() as $file) {
                                if ($file->is_valid_image()) {
                                    $img_url = moodle_url::make_file_url(
                                        '/pluginfile.php',
                                        '/' . $file->get_contextid() . '/' . $file->get_component() . '/' .
                                        $file->get_filearea() . $file->get_filepath() . $file->get_filename(),
                                        false
                                    )->out();
                                    break;
                                }
                            }
                            $view_url = new moodle_url('/course/view.php', ['id' => $c->id]);
                            $exams_url = new moodle_url('/course/view.php', ['id' => $c->id, 'tab' => 'examenes']);
                            $tasks_url = new moodle_url('/course/view.php', ['id' => $c->id, 'tab' => 'tareas']);
                            $grades_url = new moodle_url('/grade/report/grader/index.php', ['id' => $c->id]);
                            $c_stats = $course_stats[$c->id] ?? ['students' => 0, 'exams' => 0, 'tasks' => 0];
                            $grad_bg = $cover_gradients[$card_idx % count($cover_gradients)];
                            $card_idx++;
                        ?>
                            <div class="iinicia-modern-card" onclick="window.location.href='<?php echo $view_url->out(); ?>'" style="cursor: pointer;">
                                <!-- Portada Visual Grande -->
                                <div class="iinicia-card-cover" style="background: <?php echo $grad_bg; ?>;">
                                    <?php if (!empty($img_url)): ?>
                                        <img src="<?php echo $img_url; ?>" alt="<?php echo s($c->fullname); ?>" class="iinicia-card-cover-img">
                                    <?php endif; ?>
                                    <div class="iinicia-card-cover-overlay"></div>
                                    
                                    <span class="iinicia-card-code-badge">
                                        <?php echo s($c->shortname); ?>
                                    </span>

                                    <div class="iinicia-card-status-pill">
                                        <span class="rounded-circle bg-success d-inline-block" style="width: 6px; height: 6px;"></span>
                                        <span>Aula Activa</span>
                                    </div>

                                    <!-- Menú de opciones rápido -->
                                    <div class="dropdown position-absolute" style="top: 10px; right: 10px;" onclick="event.stopPropagation();">
                                        <button class="btn btn-sm btn-icon rounded-circle d-flex align-items-center justify-content-center p-1.5" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="background: rgba(15, 23, 42, 0.75); backdrop-filter: blur(6px); border: 1px solid rgba(255, 255, 255, 0.2); color: #ffffff; width: 30px; height: 30px;">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"></circle><circle cx="19" cy="12" r="1"></circle><circle cx="5" cy="12" r="1"></circle></svg>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-lg rounded-3 py-1.5" style="background-color: #ffffff; border: 1px solid #e2e8f0; font-size: 0.85rem;">
                                            <li><a class="dropdown-item py-2 px-3 fw-semibold text-dark" href="<?php echo $view_url->out(); ?>">🚀 Entrar al Aula</a></li>
                                            <li><a class="dropdown-item py-2 px-3 text-secondary" href="<?php echo $exams_url->out(); ?>">📝 Exámenes de la clase</a></li>
                                            <li><a class="dropdown-item py-2 px-3 text-secondary" href="<?php echo $tasks_url->out(); ?>">📋 Tareas y Entregas</a></li>
                                            <li><hr class="dropdown-divider my-1"></li>
                                            <li><a class="dropdown-item py-2 px-3 text-secondary" href="<?php echo $grades_url->out(); ?>">📊 Calificaciones</a></li>
                                        </ul>
                                    </div>
                                </div>

                                <!-- Contenido de la Tarjeta -->
                                <div class="iinicia-card-body">
                                    <div>
                                        <h5 class="iinicia-card-title" title="<?php echo s($c->fullname); ?>">
                                            <?php echo s($c->fullname); ?>
                                        </h5>

                                        <div class="iinicia-card-meta-row">
                                            <div class="iinicia-card-meta-item" title="Alumnos inscritos">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-primary"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle></svg>
                                                <span><?php echo $c_stats['students']; ?> <?php echo $c_stats['students'] === 1 ? 'Alumno' : 'Alumnos'; ?></span>
                                            </div>
                                            <span class="text-muted">•</span>
                                            <div class="iinicia-card-meta-item" title="Exámenes registrados">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-purple" style="color: #8b5cf6;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                                                <span><?php echo $c_stats['exams']; ?> <?php echo $c_stats['exams'] === 1 ? 'Examen' : 'Exámenes'; ?></span>
                                            </div>
                                            <span class="text-muted">•</span>
                                            <div class="iinicia-card-meta-item" title="Tareas activas">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-warning"><polyline points="9 11 12 14 22 4"></polyline><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                                                <span><?php echo $c_stats['tasks']; ?> Tareas</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Acciones Principales -->
                                    <div class="d-flex align-items-center gap-2 pt-1" onclick="event.stopPropagation();">
                                        <a href="<?php echo $view_url->out(); ?>" class="btn btn-primary fw-bold flex-grow-1 py-2 rounded-3 d-inline-flex align-items-center justify-content-center gap-1.5 shadow-sm" style="background-color: #2563eb; border: none; font-size: 0.88rem;">
                                            <span>Entrar al Aula</span>
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                                        </a>
                                        <a href="<?php echo $grades_url->out(); ?>" class="btn btn-light border py-2 px-2.5 rounded-3 text-secondary" title="Ver Calificaciones">
                                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="card border-0 rounded-4 p-5 text-center shadow-sm" style="background-color: #ffffff; border: 1px dashed #cbd5e1 !important;">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 60px; height: 60px; background-color: #eff6ff; color: #2563eb;">
                            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                        </div>
                        <h5 class="fw-bold mb-1" style="color: #0f172a;">Aún no tienes clases asignadas</h5>
                        <p class="text-muted small mb-0">El administrador académico te asignará las materias correspondientes a tu carga docente.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- COLUMNA LATERAL (AGENDA & WIDGETS DOCENTES) -->
            <div>
                <!-- Widget 1: Agenda de Evaluaciones y Entregas -->
                <div class="iinicia-sidebar-card">
                    <div class="iinicia-sidebar-header">
                        <h6 class="iinicia-sidebar-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-primary"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                            <span>Agenda y Vencimientos</span>
                        </h6>
                        <span class="badge bg-light text-muted fw-semibold rounded-pill" style="font-size: 0.72rem;"><?php echo count($upcoming_items); ?> próximas</span>
                    </div>

                    <?php if (!empty($upcoming_items)): ?>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($upcoming_items as $item): 
                                $target_url = new moodle_url('/course/view.php', ['id' => $item['courseid'], 'tab' => ($item['type'] === 'examen' ? 'examenes' : 'tareas')]);
                                $is_exam = ($item['type'] === 'examen');
                                $item_badge_bg = $is_exam ? 'background-color: #f5f3ff; color: #7c3aed; border: 1px solid #ddd6fe;' : 'background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;';
                            ?>
                                <a href="<?php echo $target_url->out(); ?>" class="iinicia-agenda-item p-2 rounded-3">
                                    <div class="iinicia-agenda-date">
                                        <div class="iinicia-agenda-day"><?php echo date('j', $item['duedate']); ?></div>
                                        <div class="iinicia-agenda-month"><?php echo $meses[(int)date('n', $item['duedate'])]; ?></div>
                                    </div>
                                    <div style="flex-grow: 1; min-width: 0;">
                                        <div class="d-flex align-items-center gap-1.5 mb-0.5">
                                            <span class="badge rounded-pill fw-bold" style="<?php echo $item_badge_bg; ?> font-size: 0.68rem; padding: 0.15rem 0.5rem;">
                                                <?php echo $is_exam ? 'Examen' : 'Tarea'; ?>
                                            </span>
                                            <span class="small text-muted text-truncate fw-semibold" style="font-size: 0.72rem;">
                                                <?php echo s($item['course']); ?>
                                            </span>
                                        </div>
                                        <div class="fw-bold text-dark text-truncate" style="font-size: 0.85rem;" title="<?php echo s($item['title']); ?>">
                                            <?php echo s($item['title']); ?>
                                        </div>
                                        <div class="text-muted small" style="font-size: 0.72rem;">
                                            Vence: <?php echo date('H:i', $item['duedate']); ?> hrs • <?php echo $item['points']; ?> pts
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4 text-muted">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light text-success mb-2" style="width: 42px; height: 42px;">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            </div>
                            <div class="fw-bold text-dark small">Todo al día</div>
                            <div class="small text-muted" style="font-size: 0.75rem;">No hay entregas pendientes registradas.</div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Widget 2: Accesos Rápidos -->
                <div class="iinicia-sidebar-card">
                    <div class="iinicia-sidebar-header">
                        <h6 class="iinicia-sidebar-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-warning"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                            <span>Accesos Directos</span>
                        </h6>
                    </div>
                    <div>
                        <?php if (!empty($teacher_courses)): 
                            $first_c = reset($teacher_courses);
                        ?>
                            <a href="/course/view.php?id=<?php echo $first_c->id; ?>&tab=examenes" class="iinicia-quick-btn">
                                <span class="d-inline-flex align-items-center justify-content-center rounded-2 bg-primary bg-opacity-10 text-primary" style="width: 28px; height: 28px;">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                                </span>
                                <span>Crear Examen o Evaluación</span>
                            </a>
                            <a href="/course/view.php?id=<?php echo $first_c->id; ?>&tab=tareas" class="iinicia-quick-btn">
                                <span class="d-inline-flex align-items-center justify-content-center rounded-2 bg-warning bg-opacity-10 text-warning" style="width: 28px; height: 28px;">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                                </span>
                                <span>Asignar Nueva Tarea</span>
                            </a>
                            <a href="/grade/report/grader/index.php?id=<?php echo $first_c->id; ?>" class="iinicia-quick-btn">
                                <span class="d-inline-flex align-items-center justify-content-center rounded-2 bg-success bg-opacity-10 text-success" style="width: 28px; height: 28px;">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                                </span>
                                <span>Libro de Calificaciones</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Widget 3: Novedad IINICIA -->
                <div class="card border-0 rounded-4 p-3.5 text-white shadow-sm position-relative overflow-hidden" style="background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%);">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="badge bg-white bg-opacity-25 text-white rounded-pill px-2.5 py-1 fw-bold" style="font-size: 0.7rem;">
                            ✨ NUEVA FUNCIÓN
                        </span>
                    </div>
                    <h6 class="fw-bold mb-1.5 text-white">Exámenes Auto-calificables</h6>
                    <p class="small text-white-50 mb-3" style="font-size: 0.8rem; line-height: 1.4;">
                        Ahora puedes combinar preguntas abiertas y de opción múltiple. Las opciones múltiples son evaluadas automáticamente por el sistema al enviar el examen.
                    </p>
                    <?php if (!empty($teacher_courses)): ?>
                        <a href="/course/view.php?id=<?php echo reset($teacher_courses)->id; ?>&tab=examenes" class="btn btn-sm btn-light fw-bold text-primary rounded-pill px-3 py-1.5 shadow-sm" style="font-size: 0.8rem;">
                            Probar en mi clase →
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php
    echo $OUTPUT->footer();
    exit;
}

// =========================================================================
// DASHBOARD DEL ESTUDIANTE / ALUMNO - IINICIA (DISEÑO MODERNO & EXPANDIDO)
// =========================================================================
require_once($CFG->libdir . '/enrollib.php');
$student_courses = enrol_get_users_courses($USER->id, true, 'id, fullname, shortname, summary, format');
$cids = array_keys($student_courses);

$words = preg_split('/\s+/', trim(fullname($USER)));
$user_initials = strtoupper(substr($words[0] ?? 'E', 0, 1) . substr($words[1] ?? 'S', 0, 1));

// Estadísticas de exámenes, tareas e intentos del estudiante
$student_stats = [];
foreach ($cids as $cid) {
    $student_stats[$cid] = ['exams' => 0, 'tasks' => 0];
}

$my_exam_attempts = [];
if ($DB->get_manager()->table_exists('iinicia_examen_intentos')) {
    $att_records = $DB->get_records('iinicia_examen_intentos', ['userid' => $USER->id]);
    foreach ($att_records as $ar) {
        $my_exam_attempts[$ar->examid] = $ar;
    }
}

$total_exams = 0;
$total_tasks = 0;
$total_graded = 0;
$recent_graded_list = [];

if (!empty($cids)) {
    list($csql, $cparams) = $DB->get_in_or_equal($cids);

    if ($DB->get_manager()->table_exists('iinicia_examenes')) {
        $total_exams = (int)$DB->count_records_select('iinicia_examenes', "courseid $csql", $cparams);
        $exam_counts = $DB->get_records_sql("
            SELECT courseid, COUNT(*) as cnt
            FROM {iinicia_examenes}
            WHERE courseid $csql
            GROUP BY courseid
        ", $cparams);
        foreach ($exam_counts as $exc) {
            if (isset($student_stats[$exc->courseid])) {
                $student_stats[$exc->courseid]['exams'] = (int)$exc->cnt;
            }
        }
    }

    if ($DB->get_manager()->table_exists('iinicia_tasks')) {
        $total_tasks = (int)$DB->count_records_select('iinicia_tasks', "courseid $csql", $cparams);
        $task_counts = $DB->get_records_sql("
            SELECT courseid, COUNT(*) as cnt
            FROM {iinicia_tasks}
            WHERE courseid $csql
            GROUP BY courseid
        ", $cparams);
        foreach ($task_counts as $tkc) {
            if (isset($student_stats[$tkc->courseid])) {
                $student_stats[$tkc->courseid]['tasks'] = (int)$tkc->cnt;
            }
        }
    }
}

// Conteo y lista de exámenes calificados
foreach ($my_exam_attempts as $examid => $att) {
    $att_st = strtolower($att->status ?? '');
    if (in_array($att_st, ['calificado', 'graded'])) {
        $total_graded++;
        $ex_rec = $DB->get_record('iinicia_examenes', ['id' => $examid]);
        if ($ex_rec) {
            $recent_graded_list[] = [
                'exam_title' => $ex_rec->title,
                'course' => $student_courses[$ex_rec->courseid]->shortname ?? '',
                'courseid' => $ex_rec->courseid,
                'score' => $att->score,
                'total_points' => $att->total_points,
                'feedback' => $att->teacher_feedback,
                'date' => $att->timemodified
            ];
        }
    }
}

// =========================================================================
// CÁLCULO DE AVANCE POR MATERIA Y AVANCE GLOBAL PARA GRÁFICAS DEL ALUMNO
// =========================================================================
$course_progress_data = [];
$global_total_items = 0;
$global_completed_items = 0;
$global_grade_sum = 0;
$global_graded_count = 0;

$my_task_submissions = [];
if ($DB->get_manager()->table_exists('iinicia_task_submissions')) {
    $ts_records = $DB->get_records('iinicia_task_submissions', ['userid' => $USER->id]);
    foreach ($ts_records as $ts) {
        $my_task_submissions[$ts->taskid] = $ts;
        $ts_st = strtolower($ts->status ?? '');
        if (in_array($ts_st, ['graded', 'calificado'])) {
            $total_graded++;
        }
    }
}

foreach ($student_courses as $cid => $c) {
    $c_exams_total = $student_stats[$cid]['exams'] ?? 0;
    $c_tasks_total = $student_stats[$cid]['tasks'] ?? 0;
    $c_total_activities = $c_exams_total + $c_tasks_total;

    $c_completed_exams = 0;
    $c_course_grade_sum = 0;
    $c_course_graded_count = 0;

    if ($DB->get_manager()->table_exists('iinicia_examenes')) {
        $c_exam_list = $DB->get_records('iinicia_examenes', ['courseid' => $cid], '', 'id, total_points');
        foreach ($c_exam_list as $ex_item) {
            if (isset($my_exam_attempts[$ex_item->id])) {
                $att = $my_exam_attempts[$ex_item->id];
                $c_completed_exams++;
                if ($att->status === 'calificado' && $ex_item->total_points > 0) {
                    $grade_pct = ($att->score / $ex_item->total_points) * 100;
                    $c_course_grade_sum += $grade_pct;
                    $c_course_graded_count++;
                    $global_grade_sum += $grade_pct;
                    $global_graded_count++;
                }
            }
        }
    }

    $c_completed_tasks = 0;
    if ($DB->get_manager()->table_exists('iinicia_tasks')) {
        $c_task_list = $DB->get_records('iinicia_tasks', ['courseid' => $cid], '', 'id, points');
        foreach ($c_task_list as $tk_item) {
            if (isset($my_task_submissions[$tk_item->id])) {
                $sub = $my_task_submissions[$tk_item->id];
                $c_completed_tasks++;
                if (!empty($sub->grade) && $tk_item->points > 0) {
                    $grade_pct = ($sub->grade / $tk_item->points) * 100;
                    $c_course_grade_sum += $grade_pct;
                    $c_course_graded_count++;
                    $global_grade_sum += $grade_pct;
                    $global_graded_count++;
                }
            }
        }
    }

    $c_completed_total = $c_completed_exams + $c_completed_tasks;
    $c_pct = ($c_total_activities > 0) ? min(100, round(($c_completed_total / $c_total_activities) * 100)) : 100;
    $c_avg_grade = ($c_course_graded_count > 0) ? round($c_course_grade_sum / $c_course_graded_count, 1) : null;

    $global_total_items += $c_total_activities;
    $global_completed_items += $c_completed_total;

    $course_progress_data[$cid] = [
        'course' => $c,
        'total' => $c_total_activities,
        'completed' => $c_completed_total,
        'pct' => $c_pct,
        'avg_grade' => $c_avg_grade
    ];
}

$global_progress_pct = ($global_total_items > 0) ? min(100, round(($global_completed_items / $global_total_items) * 100)) : 100;
$global_avg_grade = ($global_graded_count > 0) ? round($global_grade_sum / $global_graded_count, 1) : null;

// =========================================================================
// TODAS LAS ACTIVIDADES GLOBALES Y AGENDA DE PENDIENTES
// - $all_activities_global: TODAS las tareas y exámenes (completadas + pendientes) para el Cuadrado Grande (Modal)
// - $active_upcoming_items: SOLO pendientes vigentes no vencidas para el Cuadrado Pequeño (Sidebar)
// =========================================================================
$all_activities_global = [];
$active_upcoming_items = [];
$overdue_items = [];
$now = time();

if (!empty($cids)) {
    list($csql, $cparams) = $DB->get_in_or_equal($cids);

    // 1. Exámenes (todos: completados, pendientes y vencidos)
    if ($DB->get_manager()->table_exists('iinicia_examenes')) {
        $exams = $DB->get_records_select('iinicia_examenes', "courseid $csql", $cparams, 'duedate ASC', 'id, courseid, title, duedate, total_points');
        foreach ($exams as $rex) {
            $is_completed = false;
            $status_type = 'pending';
            $grade_info = null;
            $status_label = 'Examen pendiente';
            $badge_style = 'background-color: #f5f3ff; color: #7c3aed; border: 1px solid #ddd6fe;';

            if (isset($my_exam_attempts[$rex->id])) {
                $att = $my_exam_attempts[$rex->id];
                $att_status = strtolower($att->status ?? '');
                if (in_array($att_status, ['calificado', 'graded'])) {
                    $is_completed = true;
                    $status_type = 'completed';
                    $grade_info = $att->score . ' / ' . $rex->total_points . ' pts';
                    $status_label = 'Calificado: ' . $grade_info;
                    $badge_style = 'background-color: #ecfdf5; color: #059669; border: 1px solid #a7f3d0;';
                } elseif (in_array($att_status, ['entregado', 'submitted', 'en_revision', 'completado']) || (!empty($att_status) && $att_status !== 'draft' && $att_status !== 'borrador')) {
                    $is_completed = true;
                    $status_type = 'completed';
                    $status_label = 'Entregado (En revisión)';
                    $badge_style = 'background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;';
                }
            }

            if (!$is_completed) {
                if ($rex->duedate < $now) {
                    $status_type = 'overdue';
                    $status_label = 'Vencido';
                    $badge_style = 'background-color: #fee2e2; color: #dc2626; border: 1px solid #fecaca;';
                } else {
                    $time_diff = $rex->duedate - $now;
                    if ($time_diff <= 86400) {
                        $status_label = 'Vence hoy';
                        $badge_style = 'background-color: #fef3c7; color: #d97706; border: 1px solid #fde68a;';
                    } elseif ($time_diff <= 172800) {
                        $status_label = 'Vence mañana';
                        $badge_style = 'background-color: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd;';
                    }
                }
            }

            $activity_item = [
                'type' => 'examen',
                'id' => $rex->id,
                'title' => $rex->title,
                'course' => $student_courses[$rex->courseid]->shortname ?? '',
                'coursename' => $student_courses[$rex->courseid]->fullname ?? '',
                'courseid' => $rex->courseid,
                'duedate' => $rex->duedate,
                'points' => $rex->total_points,
                'is_completed' => $is_completed,
                'status_type' => $status_type, // 'completed', 'pending', 'overdue'
                'status_label' => $status_label,
                'urgency_badge' => $badge_style,
                'grade_info' => $grade_info
            ];

            // Cuadrado grande: incluye todas las actividades
            $all_activities_global[] = $activity_item;

            // Cuadrado pequeño: solo pendientes
            if (!$is_completed) {
                if ($rex->duedate >= $now) {
                    $active_upcoming_items[] = $activity_item;
                } else {
                    $overdue_items[] = $activity_item;
                }
            }
        }
    }

    // 2. Tareas (todas: completadas, pendientes y vencidas)
    if ($DB->get_manager()->table_exists('iinicia_tasks')) {
        $tasks = $DB->get_records_select('iinicia_tasks', "courseid $csql", $cparams, 'duedate ASC', 'id, courseid, title, duedate, points');
        foreach ($tasks as $rtk) {
            $is_completed = false;
            $status_type = 'pending';
            $grade_info = null;
            $status_label = 'Por entregar';
            $badge_style = 'background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;';

            if (isset($my_task_submissions[$rtk->id])) {
                $sub = $my_task_submissions[$rtk->id];
                $sub_status = strtolower($sub->status ?? '');
                if (in_array($sub_status, ['graded', 'calificado'])) {
                    $is_completed = true;
                    $status_type = 'completed';
                    $grade_info = (isset($sub->grade) ? $sub->grade : '-') . ' / ' . $rtk->points . ' pts';
                    $status_label = 'Calificada: ' . $grade_info;
                    $badge_style = 'background-color: #ecfdf5; color: #059669; border: 1px solid #a7f3d0;';
                } elseif (in_array($sub_status, ['submitted', 'entregado', 'enviado', 'completado']) || (!empty($sub_status) && $sub_status !== 'draft' && $sub_status !== 'borrador')) {
                    $is_completed = true;
                    $status_type = 'completed';
                    $status_label = 'Entregada';
                    $badge_style = 'background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;';
                }
            }

            if (!$is_completed) {
                if ($rtk->duedate < $now) {
                    $status_type = 'overdue';
                    $status_label = 'Vencida';
                    $badge_style = 'background-color: #fee2e2; color: #dc2626; border: 1px solid #fecaca;';
                } else {
                    $time_diff = $rtk->duedate - $now;
                    if ($time_diff <= 86400) {
                        $status_label = 'Vence hoy';
                        $badge_style = 'background-color: #fef3c7; color: #d97706; border: 1px solid #fde68a;';
                    } elseif ($time_diff <= 172800) {
                        $status_label = 'Vence mañana';
                        $badge_style = 'background-color: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd;';
                    }
                }
            }

            $activity_item = [
                'type' => 'tarea',
                'id' => $rtk->id,
                'title' => $rtk->title,
                'course' => $student_courses[$rtk->courseid]->shortname ?? '',
                'coursename' => $student_courses[$rtk->courseid]->fullname ?? '',
                'courseid' => $rtk->courseid,
                'duedate' => $rtk->duedate,
                'points' => $rtk->points,
                'is_completed' => $is_completed,
                'status_type' => $status_type, // 'completed', 'pending', 'overdue'
                'status_label' => $status_label,
                'urgency_badge' => $badge_style,
                'grade_info' => $grade_info
            ];

            // Cuadrado grande: incluye todas las actividades
            $all_activities_global[] = $activity_item;

            // Cuadrado pequeño: solo pendientes
            if (!$is_completed) {
                if ($rtk->duedate >= $now) {
                    $active_upcoming_items[] = $activity_item;
                } else {
                    $overdue_items[] = $activity_item;
                }
            }
        }
    }
}

// Ordenar actividades del modal: pendientes primero, luego completadas
usort($all_activities_global, function($a, $b) {
    if ($a['is_completed'] !== $b['is_completed']) {
        return $a['is_completed'] ? 1 : -1;
    }
    return $a['duedate'] <=> $b['duedate'];
});

// Ordenar cuadrado pequeño por fecha de vencimiento más próxima
usort($active_upcoming_items, function($a, $b) {
    return $a['duedate'] <=> $b['duedate'];
});

// Alias para compatibilidad
$upcoming_items = array_merge($active_upcoming_items, $overdue_items);

// Paletas de gradientes para portadas
$cover_gradients = [
    'linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%)', // Azul Real
    'linear-gradient(135deg, #065f46 0%, #059669 100%)', // Esmeralda
    'linear-gradient(135deg, #4c1d95 0%, #7c3aed 100%)', // Púrpura
    'linear-gradient(135deg, #9a3412 0%, #ea580c 100%)', // Ámbar Cálido
    'linear-gradient(135deg, #0f766e 0%, #0d9488 100%)', // Teal Océano
    'linear-gradient(135deg, #9f1239 0%, #e11d48 100%)'  // Rubí
];

$dias = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
$meses = ['', 'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
$current_date_str = $dias[date('w')] . ', ' . date('j') . ' ' . $meses[(int)date('n')] . ' ' . date('Y');
?>
    <style>
    /* Estilos del Dashboard Moderno del Estudiante */
    .iinicia-student-dashboard {
        max-width: 1440px;
        margin: 0 auto;
        width: 100%;
        padding: 1.5rem 0.75rem 3rem 0.75rem;
    }
    .pagelayout-mydashboard #page.drawers .main-inner {
        max-width: 100% !important;
        padding-left: 1rem !important;
        padding-right: 1rem !important;
    }
    .iinicia-hero-banner-student {
        background: linear-gradient(135deg, #090d16 0%, #0f172a 45%, #1e1b4b 100%);
        border: 1px solid rgba(255, 255, 255, 0.08);
        border-radius: 1.25rem;
        box-shadow: 0 16px 36px -8px rgba(0, 0, 0, 0.22);
        position: relative;
        overflow: hidden;
    }
    .iinicia-hero-banner-student::after {
        content: '';
        position: absolute;
        top: -60px;
        right: -60px;
        width: 260px;
        height: 260px;
        background: radial-gradient(circle, rgba(16, 185, 129, 0.2) 0%, rgba(16, 185, 129, 0) 70%);
        pointer-events: none;
    }
    .iinicia-kpi-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
        gap: 1.25rem;
        margin-bottom: 2rem;
    }
    .iinicia-kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1rem;
        padding: 1.25rem 1.35rem;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.03);
        transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
        display: flex;
        align-items: center;
        gap: 1.15rem;
    }
    .iinicia-kpi-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 22px -4px rgba(0, 0, 0, 0.08);
        border-color: #cbd5e1;
    }
    .iinicia-kpi-icon {
        width: 52px;
        height: 52px;
        min-width: 52px;
        border-radius: 0.85rem;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.35rem;
    }
    .iinicia-kpi-num {
        font-size: 1.85rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.1;
        letter-spacing: -0.03em;
    }
    .iinicia-kpi-label {
        font-size: 0.825rem;
        font-weight: 700;
        color: #64748b;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        margin-top: 0.15rem;
    }
    .iinicia-kpi-desc {
        font-size: 0.75rem;
        color: #94a3b8;
        margin-top: 0.1rem;
    }
    .iinicia-dashboard-body {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 350px;
        gap: 1.75rem;
    }
    @media (max-width: 1024px) {
        .iinicia-dashboard-body {
            grid-template-columns: 1fr;
        }
    }
    .iinicia-modern-course-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
        gap: 1.5rem;
    }
    .iinicia-modern-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1.15rem;
        overflow: hidden;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.04);
        transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.25s ease, border-color 0.25s ease;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .iinicia-modern-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 18px 34px -6px rgba(0, 0, 0, 0.1);
        border-color: #93c5fd;
    }
    .iinicia-card-cover {
        height: 140px;
        position: relative;
        overflow: hidden;
        background-color: #1e293b;
    }
    .iinicia-card-cover-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.35s ease;
    }
    .iinicia-modern-card:hover .iinicia-card-cover-img {
        transform: scale(1.06);
    }
    .iinicia-card-cover-overlay {
        position: absolute;
        inset: 0;
        background: linear-gradient(to top, rgba(15, 23, 42, 0.8) 0%, rgba(15, 23, 42, 0.15) 60%, rgba(15, 23, 42, 0) 100%);
    }
    .iinicia-card-code-badge {
        position: absolute;
        top: 12px;
        left: 12px;
        background: rgba(15, 23, 42, 0.75);
        backdrop-filter: blur(6px);
        color: #ffffff;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        padding: 0.3rem 0.65rem;
        border-radius: 0.5rem;
        border: 1px solid rgba(255, 255, 255, 0.15);
    }
    .iinicia-card-status-pill {
        position: absolute;
        bottom: 12px;
        left: 12px;
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        background: rgba(16, 185, 129, 0.2);
        backdrop-filter: blur(6px);
        color: #6ee7b7;
        border: 1px solid rgba(16, 185, 129, 0.35);
        font-size: 0.7rem;
        font-weight: 700;
        padding: 0.2rem 0.55rem;
        border-radius: 9999px;
    }
    .iinicia-card-body {
        padding: 1.35rem;
        flex-grow: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .iinicia-card-title {
        font-size: 1.12rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.35;
        margin-bottom: 0.75rem;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        min-height: 2.7rem;
    }
    .iinicia-card-meta-row {
        display: flex;
        align-items: center;
        gap: 0.85rem;
        padding: 0.75rem 0;
        margin-bottom: 1rem;
        border-top: 1px solid #f1f5f9;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.8rem;
        color: #64748b;
    }
    .iinicia-card-meta-item {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-weight: 600;
    }
    .iinicia-sidebar-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 1.15rem;
        padding: 1.35rem;
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.03);
        margin-bottom: 1.5rem;
    }
    .iinicia-sidebar-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 1rem;
        padding-bottom: 0.65rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .iinicia-sidebar-title {
        font-size: 0.95rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .iinicia-agenda-item {
        display: flex;
        align-items: flex-start;
        gap: 0.85rem;
        padding: 0.65rem 0;
        border-bottom: 1px solid #f8fafc;
        text-decoration: none !important;
        color: inherit;
        transition: background 0.15s ease;
    }
    .iinicia-agenda-item:last-child {
        border-bottom: none;
    }
    .iinicia-agenda-date {
        background: #f1f5f9;
        color: #334155;
        border-radius: 0.5rem;
        padding: 0.35rem 0.55rem;
        text-align: center;
        min-width: 48px;
        line-height: 1.1;
    }
    .iinicia-agenda-day {
        font-size: 1.05rem;
        font-weight: 800;
    }
    .iinicia-agenda-month {
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
    }
    .iinicia-quick-btn {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.75rem 1rem;
        border-radius: 0.75rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        color: #334155;
        text-decoration: none !important;
        font-size: 0.85rem;
        font-weight: 600;
        transition: all 0.2s ease;
        margin-bottom: 0.5rem;
    }
    .iinicia-quick-btn:hover {
        background: #eff6ff;
        border-color: #bfdbfe;
        color: #1d4ed8;
        transform: translateX(3px);
    }
    </style>

    <div class="iinicia-student-dashboard">
        <!-- =========================================================
             BANNER HERO ESTUDIANTE
             ========================================================= -->
        <div class="iinicia-hero-banner-student p-4 p-md-4.5 mb-4">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                <div class="d-flex align-items-center gap-3.5">
                    <div class="position-relative">
                        <div class="d-flex align-items-center justify-content-center rounded-4 shadow-sm" style="width: 64px; height: 64px; background: linear-gradient(135deg, #059669 0%, #10b981 100%); color: #ffffff; font-weight: 800; font-size: 1.35rem; border: 2px solid rgba(255, 255, 255, 0.2);">
                            <?php echo $user_initials; ?>
                        </div>
                        <span class="position-absolute bottom-0 end-0 translate-middle p-1.5 bg-success border border-white rounded-circle" title="En línea">
                            <span class="visually-hidden">En línea</span>
                        </span>
                    </div>
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
                            <span class="badge px-2.5 py-1 rounded-pill fw-bold" style="background-color: rgba(16, 185, 129, 0.2); color: #6ee7b7; border: 1px solid rgba(16, 185, 129, 0.35); font-size: 0.72rem; letter-spacing: 0.06em;">
                                ESTUDIANTE / ALUMNO
                            </span>
                            <span class="text-white-50 small d-none d-sm-inline">•</span>
                            <span class="text-white-50 small fw-semibold d-none d-sm-inline">
                                Período 2026-1
                            </span>
                        </div>
                        <h2 class="fw-bold mb-0 text-white" style="letter-spacing: -0.02em; font-size: 1.65rem;">
                            ¡Hola de nuevo, <?php echo s(fullname($USER)); ?>! 🚀
                        </h2>
                        <div class="text-white-50 small mt-1">
                            Portal Académico del Alumno • Plataforma Educativa IINICIA
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <div class="px-3.5 py-2 rounded-3 text-white d-inline-flex align-items-center gap-2 shadow-xs" style="background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.12); font-size: 0.85rem; font-weight: 600;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-info"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                        <span><?php echo $current_date_str; ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- =========================================================
             MÉTRICAS CLAVE / KPI ROW ESTUDIANTE
             ========================================================= -->
        <div class="iinicia-kpi-grid">
            <!-- KPI 1: Materias Inscritas -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #eff6ff; color: #2563eb;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo count($student_courses); ?></div>
                    <div class="iinicia-kpi-label">Materias Inscritas</div>
                    <div class="iinicia-kpi-desc">Ciclo escolar en curso</div>
                </div>
            </div>

            <!-- KPI 2: Exámenes Disponibles -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #f5f3ff; color: #7c3aed;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo $total_exams; ?></div>
                    <div class="iinicia-kpi-label">Exámenes Activos</div>
                    <div class="iinicia-kpi-desc">Evaluaciones en tus clases</div>
                </div>
            </div>

            <!-- KPI 3: Tareas Asignadas -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #fffbeb; color: #d97706;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo $total_tasks; ?></div>
                    <div class="iinicia-kpi-label">Tareas Publicadas</div>
                    <div class="iinicia-kpi-desc">Actividades de clase</div>
                </div>
            </div>

            <!-- KPI 4: Evaluaciones Calificadas -->
            <div class="iinicia-kpi-card">
                <div class="iinicia-kpi-icon" style="background-color: #ecfdf5; color: #059669;">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                </div>
                <div>
                    <div class="iinicia-kpi-num"><?php echo $total_graded; ?></div>
                    <div class="iinicia-kpi-label">Evaluaciones Calificadas</div>
                    <div class="iinicia-kpi-desc">Resultados disponibles</div>
                </div>
            </div>
        </div>

        <!-- =========================================================
             CUERPO PRINCIPAL ESTUDIANTE: CLASES + AGENDA & CALIFICACIONES
             ========================================================= -->
        <div class="iinicia-dashboard-body">
            <!-- COLUMNA PRINCIPAL (CLASES Y AULAS VIRTUALES) -->
            <div>
                <div class="d-flex align-items-center justify-content-between mb-3.5 flex-wrap gap-2">
                    <div>
                        <div class="d-flex align-items-center gap-2">
                            <h4 class="fw-bold mb-0 text-dark" style="letter-spacing: -0.02em;">Mis Clases y Aulas Virtuales</h4>
                            <span class="badge bg-primary bg-opacity-10 text-primary rounded-pill fw-bold px-2.5 py-1" style="font-size: 0.78rem;">
                                <?php echo count($student_courses); ?> clases
                            </span>
                        </div>
                        <p class="text-muted small mb-0 mt-0.5">Accede a tus aulas para consultar materiales, entregar tareas y responder exámenes.</p>
                    </div>
                </div>

                <?php if (!empty($student_courses)): ?>
                    <div class="iinicia-modern-course-grid">
                        <?php 
                        $card_idx = 0;
                        foreach ($student_courses as $c): 
                            $courseobj = new core_course_list_element($c);
                            $img_url = '';
                            foreach ($courseobj->get_course_overviewfiles() as $file) {
                                if ($file->is_valid_image()) {
                                    $img_url = moodle_url::make_file_url(
                                        '/pluginfile.php',
                                        '/' . $file->get_contextid() . '/' . $file->get_component() . '/' .
                                        $file->get_filearea() . $file->get_filepath() . $file->get_filename(),
                                        false
                                    )->out();
                                    break;
                                }
                            }
                            $view_url = new moodle_url('/course/view.php', ['id' => $c->id]);
                            $exams_url = new moodle_url('/course/view.php', ['id' => $c->id, 'tab' => 'examenes']);
                            $tasks_url = new moodle_url('/course/view.php', ['id' => $c->id, 'tab' => 'tareas']);
                            $grades_url = new moodle_url('/grade/report/user/index.php', ['id' => $c->id]);
                            $c_stats = $student_stats[$c->id] ?? ['exams' => 0, 'tasks' => 0];
                            $grad_bg = $cover_gradients[$card_idx % count($cover_gradients)];
                            $card_idx++;
                        ?>
                            <div class="iinicia-modern-card" onclick="window.location.href='<?php echo $view_url->out(); ?>'" style="cursor: pointer;">
                                <!-- Portada Visual Grande -->
                                <div class="iinicia-card-cover" style="background: <?php echo $grad_bg; ?>;">
                                    <?php if (!empty($img_url)): ?>
                                        <img src="<?php echo $img_url; ?>" alt="<?php echo s($c->fullname); ?>" class="iinicia-card-cover-img">
                                    <?php endif; ?>
                                    <div class="iinicia-card-cover-overlay"></div>
                                    
                                    <span class="iinicia-card-code-badge">
                                        <?php echo s($c->shortname); ?>
                                    </span>

                                    <div class="iinicia-card-status-pill">
                                        <span class="rounded-circle bg-success d-inline-block" style="width: 6px; height: 6px;"></span>
                                        <span>Inscrito</span>
                                    </div>

                                    <!-- Menú de opciones rápido -->
                                    <div class="dropdown position-absolute" style="top: 10px; right: 10px;" onclick="event.stopPropagation();">
                                        <button class="btn btn-sm btn-icon rounded-circle d-flex align-items-center justify-content-center p-1.5" type="button" data-bs-toggle="dropdown" aria-expanded="false" style="background: rgba(15, 23, 42, 0.75); backdrop-filter: blur(6px); border: 1px solid rgba(255, 255, 255, 0.2); color: #ffffff; width: 30px; height: 30px;">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="1"></circle><circle cx="19" cy="12" r="1"></circle><circle cx="5" cy="12" r="1"></circle></svg>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-lg rounded-3 py-1.5" style="background-color: #ffffff; border: 1px solid #e2e8f0; font-size: 0.85rem;">
                                            <li><a class="dropdown-item py-2 px-3 fw-semibold text-dark" href="<?php echo $view_url->out(); ?>">🚀 Entrar al Aula</a></li>
                                            <li><a class="dropdown-item py-2 px-3 text-secondary" href="<?php echo $exams_url->out(); ?>">📝 Exámenes de la clase</a></li>
                                            <li><a class="dropdown-item py-2 px-3 text-secondary" href="<?php echo $tasks_url->out(); ?>">📋 Tareas y Entregas</a></li>
                                            <li><hr class="dropdown-divider my-1"></li>
                                            <li><a class="dropdown-item py-2 px-3 text-secondary" href="<?php echo $grades_url->out(); ?>">📊 Mis Calificaciones</a></li>
                                        </ul>
                                    </div>
                                </div>

                                <!-- Contenido de la Tarjeta -->
                                <div class="iinicia-card-body">
                                    <div>
                                        <h5 class="iinicia-card-title" title="<?php echo s($c->fullname); ?>">
                                            <?php echo s($c->fullname); ?>
                                        </h5>

                                        <div class="iinicia-card-meta-row">
                                            <div class="iinicia-card-meta-item" title="Exámenes disponibles">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-purple" style="color: #8b5cf6;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                                                <span><?php echo $c_stats['exams']; ?> <?php echo $c_stats['exams'] === 1 ? 'Examen' : 'Exámenes'; ?></span>
                                            </div>
                                            <span class="text-muted">•</span>
                                            <div class="iinicia-card-meta-item" title="Tareas asignadas">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-warning"><polyline points="9 11 12 14 22 4"></polyline><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                                                <span><?php echo $c_stats['tasks']; ?> Tareas</span>
                                            </div>
                                            <span class="text-muted">•</span>
                                            <div class="iinicia-card-meta-item text-success" title="Aula Activa">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                                                <span>Al día</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Acciones Principales -->
                                    <div class="d-flex align-items-center gap-2 pt-1" onclick="event.stopPropagation();">
                                        <a href="<?php echo $view_url->out(); ?>" class="btn btn-primary fw-bold flex-grow-1 py-2 rounded-3 d-inline-flex align-items-center justify-content-center gap-1.5 shadow-sm" style="background-color: #2563eb; border: none; font-size: 0.88rem;">
                                            <span>Entrar al Aula</span>
                                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                                        </a>
                                        <a href="<?php echo $grades_url->out(); ?>" class="btn btn-light border py-2 px-2.5 rounded-3 text-secondary" title="Ver mis calificaciones">
                                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="card border-0 rounded-4 p-5 text-center shadow-sm" style="background-color: #ffffff; border: 1px dashed #cbd5e1 !important;">
                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 60px; height: 60px; background-color: #eff6ff; color: #2563eb;">
                            <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                        </div>
                        <h5 class="fw-bold mb-1" style="color: #0f172a;">Aún no estás inscrito en ninguna materia</h5>
                        <p class="text-muted small mb-0">El área de coordinación académica te asignará tus materias para este período escolar.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- COLUMNA LATERAL (AGENDA DEL ESTUDIANTE & CALIFICACIONES RECIENTES) -->
            <div>
                <!-- Widget 1: Agenda de Evaluaciones y Entregas Pendientes (Solo Vigentes en el cuadrado pequeño) -->
                <div class="iinicia-sidebar-card" id="cardAgendaEstudiante">
                    <div class="iinicia-sidebar-header">
                        <h6 class="iinicia-sidebar-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-primary"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                            <span>Agenda y Pendientes</span>
                        </h6>
                        <span class="badge rounded-pill fw-bold" style="background-color: <?php echo count($active_upcoming_items) > 0 ? '#eff6ff' : '#ecfdf5'; ?>; color: <?php echo count($active_upcoming_items) > 0 ? '#1d4ed8' : '#059669'; ?>; border: 1px solid <?php echo count($active_upcoming_items) > 0 ? '#bfdbfe' : '#a7f3d0'; ?>; font-size: 0.72rem;">
                            <?php echo count($active_upcoming_items) > 0 ? count($active_upcoming_items) . ' por vencer' : 'Al corriente'; ?>
                        </span>
                    </div>

                    <?php if (!empty($active_upcoming_items)): 
                        $initial_items = array_slice($active_upcoming_items, 0, 3);
                        $extra_items = array_slice($active_upcoming_items, 3);
                    ?>
                        <!-- Lista de las 3 actividades vigentes más próximas -->
                        <div class="d-flex flex-column gap-2" id="iiniciaAgendaInitial">
                            <?php foreach ($initial_items as $item): 
                                $target_url = new moodle_url('/course/view.php', ['id' => $item['courseid'], 'tab' => ($item['type'] === 'examen' ? 'examenes' : 'tareas')]);
                                $is_exam = ($item['type'] === 'examen');
                                $item_badge_bg = $is_exam ? 'background-color: #f5f3ff; color: #7c3aed; border: 1px solid #ddd6fe;' : 'background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;';
                            ?>
                                <a href="<?php echo $target_url->out(); ?>" class="iinicia-agenda-item p-2 rounded-3">
                                    <div class="iinicia-agenda-date">
                                        <div class="iinicia-agenda-day"><?php echo date('j', $item['duedate']); ?></div>
                                        <div class="iinicia-agenda-month"><?php echo $meses[(int)date('n', $item['duedate'])]; ?></div>
                                    </div>
                                    <div style="flex-grow: 1; min-width: 0;">
                                        <div class="d-flex align-items-center gap-1.5 mb-0.5 flex-wrap">
                                            <span class="badge rounded-pill fw-bold" style="<?php echo $item_badge_bg; ?> font-size: 0.68rem; padding: 0.15rem 0.5rem;">
                                                <?php echo $is_exam ? 'Examen' : 'Tarea'; ?>
                                            </span>
                                            <span class="badge rounded-pill fw-bold" style="<?php echo $item['urgency_badge']; ?> font-size: 0.68rem; padding: 0.15rem 0.5rem;">
                                                <?php echo $item['urgency_label']; ?>
                                            </span>
                                        </div>
                                        <div class="fw-bold text-dark text-truncate" style="font-size: 0.85rem;" title="<?php echo s($item['title']); ?>">
                                            <?php echo s($item['title']); ?>
                                        </div>
                                        <div class="text-muted small mt-0.5" style="font-size: 0.72rem;">
                                            <span class="fw-semibold text-secondary"><?php echo s($item['course']); ?></span> • Vence: <strong><?php echo date('H:i', $item['duedate']); ?> hrs</strong>
                                        </div>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <!-- Lista expandible para actividades vigentes adicionales (si hay más de 3) -->
                        <?php if (!empty($extra_items)): ?>
                            <div class="d-flex flex-column gap-2 mt-2 pt-2 border-top" id="iiniciaAgendaExtra" style="display: none !important;" data-total="<?php echo count($active_upcoming_items); ?>">
                                <?php foreach ($extra_items as $item): 
                                    $target_url = new moodle_url('/course/view.php', ['id' => $item['courseid'], 'tab' => ($item['type'] === 'examen' ? 'examenes' : 'tareas')]);
                                    $is_exam = ($item['type'] === 'examen');
                                    $item_badge_bg = $is_exam ? 'background-color: #f5f3ff; color: #7c3aed; border: 1px solid #ddd6fe;' : 'background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;';
                                ?>
                                    <a href="<?php echo $target_url->out(); ?>" class="iinicia-agenda-item p-2 rounded-3">
                                        <div class="iinicia-agenda-date">
                                            <div class="iinicia-agenda-day"><?php echo date('j', $item['duedate']); ?></div>
                                            <div class="iinicia-agenda-month"><?php echo $meses[(int)date('n', $item['duedate'])]; ?></div>
                                        </div>
                                        <div style="flex-grow: 1; min-width: 0;">
                                            <div class="d-flex align-items-center gap-1.5 mb-0.5 flex-wrap">
                                                <span class="badge rounded-pill fw-bold" style="<?php echo $item_badge_bg; ?> font-size: 0.68rem; padding: 0.15rem 0.5rem;">
                                                    <?php echo $is_exam ? 'Examen' : 'Tarea'; ?>
                                                </span>
                                                <span class="badge rounded-pill fw-bold" style="<?php echo $item['urgency_badge']; ?> font-size: 0.68rem; padding: 0.15rem 0.5rem;">
                                                    <?php echo $item['urgency_label']; ?>
                                                </span>
                                            </div>
                                            <div class="fw-bold text-dark text-truncate" style="font-size: 0.85rem;" title="<?php echo s($item['title']); ?>">
                                                <?php echo s($item['title']); ?>
                                            </div>
                                            <div class="text-muted small mt-0.5" style="font-size: 0.72rem;">
                                                <span class="fw-semibold text-secondary"><?php echo s($item['course']); ?></span> • Vence: <strong><?php echo date('H:i', $item['duedate']); ?> hrs</strong>
                                            </div>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Aviso si hay tareas que ya vencieron -->
                        <?php if (!empty($overdue_items)): ?>
                            <div class="mt-2.5 pt-2 border-top d-flex align-items-center justify-content-between px-1">
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill fw-semibold" style="font-size: 0.7rem;">
                                    ⚠️ <?php echo count($overdue_items); ?> <?php echo count($overdue_items) === 1 ? 'tarea ya venció' : 'tareas ya vencieron'; ?>
                                </span>
                                <a href="javascript:void(0);" class="small text-danger fw-bold text-decoration-none" style="font-size: 0.72rem;" data-bs-toggle="modal" data-bs-target="#modalGlobalPendientes">Ver en resumen →</a>
                            </div>
                        <?php endif; ?>

                        <!-- Botones de Acción: Expandir/Reducir y Resumen Global -->
                        <div class="d-flex flex-column gap-1.5 mt-2 pt-2 border-top">
                            <?php if (count($active_upcoming_items) > 3): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary w-100 fw-bold rounded-3 py-1.5 d-flex align-items-center justify-content-center gap-1.5 shadow-2xs" id="btnToggleAgenda" onclick="toggleAgendaList()">
                                    <span id="btnToggleAgendaText">Ver todas las vigentes (<?php echo count($active_upcoming_items); ?>)</span>
                                    <svg id="btnToggleAgendaIcon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                </button>
                            <?php endif; ?>
                            <button type="button" class="btn btn-sm btn-light border w-100 fw-semibold text-secondary rounded-3 py-1.5 d-flex align-items-center justify-content-center gap-1.5" data-bs-toggle="modal" data-bs-target="#modalGlobalPendientes">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="9" y1="3" x2="9" y2="21"></line></svg>
                                <span>Ver Resumen Global Completo (<?php echo count($all_activities_global); ?>) ⤢</span>
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4 text-muted">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light text-success mb-2" style="width: 44px; height: 44px;">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            </div>
                            <?php if (empty($upcoming_items)): ?>
                                <div class="fw-bold text-dark small">¡Estás completamente al día!</div>
                                <div class="small text-muted" style="font-size: 0.75rem;">Todas tus tareas y evaluaciones han sido entregadas.</div>
                                <button type="button" class="btn btn-sm btn-light border w-100 fw-semibold text-secondary rounded-3 py-1.5 mt-3 d-flex align-items-center justify-content-center gap-1.5" data-bs-toggle="modal" data-bs-target="#modalGlobalPendientes">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="9" y1="3" x2="9" y2="21"></line></svg>
                                    <span>Ver Resumen Global (<?php echo count($all_activities_global); ?> actividades) ⤢</span>
                                </button>
                            <?php else: ?>
                                <div class="fw-bold text-dark small">¡Sin entregas próximas!</div>
                                <div class="small text-muted" style="font-size: 0.75rem;">No tienes tareas vigentes por vencer.</div>
                                <?php if (!empty($overdue_items)): ?>
                                    <div class="mt-2.5">
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill fw-semibold" style="font-size: 0.72rem;">
                                            ⚠️ <?php echo count($overdue_items); ?> <?php echo count($overdue_items) === 1 ? 'tarea vencida' : 'tareas vencidas'; ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary w-100 fw-semibold rounded-3 py-1.5 mt-2.5 d-flex align-items-center justify-content-center gap-1.5" data-bs-toggle="modal" data-bs-target="#modalGlobalPendientes">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="9" y1="3" x2="9" y2="21"></line></svg>
                                    <span>Abrir Resumen Global (<?php echo count($all_activities_global); ?>) ⤢</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Widget 2: Avance Académico Global (Gráfica Circular SVG) -->
                <div class="iinicia-sidebar-card">
                    <div class="iinicia-sidebar-header">
                        <h6 class="iinicia-sidebar-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-primary"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                            <span>Avance Global</span>
                        </h6>
                        <span class="badge rounded-pill fw-bold" style="background-color: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; font-size: 0.72rem;">
                            <?php echo $global_progress_pct; ?>% Completado
                        </span>
                    </div>

                    <!-- Gráfica Circular / Donut SVG -->
                    <div class="d-flex align-items-center justify-content-center py-2 position-relative">
                        <div style="width: 140px; height: 140px; position: relative;">
                            <svg viewBox="0 0 120 120" width="140" height="140" style="transform: rotate(-90deg);">
                                <circle cx="60" cy="60" r="50" fill="none" stroke="#f1f5f9" stroke-width="10" />
                                <?php 
                                $circ = 2 * M_PI * 50; // ~314.16
                                $offset = $circ * (1 - ($global_progress_pct / 100));
                                ?>
                                <circle cx="60" cy="60" r="50" fill="none" stroke="url(#progressGrad)" stroke-width="10" 
                                        stroke-dasharray="<?php echo $circ; ?>" 
                                        stroke-dashoffset="<?php echo $offset; ?>" 
                                        stroke-linecap="round" style="transition: stroke-dashoffset 0.8s ease;" />
                                <defs>
                                    <linearGradient id="progressGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" stop-color="#2563eb" />
                                        <stop offset="100%" stop-color="#10b981" />
                                    </linearGradient>
                                </defs>
                            </svg>
                            <div class="position-absolute top-50 start-50 translate-middle text-center" style="pointer-events: none;">
                                <div class="fw-bold text-dark" style="font-size: 1.65rem; line-height: 1; letter-spacing: -0.02em;">
                                    <?php echo $global_progress_pct; ?>%
                                </div>
                                <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.65rem; letter-spacing: 0.05em; margin-top: 3px;">
                                    Progreso
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Métricas globales en grid -->
                    <div class="row g-2 mt-2 pt-2 border-top">
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light text-center border">
                                <div class="text-muted" style="font-size: 0.68rem; font-weight: 600; text-transform: uppercase;">Actividades</div>
                                <div class="fw-bold text-dark" style="font-size: 0.95rem;">
                                    <?php echo $global_completed_items; ?> / <?php echo $global_total_items; ?>
                                </div>
                                <div class="text-muted" style="font-size: 0.68rem;">Completadas</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-2 rounded-3 bg-light text-center border">
                                <div class="text-muted" style="font-size: 0.68rem; font-weight: 600; text-transform: uppercase;">Promedio</div>
                                <div class="fw-bold text-success" style="font-size: 0.95rem;">
                                    <?php echo $global_avg_grade !== null ? $global_avg_grade . ' pts' : 'Al corriente'; ?>
                                </div>
                                <div class="text-muted" style="font-size: 0.68rem;">Calificación General</div>
                            </div>
                        </div>
                    </div>
                    <div class="pt-2 border-top mt-2">
                        <button type="button" class="btn btn-sm btn-light border w-100 fw-semibold text-secondary rounded-3 py-1.5 d-flex align-items-center justify-content-center gap-1.5 shadow-2xs" data-bs-toggle="modal" data-bs-target="#modalGlobalGraficas">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                            <span>Ver Análisis y Gráficas Detalladas ⤢</span>
                        </button>
                    </div>
                </div>

                <!-- Widget 3: Avance por Materia (Barras de Rendimiento Académico) -->
                <div class="iinicia-sidebar-card">
                    <div class="iinicia-sidebar-header">
                        <h6 class="iinicia-sidebar-title">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-success"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                            <span>Avance por Materia</span>
                        </h6>
                        <span class="badge bg-light text-muted fw-semibold rounded-pill" style="font-size: 0.72rem;">
                            <?php echo count($course_progress_data); ?> materias
                        </span>
                    </div>

                    <?php if (!empty($course_progress_data)): ?>
                        <!-- Mini Comparativa Gráfica de Barras Verticales -->
                        <div class="p-2.5 rounded-3 bg-light border mb-3">
                            <div class="d-flex align-items-end justify-content-around" style="height: 70px; gap: 8px;">
                                <?php 
                                $palette = ['#2563eb', '#10b981', '#7c3aed', '#ea580c', '#0891b2', '#db2777'];
                                $c_idx = 0;
                                foreach ($course_progress_data as $cid => $cp): 
                                    $col = $palette[$c_idx % count($palette)];
                                    $has_items = ($cp['total'] > 0);
                                    $h_pct = $has_items ? max(12, (int)$cp['pct']) : 40;
                                    $top_label = $has_items ? ($cp['pct'] . '%') : 'Al día';
                                    $c_idx++;
                                ?>
                                    <div class="d-flex flex-column align-items-center" style="flex: 1; height: 100%; justify-content: flex-end;" title="<?php echo s($cp['course']->fullname); ?>: <?php echo $has_items ? $cp['pct'] . '%' : 'Al corriente (0 actividades)'; ?>">
                                        <span class="small fw-bold mb-1" style="font-size: 0.65rem; color: <?php echo $col; ?>;"><?php echo $top_label; ?></span>
                                        <div style="width: 100%; max-width: 28px; height: <?php echo $h_pct; ?>%; background: <?php echo $col; ?><?php echo $has_items ? '' : '60'; ?>; border-radius: 4px 4px 0 0; transition: height 0.5s ease;"></div>
                                        <span class="text-muted text-truncate mt-1 text-center" style="font-size: 0.65rem; max-width: 45px;"><?php echo s($cp['course']->shortname); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Lista Detallada de Materias con Barras de Progreso -->
                        <div class="d-flex flex-column gap-3">
                            <?php 
                            $c_idx = 0;
                            foreach ($course_progress_data as $cid => $cp): 
                                $bar_color = $palette[$c_idx % count($palette)];
                                $has_items = ($cp['total'] > 0);
                                $c_idx++;
                            ?>
                                <div>
                                    <div class="d-flex align-items-center justify-content-between mb-1">
                                        <div class="d-flex align-items-center gap-1.5" style="min-width: 0; flex: 1;">
                                            <span class="badge rounded-pill fw-bold" style="background-color: <?php echo $bar_color; ?>15; color: <?php echo $bar_color; ?>; border: 1px solid <?php echo $bar_color; ?>30; font-size: 0.68rem;">
                                                <?php echo s($cp['course']->shortname); ?>
                                            </span>
                                            <span class="fw-semibold text-dark text-truncate small" title="<?php echo s($cp['course']->fullname); ?>">
                                                <?php echo s($cp['course']->fullname); ?>
                                            </span>
                                        </div>
                                        <span class="fw-bold ms-2" style="font-size: 0.8rem; color: <?php echo $bar_color; ?>;">
                                            <?php echo $has_items ? ($cp['pct'] . '%') : 'Al día'; ?>
                                        </span>
                                    </div>
                                    <div class="progress" style="height: 7px; border-radius: 999px; background-color: #f1f5f9;">
                                        <div class="progress-bar" role="progressbar" 
                                             style="width: <?php echo $has_items ? $cp['pct'] : 100; ?>%; background-color: <?php echo $bar_color; ?><?php echo $has_items ? '' : '60'; ?>; border-radius: 999px; transition: width 0.6s ease;" 
                                             aria-valuenow="<?php echo $has_items ? $cp['pct'] : 100; ?>" aria-valuemin="0" aria-valuemax="100">
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center justify-content-between mt-1 text-muted" style="font-size: 0.7rem;">
                                        <span>
                                            <?php if ($has_items): ?>
                                                <?php echo $cp['completed']; ?> / <?php echo $cp['total']; ?> entregadas
                                            <?php else: ?>
                                                0 tareas asignadas
                                            <?php endif; ?>
                                        </span>
                                        <span>
                                            <?php if ($cp['avg_grade'] !== null): ?>
                                                Promedio: <strong class="text-dark"><?php echo $cp['avg_grade']; ?> pts</strong>
                                            <?php else: ?>
                                                <span class="text-success fw-semibold">Al corriente</span>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="pt-2 border-top mt-3">
                            <button type="button" class="btn btn-sm btn-light border w-100 fw-semibold text-secondary rounded-3 py-1.5 d-flex align-items-center justify-content-center gap-1.5 shadow-2xs" data-bs-toggle="modal" data-bs-target="#modalGlobalGraficas">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                                <span>Ver Comparativa y Métricas Completas ⤢</span>
                            </button>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-3 text-muted">
                            <span class="small">No tienes materias registradas para graficar.</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- =========================================================
         MODAL: RESUMEN GLOBAL DE TODAS LAS ACTIVIDADES
         (Incluye tanto las completadas como las pendientes)
         ========================================================= -->
    <?php
    $total_all_count = count($all_activities_global);
    $total_completed_count = count(array_filter($all_activities_global, function($x) { return !empty($x['is_completed']); }));
    $total_pending_count = $total_all_count - $total_completed_count;
    ?>
    <div class="modal fade" id="modalGlobalPendientes" tabindex="-1" aria-labelledby="modalGlobalPendientesLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
                <div class="modal-header border-bottom py-3 px-4" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #ffffff;">
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-3 p-2 d-flex align-items-center justify-content-center" style="background: rgba(37, 99, 235, 0.2); border: 1px solid rgba(37, 99, 235, 0.4); color: #60a5fa;">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold text-white mb-0" id="modalGlobalPendientesLabel">Resumen Global de Actividades</h5>
                            <div class="text-white-50 small mt-0.5">
                                <?php echo $total_all_count; ?> actividades en tus materias (<?php echo $total_completed_count; ?> completadas • <?php echo $total_pending_count; ?> pendientes)
                            </div>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4 bg-light">
                    <?php if (!empty($all_activities_global)): ?>
                        <!-- Métricas superiores en modal -->
                        <div class="row g-2 mb-3">
                            <div class="col-4">
                                <div class="p-2.5 rounded-3 bg-white border text-center shadow-xs">
                                    <div class="text-muted small fw-semibold">Total Actividades</div>
                                    <div class="fw-bold text-dark fs-5"><?php echo $total_all_count; ?></div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-2.5 rounded-3 bg-white border text-center shadow-xs">
                                    <div class="text-muted small fw-semibold">Completadas / Calificadas</div>
                                    <div class="fw-bold text-success fs-5"><?php echo $total_completed_count; ?></div>
                                </div>
                            </div>
                            <div class="col-4">
                                <div class="p-2.5 rounded-3 bg-white border text-center shadow-xs">
                                    <div class="text-muted small fw-semibold">Pendientes</div>
                                    <div class="fw-bold text-primary fs-5"><?php echo $total_pending_count; ?></div>
                                </div>
                            </div>
                        </div>

                        <!-- Filtros interactivos de visualización -->
                        <div class="d-flex align-items-center gap-1.5 mb-3 flex-wrap">
                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3 py-1 fw-bold iinicia-modal-filter-btn" onclick="filterModalAgenda('all', this)">
                                Todas (<?php echo $total_all_count; ?>)
                            </button>
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-bold text-success iinicia-modal-filter-btn" onclick="filterModalAgenda('completed', this)">
                                ✅ Completadas / Calificadas (<?php echo $total_completed_count; ?>)
                            </button>
                            <button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-bold text-primary iinicia-modal-filter-btn" onclick="filterModalAgenda('pending', this)">
                                ⏳ Pendientes (<?php echo $total_pending_count; ?>)
                            </button>
                        </div>

                        <div class="d-flex flex-column gap-2.5" id="modalAgendaItemsList">
                            <?php foreach ($all_activities_global as $item): 
                                $target_url = new moodle_url('/course/view.php', ['id' => $item['courseid'], 'tab' => ($item['type'] === 'examen' ? 'examenes' : 'tareas')]);
                                $is_exam = ($item['type'] === 'examen');
                                $is_done = !empty($item['is_completed']);
                                $item_badge_bg = $is_exam ? 'background-color: #f5f3ff; color: #7c3aed; border: 1px solid #ddd6fe;' : 'background-color: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe;';
                            ?>
                                <div class="card border rounded-3 p-3 bg-white shadow-xs iinicia-modal-agenda-item" data-completed="<?php echo $is_done ? '1' : '0'; ?>">
                                    <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap">
                                        <div style="flex: 1; min-width: 240px;">
                                            <div class="d-flex align-items-center gap-1.5 mb-1.5 flex-wrap">
                                                <span class="badge rounded-pill fw-bold" style="<?php echo $item_badge_bg; ?> font-size: 0.72rem; padding: 0.2rem 0.6rem;">
                                                    <?php echo $is_exam ? '📝 Examen' : '📋 Tarea'; ?>
                                                </span>
                                                <span class="badge rounded-pill fw-bold" style="<?php echo $item['urgency_badge']; ?> font-size: 0.72rem; padding: 0.2rem 0.6rem;">
                                                    <?php echo $item['status_label']; ?>
                                                </span>
                                                <span class="badge bg-light text-dark fw-bold border" style="font-size: 0.72rem;">
                                                    <?php echo s($item['course']); ?>
                                                </span>
                                                <?php if (!empty($item['points'])): ?>
                                                    <span class="text-muted small">• <?php echo $item['points']; ?> pts</span>
                                                <?php endif; ?>
                                            </div>
                                            <h6 class="fw-bold text-dark mb-1 <?php echo $is_done ? 'text-decoration-none' : ''; ?>">
                                                <?php echo s($item['title']); ?>
                                            </h6>
                                            <div class="text-muted small" style="font-size: 0.78rem;">
                                                Materia: <strong class="text-dark"><?php echo s($item['coursename'] ?: $item['course']); ?></strong>
                                            </div>
                                            <div class="text-muted small mt-1 d-flex align-items-center gap-1.5" style="font-size: 0.8rem;">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="<?php echo $is_done ? 'text-success' : ($item['status_type'] === 'overdue' ? 'text-danger' : 'text-primary'); ?>"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                                                <span>Fecha límite: <strong class="text-dark"><?php echo $dias[date('w', $item['duedate'])]; ?>, <?php echo date('j', $item['duedate']); ?> de <?php echo $meses[(int)date('n', $item['duedate'])]; ?> de <?php echo date('Y', $item['duedate']); ?> a las <?php echo date('H:i', $item['duedate']); ?> hrs</strong></span>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <?php if ($is_done): ?>
                                                <a href="<?php echo $target_url->out(); ?>" class="btn btn-sm btn-light border fw-bold px-3 py-2 rounded-3 shadow-2xs d-inline-flex align-items-center gap-1.5 text-success" style="font-size: 0.82rem;">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                    <span><?php echo $is_exam ? 'Ver Examen' : 'Ver Entrega'; ?></span>
                                                </a>
                                            <?php else: ?>
                                                <a href="<?php echo $target_url->out(); ?>" class="btn btn-sm <?php echo $item['status_type'] === 'overdue' ? 'btn-outline-danger' : 'btn-primary'; ?> fw-bold px-3 py-2 rounded-3 shadow-sm d-inline-flex align-items-center gap-1.5" style="font-size: 0.82rem;">
                                                    <span><?php echo $is_exam ? 'Resolver Examen' : ($item['status_type'] === 'overdue' ? 'Entregar Fuera de Tiempo' : 'Ir a Entregar'); ?></span>
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-light text-muted mb-3" style="width: 60px; height: 60px;">
                                <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                            </div>
                            <h5 class="fw-bold text-dark mb-1">Sin actividades registradas</h5>
                            <p class="text-muted small mb-0">Aún no hay tareas ni exámenes publicados en tus materias para este ciclo escolar.</p>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer bg-white border-top py-2.5 px-4 d-flex justify-content-between align-items-center">
                    <span class="text-muted small" style="font-size: 0.78rem;">Portal Estudiantil IINICIA • Período 2026-1</span>
                    <button type="button" class="btn btn-secondary btn-sm rounded-3 fw-semibold px-3 py-1.5" data-bs-dismiss="modal">
                        Cerrar Resumen
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- =========================================================
         MODAL: DETALLES Y MÉTRICAS ACADÉMICAS COMPLETAS
         (Gráficas ampliadas, comparativa y desglose por materia)
         ========================================================= -->
    <div class="modal fade" id="modalGlobalGraficas" tabindex="-1" aria-labelledby="modalGlobalGraficasLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 1rem; overflow: hidden;">
                <!-- Header -->
                <div class="modal-header border-bottom py-3 px-4" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #fff;">
                    <div class="d-flex align-items-center gap-3">
                        <div class="d-flex align-items-center justify-content-center rounded-3" style="width: 44px; height: 44px; background: rgba(59, 130, 246, 0.2); border: 1px solid rgba(59, 130, 246, 0.35);">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#60a5fa" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="20" x2="18" y2="10"></line>
                                <line x1="12" y1="20" x2="12" y2="4"></line>
                                <line x1="6" y1="20" x2="6" y2="14"></line>
                            </svg>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold text-white mb-0" id="modalGlobalGraficasLabel" style="font-size: 1.15rem;">
                                Panel de Rendimiento y Avance Académico
                            </h5>
                            <span class="text-white-50 small" style="font-size: 0.8rem;">
                                Análisis estadístico global y seguimiento detallado por materia
                            </span>
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <!-- Body -->
                <div class="modal-body p-4 bg-light">
                    <!-- Fila 1: 4 Tarjetas de Métricas Principales (KPIs) -->
                    <div class="row g-3 mb-4">
                        <div class="col-sm-6 col-md-3">
                            <div class="p-3 bg-white rounded-3 border shadow-2xs h-100">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="text-muted text-uppercase fw-bold" style="font-size: 0.68rem; letter-spacing: 0.5px;">Avance Total</span>
                                    <span class="badge bg-primary-subtle text-primary rounded-pill px-2 py-0.5" style="font-size: 0.65rem;">Global</span>
                                </div>
                                <div class="d-flex align-items-baseline gap-1">
                                    <span class="fw-bold text-dark fs-3"><?php echo $global_progress_pct; ?>%</span>
                                </div>
                                <div class="progress mt-2" style="height: 6px;">
                                    <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo $global_progress_pct; ?>%;"></div>
                                </div>
                                <div class="text-muted small mt-1.5" style="font-size: 0.72rem;">Del total del ciclo</div>
                            </div>
                        </div>

                        <div class="col-sm-6 col-md-3">
                            <div class="p-3 bg-white rounded-3 border shadow-2xs h-100">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="text-muted text-uppercase fw-bold" style="font-size: 0.68rem; letter-spacing: 0.5px;">Promedio General</span>
                                    <span class="badge bg-success-subtle text-success rounded-pill px-2 py-0.5" style="font-size: 0.65rem;">Evaluación</span>
                                </div>
                                <div class="d-flex align-items-baseline gap-1">
                                    <span class="fw-bold text-success fs-3">
                                        <?php echo $global_avg_grade !== null ? $global_avg_grade : '--'; ?>
                                    </span>
                                    <?php if ($global_avg_grade !== null): ?>
                                        <span class="text-muted small">/ 100</span>
                                    <?php endif; ?>
                                </div>
                                <div class="text-muted small mt-2" style="font-size: 0.72rem;">
                                    <?php 
                                    if ($global_avg_grade !== null) {
                                        if ($global_avg_grade >= 90) echo '⭐ Rendimiento Sobresaliente';
                                        else if ($global_avg_grade >= 70) echo '👍 Aprobatorio y Satisfactorio';
                                        else echo '⚠️ Requiere Atención / Refuerzo';
                                    } else {
                                        echo 'Sin calificaciones finales aún';
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>

                        <div class="col-sm-6 col-md-3">
                            <div class="p-3 bg-white rounded-3 border shadow-2xs h-100">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="text-muted text-uppercase fw-bold" style="font-size: 0.68rem; letter-spacing: 0.5px;">Actividades</span>
                                    <span class="badge bg-info-subtle text-info rounded-pill px-2 py-0.5" style="font-size: 0.65rem;">Entrega</span>
                                </div>
                                <div class="d-flex align-items-baseline gap-1">
                                    <span class="fw-bold text-dark fs-3"><?php echo $global_completed_items; ?></span>
                                    <span class="text-muted small">/ <?php echo $global_total_items; ?> entregadas</span>
                                </div>
                                <div class="text-muted small mt-2" style="font-size: 0.72rem;">
                                    <?php echo ($global_total_items - $global_completed_items); ?> actividades pendientes
                                </div>
                            </div>
                        </div>

                        <div class="col-sm-6 col-md-3">
                            <div class="p-3 bg-white rounded-3 border shadow-2xs h-100">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="text-muted text-uppercase fw-bold" style="font-size: 0.68rem; letter-spacing: 0.5px;">Asignaturas</span>
                                    <span class="badge bg-secondary-subtle text-secondary rounded-pill px-2 py-0.5" style="font-size: 0.65rem;">Plan</span>
                                </div>
                                <div class="d-flex align-items-baseline gap-1">
                                    <span class="fw-bold text-dark fs-3"><?php echo count($course_progress_data); ?></span>
                                    <span class="text-muted small">materias</span>
                                </div>
                                <div class="text-muted small mt-2" style="font-size: 0.72rem;">100% seguimiento activo</div>
                            </div>
                        </div>
                    </div>

                    <!-- Fila 2: Gráficas Visuales (Donut SVG Grande + Gráfico de Barras Comparativo) -->
                    <div class="row g-3 mb-4">
                        <!-- Gráfico Circular SVG de Avance Global -->
                        <div class="col-md-5">
                            <div class="p-3.5 bg-white rounded-3 border shadow-2xs h-100 d-flex flex-column">
                                <div class="fw-bold text-dark mb-1" style="font-size: 0.95rem;">Distribución de Avance</div>
                                <div class="text-muted small mb-3" style="font-size: 0.75rem;">Proporción de entregas realizadas vs pendientes</div>
                                
                                <div class="d-flex flex-column align-items-center justify-content-center flex-grow-1 py-2">
                                    <?php 
                                        $g_radius = 58;
                                        $g_circ = 2 * pi() * $g_radius; // ~364.42
                                        $g_offset = $g_circ * (1 - ($global_progress_pct / 100));
                                    ?>
                                    <div class="position-relative d-inline-flex align-items-center justify-content-center">
                                        <svg width="170" height="170" viewBox="0 0 140 140" style="transform: rotate(-90deg);">
                                            <!-- Fondo -->
                                            <circle cx="70" cy="70" r="<?php echo $g_radius; ?>" fill="none" stroke="#f1f5f9" stroke-width="14" />
                                            <!-- Barra de progreso -->
                                            <circle cx="70" cy="70" r="<?php echo $g_radius; ?>" fill="none" stroke="<?php echo $global_progress_pct >= 80 ? '#10b981' : ($global_progress_pct >= 50 ? '#2563eb' : '#f59e0b'); ?>" stroke-width="14"
                                                    stroke-dasharray="<?php echo $g_circ; ?>"
                                                    stroke-dashoffset="<?php echo $g_offset; ?>"
                                                    stroke-linecap="round"
                                                    style="transition: stroke-dashoffset 0.8s ease;" />
                                        </svg>
                                        <div class="position-absolute text-center">
                                            <div class="fw-bold text-dark" style="font-size: 1.85rem; line-height: 1.1;"><?php echo $global_progress_pct; ?>%</div>
                                            <div class="text-muted fw-semibold" style="font-size: 0.72rem; text-transform: uppercase;">Completado</div>
                                        </div>
                                    </div>

                                    <div class="d-flex align-items-center justify-content-center gap-4 mt-3 pt-2 border-top w-100">
                                        <div class="d-flex align-items-center gap-1.5">
                                            <span class="rounded-circle" style="width: 10px; height: 10px; background-color: <?php echo $global_progress_pct >= 80 ? '#10b981' : '#2563eb'; ?>;"></span>
                                            <span class="small text-muted" style="font-size: 0.78rem;">Entregadas: <strong><?php echo $global_completed_items; ?></strong></span>
                                        </div>
                                        <div class="d-flex align-items-center gap-1.5">
                                            <span class="rounded-circle" style="width: 10px; height: 10px; background-color: #e2e8f0;"></span>
                                            <span class="small text-muted" style="font-size: 0.78rem;">Pendientes: <strong><?php echo ($global_total_items - $global_completed_items); ?></strong></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Comparativa Gráfica de Barras por Materia -->
                        <div class="col-md-7">
                            <div class="p-3.5 bg-white rounded-3 border shadow-2xs h-100 d-flex flex-column">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <div class="fw-bold text-dark" style="font-size: 0.95rem;">Comparativa de Rendimiento por Asignatura</div>
                                    <span class="badge bg-light text-muted border" style="font-size: 0.7rem;">% de Cumplimiento</span>
                                </div>
                                <div class="text-muted small mb-3" style="font-size: 0.75rem;">Progreso relativo y avance en cada aula inscrita</div>

                                <div class="d-flex flex-column gap-3 flex-grow-1 justify-content-center">
                                    <?php if (!empty($course_progress_data)): ?>
                                        <?php foreach ($course_progress_data as $cp): 
                                            $has_items = $cp['total'] > 0;
                                            $bar_color = ($cp['pct'] >= 80) ? 'bg-success' : (($cp['pct'] >= 50) ? 'bg-primary' : 'bg-warning');
                                        ?>
                                            <div>
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="fw-semibold text-dark text-truncate" style="font-size: 0.82rem; max-width: 70%;" title="<?php echo s($cp['course']->fullname); ?>">
                                                        <?php echo s($cp['course']->fullname); ?>
                                                    </span>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <?php if ($cp['avg_grade'] !== null): ?>
                                                            <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.68rem;">
                                                                Nota: <?php echo $cp['avg_grade']; ?> pts
                                                            </span>
                                                        <?php endif; ?>
                                                        <span class="fw-bold text-dark" style="font-size: 0.82rem; min-width: 42px; text-align: right;">
                                                            <?php echo $has_items ? $cp['pct'] : 100; ?>%
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="progress rounded-pill" style="height: 10px; background-color: #f1f5f9;">
                                                    <div class="progress-bar <?php echo $bar_color; ?>" role="progressbar" 
                                                         style="width: <?php echo $has_items ? $cp['pct'] : 100; ?>%;" 
                                                         aria-valuenow="<?php echo $has_items ? $cp['pct'] : 100; ?>" aria-valuemin="0" aria-valuemax="100">
                                                    </div>
                                                </div>
                                                <div class="d-flex justify-content-between text-muted mt-0.5" style="font-size: 0.68rem;">
                                                    <span><?php echo $cp['completed']; ?> de <?php echo $cp['total']; ?> entregadas</span>
                                                    <span><?php echo $has_items ? ($cp['total'] - $cp['completed']) . ' pendientes' : 'Sin tareas asignadas'; ?></span>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="text-center py-4 text-muted small">No hay materias para mostrar.</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Fila 3: Tarjetas Detalladas por Asignatura con Acceso al Aula -->
                    <div class="bg-white rounded-3 border shadow-2xs p-3.5 mb-2">
                        <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                            <div>
                                <h6 class="fw-bold text-dark mb-0.5" style="font-size: 0.95rem;">Detalle Individual por Materia</h6>
                                <span class="text-muted small" style="font-size: 0.75rem;">Monitoreo directo y acceso al aula virtual</span>
                            </div>
                            <span class="badge bg-secondary-subtle text-secondary" style="font-size: 0.72rem;">
                                <?php echo count($course_progress_data); ?> Asignaturas activas
                            </span>
                        </div>

                        <div class="d-flex flex-column gap-2.5">
                            <?php foreach ($course_progress_data as $cp): 
                                $course_url = new moodle_url('/course/view.php', ['id' => $cp['course']->id]);
                                $has_items = $cp['total'] > 0;
                            ?>
                                <div class="p-3 rounded-3 border bg-light d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                                    <div style="flex-grow: 1; min-width: 0;">
                                        <div class="d-flex align-items-center gap-2 mb-1">
                                            <span class="badge bg-primary text-white rounded-pill px-2 py-0.5 fw-bold" style="font-size: 0.68rem;">
                                                <?php echo s($cp['course']->shortname); ?>
                                            </span>
                                            <h6 class="fw-bold text-dark mb-0 text-truncate" style="font-size: 0.9rem;" title="<?php echo s($cp['course']->fullname); ?>">
                                                <?php echo s($cp['course']->fullname); ?>
                                            </h6>
                                        </div>
                                        <div class="d-flex align-items-center gap-3 text-muted small mt-1" style="font-size: 0.75rem;">
                                            <span>Entregas: <strong class="text-dark"><?php echo $cp['completed']; ?> / <?php echo $cp['total']; ?></strong></span>
                                            <span>•</span>
                                            <span>Promedio: <strong class="<?php echo $cp['avg_grade'] !== null ? 'text-success' : 'text-muted'; ?>"><?php echo $cp['avg_grade'] !== null ? $cp['avg_grade'] . ' pts' : 'Al corriente'; ?></strong></span>
                                            <span>•</span>
                                            <span>Estatus: <span class="badge rounded-pill <?php echo ($cp['pct'] >= 80) ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary'; ?> fw-semibold"><?php echo ($cp['pct'] >= 100) ? 'Completado' : 'En Curso'; ?></span></span>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                        <a href="<?php echo $course_url->out(); ?>" class="btn btn-sm btn-outline-primary fw-bold px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1.5 shadow-2xs" style="font-size: 0.8rem;">
                                            <span>Entrar al Aula</span>
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="modal-footer bg-white border-top py-2.5 px-4 d-flex justify-content-between align-items-center">
                    <span class="text-muted small" style="font-size: 0.78rem;">Portal Estudiantil IINICIA • Período 2026-1</span>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-outline-secondary btn-sm rounded-3 fw-semibold px-3 py-1.5 d-inline-flex align-items-center gap-1.5" onclick="window.print()">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                            <span>Imprimir Ficha</span>
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm rounded-3 fw-semibold px-3 py-1.5" data-bs-dismiss="modal">
                            Cerrar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Script para expandir/reducir la lista de actividades en la tarjeta pequeña y filtrar el modal -->
    <script>
    function toggleAgendaList() {
        var extra = document.getElementById('iiniciaAgendaExtra');
        var text = document.getElementById('btnToggleAgendaText');
        var icon = document.getElementById('btnToggleAgendaIcon');
        if (!extra) return;

        var isHidden = (extra.style.getPropertyValue('display') === 'none' || extra.style.display === 'none' || window.getComputedStyle(extra).display === 'none');

        if (isHidden) {
            extra.style.setProperty('display', 'flex', 'important');
            if (text) text.textContent = 'Mostrar solo las 3 más próximas (Reducir)';
            if (icon) icon.innerHTML = '<polyline points="18 15 12 9 6 15"></polyline>';
        } else {
            extra.style.setProperty('display', 'none', 'important');
            var total = extra.getAttribute('data-total') || '';
            if (text) text.textContent = 'Ver todas las vigentes (' + total + ')';
            if (icon) icon.innerHTML = '<polyline points="6 9 12 15 18 9"></polyline>';
        }
    }

    function filterModalAgenda(status, btn) {
        var items = document.querySelectorAll('.iinicia-modal-agenda-item');
        var btns = document.querySelectorAll('.iinicia-modal-filter-btn');
        btns.forEach(function(b) {
            b.classList.remove('btn-primary');
            b.classList.add('btn-light', 'border');
        });

        if (btn) {
            btn.classList.remove('btn-light', 'border');
            btn.classList.add('btn-primary');
        }

        items.forEach(function(el) {
            var isComp = el.getAttribute('data-completed');
            if (status === 'all') {
                el.style.display = 'block';
            } else if (status === 'completed') {
                el.style.display = (isComp === '1') ? 'block' : 'none';
            } else if (status === 'pending') {
                el.style.display = (isComp === '0') ? 'block' : 'none';
            }
        });
    }
    </script>
<?php
echo $OUTPUT->footer();
exit;

$eventparams = array('context' => $context);
$event = \core\event\dashboard_viewed::create($eventparams);
$event->trigger();


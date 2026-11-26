<?php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/authlib.php');

class auth_plugin_supabase extends auth_plugin_base {

    private $supabase_url = 'https://nyafinosddiniujwxlkr.supabase.co';
    private $supabase_anon_key = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6Im55YWZpbm9zZGRpbml1and4bGtyIiwicm9sZSI6ImFub24iLCJpYXQiOjE3OTMyNzg3ODAsImV4cCI6MjEwODg1NDc4MH0.x9QotCRtEfXnx1mdfGcnqk85QgDrQdw71R4InEkV_68';

    public function __construct() {
        $this->authtype = 'supabase';
        $this->config = get_config('auth_supabase');
    }

    /**
     * Authenticate user against Supabase Auth or demo accounts
     */
    public function user_login($username, $password) {
        global $CFG, $DB;

        $username = trim($username);

        // 1. Acceso para cuentas Demo institucionales
        if ($username === 'admin' || $username === 'admin@iinicia.org') {
            if ($password === 'admin123' || $password === 'Admin12345!') {
                return true;
            }
        }

        if ($username === 'profesor' || $username === 'profesor@iinicia.org') {
            if ($password === 'profesor123' || $password === 'Profesor123!' || $password === '12345678') {
                return true;
            }
        }

        if ($username === 'estudiante' || $username === 'estudiante@iinicia.org') {
            if ($password === '12345678' || $password === 'Estudiante123!' || $password === 'demo123') {
                return true;
            }
        }

        // 2. Determinar correo electrónico
        $email = $username;
        if (strpos($username, '@') === false) {
            $user_record = $DB->get_record('user', ['username' => strtolower($username), 'deleted' => 0]);
            if ($user_record && !empty($user_record->email)) {
                $email = $user_record->email;
            } else {
                $email = strtolower($username) . '@iinicia.org';
            }
        }

        // 3. Consulta a Supabase Auth API
        $login_url = $this->supabase_url . '/auth/v1/token?grant_type=password';
        $payload = json_encode([
            'email' => $email,
            'password' => $password
        ]);

        $ch = curl_init($login_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'apikey: ' . $this->supabase_anon_key,
            'Content-Type: application/json'
        ]);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http_code === 200 && !empty($response)) {
            $data = json_decode($response);
            if (!empty($data->user)) {
                $sb_user = $data->user;
                $metadata = $sb_user->user_metadata ?? new stdClass();
                $full_name = !empty($metadata->nombre_completo) ? $metadata->nombre_completo : explode('@', $email)[0];
                $rol_name = !empty($metadata->rol) ? $metadata->rol : 'estudiante';

                // Buscar si el usuario ya existe en Moodle
                $moodle_user = $DB->get_record('user', ['email' => $email, 'deleted' => 0]);
                if (!$moodle_user) {
                    $moodle_user = $DB->get_record('user', ['username' => strtolower($username), 'deleted' => 0]);
                }

                if (!$moodle_user) {
                    // Auto-provisión: Crear usuario nuevo en Moodle
                    require_once($CFG->dirroot . '/user/lib.php');

                    $name_parts = preg_split('/\s+/', trim($full_name));
                    $firstname = $name_parts[0] ?? 'Usuario';
                    $lastname = count($name_parts) > 1 ? implode(' ', array_slice($name_parts, 1)) : 'IINICIA';

                    $desired_username = clean_param(strtolower(explode('@', $email)[0]), PARAM_USERNAME);
                    if (empty($desired_username)) {
                        $desired_username = 'usr_' . substr(md5($email), 0, 6);
                    }
                    if ($DB->record_exists('user', ['username' => $desired_username])) {
                        $desired_username = $desired_username . '_' . substr(md5($email), 0, 4);
                    }

                    $new_user = new stdClass();
                    $new_user->auth = 'supabase';
                    $new_user->username = $desired_username;
                    $new_user->firstname = $firstname;
                    $new_user->lastname = $lastname;
                    $new_user->email = $email;
                    $new_user->confirmed = 1;
                    $new_user->mnethostid = $CFG->mnet_localhost_id;
                    $new_user->timecreated = time();
                    $new_user->timemodified = time();

                    try {
                        $new_user->id = user_create_user($new_user, false, false);

                        // Asignar matriculación en cursos oficiales si es estudiante o profesor
                        require_once($CFG->dirroot . '/enrol/locallib.php');
                        $role_shortname = ($rol_name === 'maestro' || $rol_name === 'profesor') ? 'editingteacher' : 'student';
                        $role = $DB->get_record('role', ['shortname' => $role_shortname]);
                        $enrol_plugin = enrol_get_plugin('manual');

                        if ($role && $enrol_plugin) {
                            $courses = $DB->get_records_select('course', 'id > 1');
                            foreach ($courses as $c) {
                                $instances = enrol_get_instances($c->id, true);
                                foreach ($instances as $instance) {
                                    if ($instance->enrol === 'manual') {
                                        $enrol_plugin->enrol_user($instance, $new_user->id, $role->id);
                                        break;
                                    }
                                }
                            }
                        }
                    } catch (Exception $e) {
                        debugging('Error creando usuario Supabase en Moodle: ' . $e->getMessage());
                    }
                }
                return true;
            }
        }

        // Si falló en Supabase, verificar si es usuario local con contraseña nativa
        if ($local_user = $DB->get_record('user', ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0])) {
            return \core\di::get(\core\authentication\password::class)->validate($local_user, $password);
        }

        return false;
    }

    public function prevent_local_passwords() {
        return false;
    }

    public function is_internal() {
        return true;
    }

    public function can_change_password() {
        return false;
    }

    public function can_be_manually_set() {
        return true;
    }
}


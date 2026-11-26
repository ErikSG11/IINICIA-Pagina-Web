<?php
/**
 * =========================================================================================
 * 📘 PROGRAMACIÓN LITERARIA: CONFIGURACIÓN CENTRAL Y ENRUTADOR DINÁMICO DE RED
 * Archivo: moodle_config_dynamic.php (Moodle config.php)
 * Ecosistema: IINICIA Moodle (Web & Android)
 * =========================================================================================
 *
 * 🎯 LA METÁFORA DEL MUNDO REAL: "La Central Telefónica Camaleónica"
 * Imagina una operadora telefónica universitaria que tiene dos teléfonos en su escritorio:
 * 1. La extensión interna para llamadas locales desde la misma oficina (localhost).
 * 2. La línea abierta para llamadas inalámbricas desde teléfonos celulares en la calle (Wi-Fi).
 *
 * Por defecto, Moodle clásico tiene grabado en piedra un solo número fijo en su contrato
 * ($CFG->wwwroot = 'http://localhost:8080'). Si un alumno llamaba desde su celular apuntando
 * a la IP del Wi-Fi (ej. 192.168.x.x), Moodle se asustaba pensando que era un ataque
 * y colgaba la llamada arrojando el error 'redirecterrordetected'.
 *
 * 💡 LA SOLUCIÓN CAMALEÓNICA DE ESTE ARCHIVO:
 * Este archivo analiza en cada milisegundo a través de qué red está entrando la llamada
 * ($_SERVER['HTTP_HOST']). Si la llamada viene de localhost, Moodle responde como localhost.
 * Si la llamada viene de la IP del Wi-Fi desde un celular Android, Moodle se adapta al instante
 * y responde con esa misma IP, permitiendo pruebas móviles sin tocar nunca más el código.
 * =========================================================================================
 */
unset($CFG);
global $CFG;
$CFG = new stdClass();

// 1. Parámetros de conexión a la Base de Datos Relacional (MariaDB)
$CFG->dbtype    = 'mariadb';
$CFG->dblibrary = 'native';
$CFG->dbhost    = 'mariadb';
$CFG->dbname    = 'moodle';
$CFG->dbuser    = 'moodle';
$CFG->dbpass    = 'MoodlePass123!';
$CFG->prefix    = 'mdl_';
$CFG->dboptions = array (
  'dbpersist' => 0,
  'dbport' => 3306,
  'dbsocket' => '',
  'dbcollation' => 'utf8mb4_unicode_ci',
);

// 2. Detección Inteligente y Dinámica de la Dirección Web (wwwroot)
if (!empty($_SERVER['HTTP_HOST'])) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
    $CFG->wwwroot = $protocol . $_SERVER['HTTP_HOST'];
} else {
    $CFG->wwwroot = 'http://localhost:8080';
}

// 3. Rutas de almacenamiento de archivos de estudiantes y tareas
$CFG->dataroot  = '/var/moodledata';
$CFG->routerconfigured = true;
$CFG->admin     = 'admin';
$CFG->directorypermissions = 02777;

// 4. Inicializar toda la maquinaria interna de Moodle
require_once(__DIR__ . '/lib/setup.php');

// Nota de arquitectura: no se cierra la etiqueta PHP para evitar espacios en blanco que rompan cabeceras HTTP.

<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');

global $DB;

$sql1 = "CREATE TABLE IF NOT EXISTS {iinicia_tasks} (
    id BIGINT(10) AUTO_INCREMENT PRIMARY KEY,
    courseid BIGINT(10) NOT NULL,
    channel VARCHAR(50) DEFAULT 'general',
    teacherid BIGINT(10) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description LONGTEXT,
    attachment VARCHAR(255) DEFAULT NULL,
    attachment_url VARCHAR(500) DEFAULT NULL,
    duedate BIGINT(10) DEFAULT 0,
    points INT(10) DEFAULT 100,
    timecreated BIGINT(10) NOT NULL,
    timemodified BIGINT(10) NOT NULL,
    INDEX idx_course_channel (courseid, channel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$sql2 = "CREATE TABLE IF NOT EXISTS {iinicia_task_submissions} (
    id BIGINT(10) AUTO_INCREMENT PRIMARY KEY,
    taskid BIGINT(10) NOT NULL,
    userid BIGINT(10) NOT NULL,
    submission_type VARCHAR(50) DEFAULT 'file',
    content VARCHAR(500) DEFAULT NULL,
    fileurl VARCHAR(500) DEFAULT NULL,
    status VARCHAR(50) DEFAULT 'submitted',
    grade VARCHAR(50) DEFAULT NULL,
    feedback LONGTEXT DEFAULT NULL,
    timecreated BIGINT(10) NOT NULL,
    timemodified BIGINT(10) NOT NULL,
    INDEX idx_task_user (taskid, userid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

$DB->execute($sql1);
$DB->execute($sql2);

echo "Tables mdl_iinicia_tasks and mdl_iinicia_task_submissions created successfully!\n";

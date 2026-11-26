<?php
define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->dirroot . '/admin/tool/mfa/factor/totp/extlib/OTPHP/OTPInterface.php');
require_once($CFG->dirroot . '/admin/tool/mfa/factor/totp/extlib/OTPHP/TOTPInterface.php');
require_once($CFG->dirroot . '/admin/tool/mfa/factor/totp/extlib/OTPHP/OTP.php');
require_once($CFG->dirroot . '/admin/tool/mfa/factor/totp/extlib/OTPHP/TOTP.php');
require_once($CFG->dirroot . '/admin/tool/mfa/factor/totp/extlib/ParagonIE/ConstantTime/EncoderInterface.php');
require_once($CFG->dirroot . '/admin/tool/mfa/factor/totp/extlib/ParagonIE/ConstantTime/Binary.php');
require_once($CFG->dirroot . '/admin/tool/mfa/factor/totp/extlib/ParagonIE/ConstantTime/Base32.php');

$prof = $DB->get_record('user', ['username' => 'profesor']);
$factor_totp = \tool_mfa\plugininfo\factor::get_factor('totp');

// 1. Generate secret & setup factor for profesor
$secret = 'JBSWY3DPEHPK3PXP'; // Base32 test secret
$data = [
    'secret' => $secret,
    'devicename' => 'iPhone Profesor Test',
    'verificationcode' => '123456',
];

// Delete existing factors for clean test
$DB->delete_records('tool_mfa', ['userid' => $prof->id, 'factor' => 'totp']);

$record = new stdClass();
$record->userid = $prof->id;
$record->factor = 'totp';
$record->secret = $secret;
$record->label = 'iPhone Profesor Test';
$record->timecreated = time();
$record->timemodified = time();
$record->createdfromip = '127.0.0.1';
$record->revoked = 0;
$DB->insert_record('tool_mfa', $record);

echo "TOTP factor registered for profesor!" . PHP_EOL;

// 2. Generate current 6-digit TOTP code
$totp = \OTPHP\TOTP::create($secret);
$current_code = $totp->now();
echo "Current 6-digit code generated: " . $current_code . PHP_EOL;

// 3. Test verification
$verified = $totp->verify($current_code);
echo "Is code valid? " . ($verified ? 'YES' : 'NO') . PHP_EOL;


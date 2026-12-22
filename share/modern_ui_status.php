<?php

require_once __DIR__ . '/modern_ui_security.inc.php';
modernUiRequireAuthentication(true);
// Read-only program indicators for the classic CGI cockpit. No object data is returned.
require_once __DIR__ . '/includes/utils.inc.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$cgiConfig = read_cgi_config_file();
$mainConfigFile = $cgiConfig['main_config_file'] ?? ($cfg['main_config_file'] ?? '');
$mainConfig = $mainConfigFile !== '' ? read_main_config_file($mainConfigFile) : [];
$statusFile = $mainConfig['status_file'] ?? (__DIR__ . '/../var/status.dat');
$handle = $statusFile !== '' ? @fopen($statusFile, 'rb') : false;
if ($handle === false) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'Program status unavailable.']);
    exit;
}

$keys = [
    'enable_notifications', 'active_service_checks_enabled', 'active_host_checks_enabled',
    'passive_service_checks_enabled', 'passive_host_checks_enabled', 'enable_event_handlers',
];
$flags = array_fill_keys($keys, null);
$programStart = null;
$lastCheck = null;
$now = time();
// First bucket is the past minute. Exclude cached results and overlapping totals.
$checkCounts = array_fill_keys([
    'active_scheduled_host_check_stats', 'active_ondemand_host_check_stats', 'passive_host_check_stats',
    'active_scheduled_service_check_stats', 'active_ondemand_service_check_stats', 'passive_service_check_stats',
], null);
$inside = false;
$complete = false;
while (($line = fgets($handle)) !== false) {
    $line = trim($line);
    if ($line === 'programstatus {') {
        $inside = true;
        continue;
    }
    if (!$inside) continue;
    if ($line === '}') {
        $complete = true;
        break;
    }
    $pair = explode('=', $line, 2);
    if (count($pair) === 2) {
        $key = trim($pair[0]);
        $value = trim($pair[1]);
        if ($key === 'program_start') {
            $start = filter_var($value, FILTER_VALIDATE_INT);
            $programStart = $start > 0 && $start <= $now ? $start : null;
        }
        if (array_key_exists($key, $checkCounts) && preg_match('/^(\d{1,10}),\d+,\d+$/D', $value, $counts)) {
            $checkCounts[$key] = (int) $counts[1];
        }
        if (array_key_exists($key, $flags) && ($value === '0' || $value === '1')) {
            $flags[$key] = $value === '1';
        }
    }
}
// Stream the remaining records and retain only the newest host or service check.
$inObject = false;
while (($line = fgets($handle)) !== false) {
    $line = trim($line);
    if (!$inObject) {
        $inObject = $line === 'hoststatus {' || $line === 'servicestatus {';
    } elseif ($line === '}') {
        $inObject = false;
    } elseif (strncmp($line, 'last_check=', 11) === 0) {
        $checked = filter_var(substr($line, 11), FILTER_VALIDATE_INT);
        if ($checked > 0 && $checked <= $now && $checked > $lastCheck) $lastCheck = $checked;
    }
}
fclose($handle);
if (!$complete) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'Program status unavailable.']);
    exit;
}
echo json_encode([
    'success' => true,
    'flags' => $flags,
    'program_start' => $programStart,
    'server_time' => time(),
    'last_check' => $lastCheck,
    'checks_per_minute' => in_array(null, $checkCounts, true) ? null : array_sum($checkCounts),
]);

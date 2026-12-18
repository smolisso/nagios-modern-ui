<?php
require_once __DIR__ . '/modern_ui_security.inc.php';
modernUiRequireAuthentication(true);
require_once __DIR__ . '/includes/utils.inc.php';
require_once __DIR__ . '/modern_ui_logs.inc.php';
require_once __DIR__ . '/modern_ui_host_url.inc.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$host = $_GET['host'] ?? '';
if (!is_string($host) || $host === '' || strlen($host) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $host)) modernUiSecurityError(400, 'Invalid host.', true);
$cgi = read_cgi_config_file();
$mainFile = $cgi['main_config_file'] ?? ($cfg['main_config_file'] ?? '');
if (!is_string($mainFile) || !is_readable($mainFile)) modernUiSecurityError(503, 'Host configuration unavailable.', true);
$main = read_main_config_file($mainFile);
try {
    $access = modernUiLogAccess($cgi, $main, $_SERVER);
    // System-log access or service-only visibility must not grant host access.
    if (!($access['hosts'][$host] ?? false)) modernUiSecurityError(403, 'Host access denied.', true);
    $url = modernUiAssociatedHostUrl((string) ($main['object_cache_file'] ?? (__DIR__ . '/../var/objects.cache')), $host);
} catch (Throwable $error) { modernUiSecurityError(503, 'Host configuration unavailable.', true); }
echo json_encode(['success' => true, 'associated_url' => $url]);

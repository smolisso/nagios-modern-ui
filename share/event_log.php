<?php
require_once __DIR__ . '/modern_ui_security.inc.php';
modernUiRequireAuthentication(false);
require_once __DIR__ . '/includes/utils.inc.php';
require_once __DIR__ . '/modern_ui_logs.inc.php';
$cgi = read_cgi_config_file();
$mainFile = $cgi['main_config_file'] ?? ($cfg['main_config_file'] ?? '');
if (!is_string($mainFile) || !is_readable($mainFile)) modernUiSecurityError(503, 'Nagios log configuration is unavailable.', false);
$main = read_main_config_file($mainFile);
try { $access = modernUiLogAccess($cgi, $main, $_SERVER); } catch (Throwable $error) { modernUiSecurityError(503, 'Object permissions are unavailable.', false); }
if (!$access['system'] && !in_array(true, $access['hosts'], true) && !array_filter($access['services'], function ($values) { return in_array(true, $values, true); })) modernUiSecurityError(403, 'You are not authorized to view logs or alert history.', false);
$modernUiConfig = require __DIR__ . '/modern-ui-config.php';
$cgiBase = rtrim((string) ($cfg['cgi_base_url'] ?? 'cgi-bin'), '/') . '/';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Logs &amp; Alerts</title>
<script src="stylesheets/theme.js"></script>
<script>window.NagiosModernUIConfig = <?= json_encode($modernUiConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="stylesheets/modern-ui-time.js?v=<?= filemtime(__DIR__ . '/stylesheets/modern-ui-time.js') ?>"></script>
<script src="stylesheets/host-copy.js?v=<?= filemtime(__DIR__ . '/stylesheets/host-copy.js') ?>"></script>
<link rel="stylesheet" href="stylesheets/common.css?v=<?= filemtime(__DIR__ . '/stylesheets/common.css') ?>">
<script src="stylesheets/event-log.js?v=<?= max(filemtime(__DIR__ . '/stylesheets/event-log.js'), filemtime(__DIR__ . '/stylesheets/event-log.css')) ?>"></script>
</head>
<body class="showlog" data-log-entry="true" data-log-system="<?= $access['system'] ? 'true' : 'false' ?>" data-cgi-base-url="<?= htmlspecialchars($cgiBase, ENT_QUOTES, 'UTF-8') ?>">
<p class="lg-bootstrap">Loading Event Log search...</p>
<noscript><p>JavaScript is required for filtered log search. <a href="<?= htmlspecialchars($cgiBase . 'showlog.cgi#native', ENT_QUOTES, 'UTF-8') ?>">Open the native event log</a>.</p></noscript>
<script>window.enhanceNagiosEventLog({contentDocument:document});</script>
</body>
</html>

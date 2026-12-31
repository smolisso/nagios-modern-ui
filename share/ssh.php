<?php
require_once __DIR__ . '/modern_ui_security.inc.php';
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
modernUiRequireAuthentication($post);
require_once __DIR__ . '/includes/utils.inc.php';
require_once __DIR__ . '/modern_ui_logs.inc.php';
require_once __DIR__ . '/modern_ui_host_url.inc.php';
require_once __DIR__ . '/modern_ui_ssh.inc.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
$host = $_GET['host'] ?? null;
$exchange = $post && ($_SERVER['HTTP_X_NAGIOS_SSH'] ?? '') === 'exchange';
$login = $post ? ($_POST['login'] ?? null) : null;
if (!is_string($host) || $host === '' || strlen($host) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $host) ||
    ($post && !$exchange && (!is_string($login) || ($_SERVER['HTTP_X_NAGIOS_SSH'] ?? '') !== 'connect'))) {
    modernUiSecurityError(400, 'Invalid SSH request.', $post);
}
$cgi = read_cgi_config_file();
$file = $cgi['main_config_file'] ?? ($cfg['main_config_file'] ?? '');
try {
    if ($exchange) modernUiPhpSshExchange($cgi, $host);
    $main = read_main_config_file($file);
    $access = modernUiLogAccess($cgi, $main, $_SERVER);
    if (empty($access['hosts'][$host])) modernUiSecurityError(403, 'Host access denied.', $post);
    $object = modernUiHostObject($main['object_cache_file'] ?? (__DIR__ . '/../var/objects.cache'), $host);
    $ssh = $object ? modernUiSshRequest($cgi, $_SERVER, $object, $login) : null;
} catch (Throwable $e) { modernUiSecurityError(503, 'SSH configuration unavailable.', $post); }
if (!$ssh) modernUiSecurityError(403, 'SSH unavailable or access denied.', $post);
if ($post) {
    header('Content-Type: application/json');
    echo json_encode(['ticket' => $ssh['ticket']]);
    exit;
}
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
$label = htmlspecialchars($host, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>SSH · <?= $label ?></title>
<link rel="stylesheet" href="vendor/xterm/xterm.css">
<link rel="stylesheet" href="stylesheets/ssh.css">
<script src="stylesheets/theme.js"></script>
<script defer data-remote src="stylesheets/sysadmin.js?v=<?= filemtime(__DIR__ . '/stylesheets/sysadmin.js') ?>"></script>
<script defer src="vendor/xterm/xterm.js"></script>
<script defer src="vendor/xterm/addon-fit.js"></script>
<script defer src="stylesheets/ssh.js?v=2"></script>
</head><body>
<header>
<h1><span>SSH</span> <?= $label ?></h1>
<small><?= htmlspecialchars($object['address'], ENT_QUOTES, 'UTF-8') ?> · Port <?= (int)$ssh['port'] ?></small>
<div id="status" role="status">Disconnected</div>
<button id="disconnect" hidden>Disconnect</button>
</header>
<main>
<form id="connect" autocomplete="off">
<h2>SSH connection</h2>
<p><?= $ssh['key'] ? 'Use the SSH key configured on the Nagios server.' : 'Enter your username here and your password at the terminal prompt.' ?></p>
<label for="login">Username</label>
<input id="login" required maxlength="64" autofocus value="<?= htmlspecialchars($ssh['username'], ENT_QUOTES, 'UTF-8') ?>" <?= $ssh['key'] ? 'readonly' : '' ?>>
<button type="submit">Connect</button>
</form>
<div id="terminal" hidden></div>
</main>
</body></html>

<?php
require_once __DIR__ . '/modern_ui_security.inc.php';
$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
modernUiRequireAuthentication($post);
require_once __DIR__ . '/includes/utils.inc.php';
require_once __DIR__ . '/modern_ui_logs.inc.php';
require_once __DIR__ . '/modern_ui_host_url.inc.php';
require_once __DIR__ . '/modern_ui_rdp.inc.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' blob: data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
$host = $_GET['host'] ?? null;
$action = $_SERVER['HTTP_X_NAGIOS_RDP'] ?? '';
if (!is_string($host) || $host === '' || strlen($host) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $host) ||
    ($post && !in_array($action, ['certificate', 'trust', 'connect', 'exchange'], true)))
    modernUiSecurityError(400, 'Invalid RDP request.', $post);
$cgi = read_cgi_config_file();
$policy = modernUiRemotePolicy($cgi, $_SERVER, $post, modernUiRemoteSettings('rdp'));
if (!$policy) modernUiSecurityError(403, 'Remote desktop unavailable or access denied.', $post);
try {
    // The short-lived ticket also binds exchanges to this user, host and configuration.
    if ($post && $action === 'exchange') modernUiRdpExchange($policy, $host);
    $main = read_main_config_file($cgi['main_config_file'] ?? ($cfg['main_config_file'] ?? ''));
    $access = modernUiLogAccess($cgi, $main, $_SERVER);
    if (empty($access['hosts'][$host])) modernUiSecurityError(403, 'Host access denied.', $post);
    $object = modernUiHostObject($main['object_cache_file'] ?? (__DIR__ . '/../var/objects.cache'), $host);
    $checks = [];
    $target = modernUiRdpTarget($policy, $object ?? [], $checks);
    if (!$target) modernUiSecurityError(403, 'Remote desktop unavailable for this host.', $post);
    if ($post) {
        if ($action === 'connect') {
            $credentials = modernUiRdpCredentials($_POST);
            if (!$credentials) modernUiSecurityError(400, 'Enter a valid username, optional domain and password.', true);
        }
        $target['pin'] = modernUiRdpVerify($target, $action, $_POST);
        $ticket = modernUiRdpStart($policy, $host, $target, $credentials);
        header('Content-Type: application/json');
        echo json_encode(['ticket' => $ticket]);
        exit;
    }
} catch (Throwable $e) {
    modernUiSecurityError(503, 'Unable to start Remote Desktop. Check the RDP configuration and virtual display.', $post);
}
$label = htmlspecialchars($host, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Remote Desktop · <?= $label ?></title>
<link rel="stylesheet" href="stylesheets/ssh.css">
<link rel="stylesheet" href="stylesheets/rdp.css?v=4">
<script src="stylesheets/theme.js"></script>
<script defer data-remote src="stylesheets/sysadmin.js?v=<?= filemtime(__DIR__ . '/stylesheets/sysadmin.js') ?>"></script>
<script type="module" src="stylesheets/rdp.js?v=4"></script>
</head><body>
<header>
<h1><span>RDP</span> <?= $label ?></h1>
<small><?= htmlspecialchars($target['address'], ENT_QUOTES, 'UTF-8') ?> · Port <?= $target['port'] ?></small>
<div id="status" role="status">Disconnected</div>
<?php if (($policy['clipboard_export'] ?? true) === true): ?>
<button id="copy-remote" type="button" hidden title="Copy remote text to this PC">
<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 5V4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h1"/></svg>
<span aria-live="polite">Copy to PC</span>
</button>
<?php endif; ?>
<?php if (($policy['clipboard_import'] ?? $policy['clipboard_export'] ?? true) === true): ?>
<button id="paste-remote" type="button" hidden>Paste to RDP</button>
<?php endif; ?>
<button id="fullscreen" hidden>Full screen</button>
<button id="disconnect" hidden>Disconnect</button>
</header>
<main>
<section id="certificate" aria-labelledby="cert-heading">
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 3 6v6c0 5 5 8 9 10 4-2 9-5 9-10V6Z"/><path d="m8 12 3 3 5-6"/></svg>
<h2 id="cert-heading">Checking certificate…</h2>
<p id="cert-info" role="status">Contacting <?= $label ?> before sign-in.</p>
<div id="cert-details" hidden>
<dl>
<dt>Server</dt><dd><?= $label ?></dd>
<dt>Address</dt><dd id="cert-address"></dd>
<dt>Issued to</dt><dd id="cert-name"></dd>
<dt>Expires</dt><dd id="cert-expires"></dd>
</dl>
<small>SHA-256 fingerprint</small>
<code id="cert-pin"></code>
<p>Verify this fingerprint with the server administrator. Trusting it saves it for all authorized Nagios users on this server.</p>
</div>
<div id="cert-actions" hidden>
<button id="cancel" type="button">Cancel</button>
<button id="trust" type="button">Trust and continue</button>
</div>
<button id="retry" type="button" hidden>Check again</button>
</section>
<form id="connect" autocomplete="off" method="post" hidden>
<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M12 17v4m-4 0h8M8 12l-2-2 2-2m8 0 2 2-2 2M6 10h12"/></svg>
<h2>Remote Desktop</h2>
<p>Sign in to <strong><?= $label ?></strong> with your Windows account.</p>
<label for="login">Username</label>
<input id="login" required maxlength="254" spellcheck="false" autocapitalize="none" autocomplete="off">
<label for="password">Password</label>
<input id="password" required type="password" maxlength="510" autocomplete="new-password">
<label for="domain">Domain <small>Optional</small></label>
<input id="domain" maxlength="255" spellcheck="false" autocapitalize="none" autocomplete="off">
<p id="error" role="alert" hidden></p>
<button type="submit" disabled>Connect</button>
</form>
<div id="desktop" hidden></div>
</main>
</body></html>

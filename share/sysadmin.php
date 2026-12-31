<?php
require_once __DIR__ . '/modern_ui_security.inc.php';
$cgi = modernUiRequireAuthentication(true);
require_once __DIR__ . '/modern_ui_remote.inc.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['POST','GET'], true)) modernUiSecurityError(405, 'Method not allowed.', true);
$post = $method === 'POST';
if ($post && ($_SERVER['HTTP_X_NAGIOS_SYSADMIN'] ?? '') !== '1')
    modernUiSecurityError(403, 'Invalid request.', true);

$policy = modernUiRemoteBasePolicy($cgi, $_SERVER, $post, modernUiRemoteSettings('ssh'))
    ?? modernUiRemoteBasePolicy($cgi, $_SERVER, $post, modernUiRemoteSettings('rdp'));
if (!$policy) modernUiSecurityError(403, 'Remote access unavailable.', true);

// Inspect the web worker, which may have different PHP modules and filesystem
// permissions from the provisioning CLI. Never create a session database here.
function modernAdminPreflight(): array
{
    $dir = MODERN_ADMIN_DIR;
    $users = "$dir/users.sqlite";
    $sessions = "$dir/sessions";
    $state = "$sessions/state.sqlite";
    $checks = [
        'pdo_sqlite' => extension_loaded('pdo_sqlite') && class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true),
        'argon2id' => defined('PASSWORD_ARGON2ID'),
        'account_directory' => is_dir($dir) && !is_link($dir) && is_executable($dir),
        'protected_directories' => !is_writable($dir) && !is_writable(dirname($dir)),
        'accounts_readable' => is_file($users) && !is_link($users) && is_readable($users),
        'accounts_read_only' => !is_writable($users),
        'sessions_private' => is_dir($sessions) && !is_link($sessions) && (fileperms($sessions) & 0077) === 0,
        'sessions_writable' => is_executable($sessions) && is_writable($sessions),
        'session_database' => !is_link($state) && (!file_exists($state) ||
            (is_file($state) && is_readable($state) && is_writable($state))),
    ];
    if ($checks['pdo_sqlite'] && $checks['account_directory'] && $checks['protected_directories']
        && $checks['accounts_readable'] && $checks['accounts_read_only']) {
        try {
            $db = modernAdminDb(false);
            $db->query('SELECT username, password_hash, revision, enabled FROM accounts LIMIT 0');
            $checks['account_schema'] = (bool) $db->query('SELECT dummy_hash FROM metadata LIMIT 1')->fetchColumn();
        } catch (Throwable $e) {
            $checks['account_schema'] = false;
        }
    }
    return ['php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'sapi' => PHP_SAPI,
        'failed' => array_keys(array_filter($checks, static function ($ok) { return !$ok; })), 'checks' => $checks];
}

if (!$post && ($_GET['check'] ?? '') === '1') {
    echo json_encode(modernAdminPreflight(), JSON_PRETTY_PRINT);
    exit;
}
try {
    $limits = modernAdminLimits();
    $action = $post ? ($_POST['action'] ?? '') : '';
    $session = modernAdminSession($policy, $action === 'activity' ? $limits['idle_seconds'] : 0);
    if ($post) {
        if ($action === 'lock') {
            if (modernAdminDigest()) modernAdminRevoke(modernAdminDb(true));
            setcookie(MODERN_ADMIN_COOKIE, '', ['expires' => 1, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
            if ($session) modernAdminAudit('lock', $policy, $session['operator']);
            $session = null;
        } elseif ($action === 'unlock' && is_string($_POST['username'] ?? null) && is_string($_POST['password'] ?? null)) {
            $session = modernAdminUnlock($policy, trim($_POST['username']), $_POST['password'], $limits);
            if (!$session) modernUiSecurityError(403, 'Sign-in failed. Check your credentials or try again later.', true);
        } elseif ($action !== 'activity') modernUiSecurityError(400, 'Invalid request.', true);
    }
    echo json_encode($limits + ['active' => (bool) $session, 'operator' => $session['operator'] ?? '',
        'remaining' => $session ? max(0, $session['expires'] - time()) : 0]);
} catch (Throwable $e) {
    $failed = modernAdminPreflight()['failed'];
    $reason = $failed[0] ?? 'runtime';
    if (!$failed && $e instanceof PDOException) $reason = 'sqlite_' . (int) ($e->errorInfo[1] ?? 0);
    // Keep raw database errors, credentials and exception traces out of HTTP responses.
    error_log('Nagios Modern UI Sysadmin failure [' . $reason . '] ' . get_class($e) . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
    modernUiSecurityError(503, "Sysadmin mode unavailable ($reason). See sysadmin.php?check=1.", true);
}

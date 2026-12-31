<?php
// Second authentication for browser SSH/RDP only. Never change REMOTE_USER.
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

const MODERN_ADMIN_DIR = '/var/lib/nagios-modern-ui/sysadmin';
const MODERN_ADMIN_COOKIE = '__Host-NagiosSysadmin';
const MODERN_ADMIN_TOOLS_VERSION = '1.0.0';

// Inspect the CLI header as text only. Never include or run privileged tools from the UI.
function modernAdminToolsVersion(): ?string
{
    $file = dirname(__DIR__) . '/scripts/sysadmin-users.php';
    if (!@is_file($file) || is_link($file)) return null;
    $header = @file_get_contents($file, false, null, 0, 512);
    return preg_match("/^const SYSADMIN_TOOLS_VERSION = '([0-9]+[.][0-9]+[.][0-9]+)';/m", (string) $header, $match)
        ? $match[1] : null;
}

function modernAdminLimits(): array
{
    $settings = modernUiRemoteSettings('sysadmin');
    foreach (['idle_seconds' => 1800, 'max_seconds' => 28800] as $key => $default) {
        $value = $settings[$key] ?? null;
        $limits[$key] = is_int($value) && $value > 0 && $value <= PHP_INT_MAX - time() ? $value : $default;
    }
    return $limits;
}

function modernAdminDb(bool $sessions): PDO
{
    $dir = MODERN_ADMIN_DIR;
    if (!is_dir($dir) || is_link($dir) || is_writable($dir) || is_writable(dirname($dir)))
        throw new RuntimeException('Invalid account directory');
    $file = "$dir/users.sqlite";
    if ($sessions) {
        $state = "$dir/sessions";
        if (!is_dir($state) || is_link($state) || (fileperms($state) & 0077) || !is_writable($state))
            throw new RuntimeException('Invalid session directory');
        $file = "$state/state.sqlite";
    } elseif (!is_file($file) || is_writable($file)) {
        throw new RuntimeException('Account database must be read-only');
    }
    if (is_link($file)) throw new RuntimeException('Invalid database path');
    $mask = umask(0077);
    try {
        $db = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 2, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA trusted_schema = OFF');
        if (!$sessions) $db->exec('PRAGMA query_only = ON');
        return $db;
    } finally { umask($mask); }
}

function modernAdminAccount(string $name): ?array
{
    $query = modernAdminDb(false)->prepare('SELECT username, password_hash, revision FROM accounts WHERE username = ? COLLATE BINARY AND enabled = 1');
    $query->execute([$name]);
    return $query->fetch() ?: null;
}

function modernAdminDigest(): ?string
{
    $cookie = $_COOKIE[MODERN_ADMIN_COOKIE] ?? null;
    return is_string($cookie) && preg_match('/^[a-f0-9]{64}$/D', $cookie) ? hash('sha256', $cookie) : null;
}

// Scope each elevation to the authenticated Nagios account and HTTPS origin.
function modernAdminSession(array $policy, int $activityWindow = 0): ?array
{
    $digest = modernAdminDigest();
    if (!$digest) return null;
    try {
        $db = modernAdminDb(true);
        // Sessions created before the upgrade retain their original fixed deadline.
        $query = $db->prepare('SELECT * FROM sessions
            WHERE digest = ? AND principal = ? AND origin = ? AND expires > ?');
        $query->execute([$digest, $policy['user'], $policy['origin'], time()]);
        $session = $query->fetch();
        $query->closeCursor();
        if (!$session) return null;
        $account = modernAdminAccount($session['username']);
        if (!$account || !hash_equals($account['revision'], $session['revision'])) return null;
        $now = time();
        $hard = (int) ($session['hard_expires'] ?? $session['expires']);
        $expires = min((int) $session['expires'], $hard);
        if ($expires <= $now) return null;
        if ($activityWindow > 0 && $expires < $hard) {
            // Concurrent tabs may extend the idle deadline, never shorten it or revive a lock.
            $expires = max($expires, min($hard, $now + $activityWindow));
            $update = $db->prepare('UPDATE sessions SET expires = MAX(expires, CAST(? AS INTEGER))
                WHERE digest = ? AND expires > ? AND hard_expires >= ?');
            $update->execute([$expires, $digest, $now, $expires]);
            if (!$update->rowCount()) return null;
        }
        return ['operator' => $account['username'], 'expires' => $expires];
    } catch (Throwable $e) {
        // A missing extension or storage failure must leave monitoring and website links usable.
        return null;
    }
}

function modernAdminAudit(string $event, array $policy, string $name): void
{
    if (!function_exists('syslog')) return;
    syslog(LOG_AUTH | LOG_NOTICE, 'nagios-modern-ui ' . json_encode([
        'event' => 'sysadmin_' . $event, 'nagios_user' => $policy['user'],
        'operator' => preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $name) ? $name : null,
        'peer' => $_SERVER['REMOTE_ADDR'] ?? null,
    ]));
}

function modernAdminRevoke(PDO $db): void
{
    $digest = modernAdminDigest();
    if ($digest) $db->prepare('DELETE FROM sessions WHERE digest = ?')->execute([$digest]);
}

function modernAdminUnlock(array $policy, string $name, string $password, array $limits): ?array
{
    $db = modernAdminDb(true);
    $db->exec('CREATE TABLE IF NOT EXISTS sessions (digest TEXT PRIMARY KEY, principal TEXT NOT NULL,
        origin TEXT NOT NULL, username TEXT NOT NULL, revision TEXT NOT NULL, expires INTEGER NOT NULL, hard_expires INTEGER);
        CREATE TABLE IF NOT EXISTS attempts (id INTEGER PRIMARY KEY, account TEXT NOT NULL, at INTEGER NOT NULL)');
    $now = time();
    $bucket = hash('sha256', strtolower($name));
    // Reserve a slot before checking the password, including concurrent attempts.
    $db->exec('BEGIN IMMEDIATE');
    $columns = $db->query('PRAGMA table_info(sessions)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('hard_expires', $columns, true)) $db->exec('ALTER TABLE sessions ADD COLUMN hard_expires INTEGER');
    $db->prepare('DELETE FROM attempts WHERE at <= ?')->execute([$now - 300]);
    $db->prepare('DELETE FROM sessions WHERE expires <= ?')->execute([$now]);
    $query = $db->prepare('SELECT COUNT(*) AS total, SUM(account = ?) AS own FROM attempts');
    $query->execute([$bucket]);
    $count = $query->fetch();
    $query->closeCursor();
    if ($count['total'] >= 100 || $count['own'] >= 6) {
        $db->exec('ROLLBACK');
        modernAdminAudit('limited', $policy, $name);
        return null;
    }
    $db->prepare('INSERT INTO attempts(account, at) VALUES (?, ?)')->execute([$bucket, $now]);
    $attempt = $db->lastInsertId();
    $db->exec('COMMIT');
    $account = modernAdminAccount($name);
    $hash = $account['password_hash'] ?? modernAdminDb(false)->query('SELECT dummy_hash FROM metadata')->fetchColumn();
    if (strlen($password) > 1024 || !password_verify($password, $hash) || !$account) {
        modernAdminAudit('denied', $policy, $name);
        return null;
    }

    $token = bin2hex(random_bytes(32));
    $now = time();
    $hard = $now + $limits['max_seconds'];
    $expires = min($hard, $now + $limits['idle_seconds']);
    $db->beginTransaction();
    modernAdminRevoke($db);
    $db->prepare('DELETE FROM attempts WHERE id = ? AND account = ?')->execute([$attempt, $bucket]);
    $db->prepare('INSERT INTO sessions(digest, principal, origin, username, revision, expires, hard_expires) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([hash('sha256', $token), $policy['user'], $policy['origin'], $name, $account['revision'], $expires, $hard]);
    $db->commit();
    setcookie(MODERN_ADMIN_COOKIE, $token, ['path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    modernAdminAudit('unlock', $policy, $name);
    return ['operator' => $name, 'expires' => $expires];
}

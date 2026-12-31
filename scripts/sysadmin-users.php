<?php
if (PHP_SAPI !== 'cli') exit(1);
// Standalone provisioning tool. Run from a trusted copy outside the web root.
const SYSADMIN_TOOLS_VERSION = '1.0.0';
const UI_AUTH_DIR = '/var/lib/nagios-modern-ui/sysadmin';
const UI_AUTH_HASH_OPTIONS = ['memory_cost' => 32768, 'time_cost' => 3, 'threads' => 1];

function uiAccountName(string $name): bool
{
    return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D', $name)
        && strtolower($name) !== 'nagiosadmin';
}

function prepareStorage(): void
{
    $web = getenv('NAGIOS_PHP_USER') ?: 'www-data';
    $account = posix_getpwnam($web);
    if (!$account || !$account['uid']) throw new RuntimeException('Check NAGIOS_PHP_USER');
    $dir = UI_AUTH_DIR;
    foreach ([dirname($dir), $dir] as $path) {
        if (!is_dir($path) && !mkdir($path, 0755)) throw new RuntimeException('Cannot create ' . $path);
        if (is_link($path) || fileowner($path) !== 0 || (fileperms($path) & 0022))
            throw new RuntimeException('Expected protected root-owned directory at ' . $path);
    }
    $state = "$dir/sessions";
    if ((!is_dir($state) && !mkdir($state, 0700)) || is_link($state) ||
        !chgrp($dir, $account['gid']) || !chmod($dir, 0750) ||
        !chown($state, $account['uid']) || !chgrp($state, $account['gid']) || !chmod($state, 0700))
        throw new RuntimeException('Cannot protect Sysadmin storage');
}

function accountPassword(string $prompt): string
{
    static $interactive;
    $interactive = $interactive ?? stream_isatty(STDIN);
    if ($interactive) {
        fwrite(STDERR, $prompt);
        system('stty -echo', $status);
        if ($status) throw new RuntimeException('Cannot hide password input');
    }
    try {
        $input = fgets(STDIN);
        if ($input === false) throw new RuntimeException('Missing password input');
        return rtrim($input, "\r\n");
    } finally {
        if ($interactive) {
            system('stty echo');
            fwrite(STDERR, "\n");
        }
    }
}

try {
    if ($argc === 2 && $argv[1] === '--version') {
        echo SYSADMIN_TOOLS_VERSION . "\n";
        exit(0);
    }
    if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) throw new RuntimeException('Run as root with PHP POSIX enabled');
    if (!extension_loaded('pdo_sqlite')) throw new RuntimeException('Install PHP PDO SQLite first');
    $cmd = $argv[1] ?? '';
    $name = $argv[2] ?? '';
    if (!in_array($cmd, ['list', 'add', 'passwd', 'disable', 'enable', 'delete'], true)
        || ($cmd === 'list' ? $argc !== 2 : $argc !== 3 || !uiAccountName($name)))
        throw new RuntimeException('Usage: php sysadmin-users.php --version|list OR php sysadmin-users.php add|passwd|disable|enable|delete personal.name');
    if (!defined('PASSWORD_ARGON2ID')) throw new RuntimeException('PHP Argon2id support required');
    $file = UI_AUTH_DIR . '/users.sqlite';
    // A newly created shared parent must be traversable by the web worker.
    umask(0022);
    $init = !is_file($file);
    if ($init && $cmd !== 'add') throw new RuntimeException('Add a personal account first');
    if ($init) prepareStorage();
    umask(0027);
    foreach ([dirname(UI_AUTH_DIR), UI_AUTH_DIR] as $path) {
        if (is_link($path) || fileowner($path) !== 0 || (fileperms($path) & 0022))
            throw new RuntimeException('Unsafe storage directory');
    }
    if (is_link($file)) throw new RuntimeException('Unsafe account database');
    $db = new PDO('sqlite:' . $file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    if ($init) {
        $db->beginTransaction();
        $db->exec('CREATE TABLE IF NOT EXISTS accounts (username TEXT PRIMARY KEY COLLATE NOCASE,
            password_hash TEXT NOT NULL, enabled INTEGER NOT NULL, revision TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS metadata (id INTEGER PRIMARY KEY, dummy_hash TEXT NOT NULL)');
        $db->prepare('INSERT OR IGNORE INTO metadata VALUES (1, ?)')->execute([
            password_hash(bin2hex(random_bytes(32)), PASSWORD_ARGON2ID, UI_AUTH_HASH_OPTIONS)]);
        $db->commit();
        if (!chgrp($file, filegroup(UI_AUTH_DIR)) || !chmod($file, 0640))
            throw new RuntimeException('Check account file permissions');
        echo "Account database ready.\n";
    }
    if ($cmd === 'list') {
        foreach ($db->query('SELECT username, enabled FROM accounts ORDER BY username') as $row)
            printf("%-32s %s\n", $row['username'], $row['enabled'] ? 'enabled' : 'disabled');
    } else {
        if ($cmd === 'delete') {
            $query = $db->prepare('SELECT username, revision FROM accounts WHERE username = ?');
            $query->execute([$name]);
            $account = $query->fetch(PDO::FETCH_ASSOC);
            $query->closeCursor();
            if (!$account) throw new RuntimeException('Unknown account');
            $name = $account['username'];
            fwrite(STDERR, "Permanently delete Sysadmin account '$name'? Type yes to confirm: ");
            if (trim((string) fgets(STDIN)) !== 'yes') throw new RuntimeException('Deletion cancelled');
            // Do not delete a replacement account created while waiting for confirmation.
            $query = $db->prepare('DELETE FROM accounts WHERE username = ? AND revision = ?');
            $query->execute([$name, $account['revision']]);
        } elseif ($cmd === 'add' || $cmd === 'passwd') {
            $secret = accountPassword('New password (minimum 12 characters): ');
            if (strlen($secret) > 1024)
                throw new RuntimeException('Password exceeds 1024 bytes');
            if (!preg_match('/\A.{12}/us', $secret))
                throw new RuntimeException('Use at least 12 characters (UTF-8)');
            if ($secret !== accountPassword('Confirm password: '))
                throw new RuntimeException('Passwords do not match');
            $hash = password_hash($secret, PASSWORD_ARGON2ID, UI_AUTH_HASH_OPTIONS);
            unset($secret);
            $sql = $cmd === 'add' ? 'INSERT INTO accounts(password_hash, revision, username, enabled) VALUES (?, ?, ?, 1)'
                : 'UPDATE accounts SET password_hash = ?, revision = ? WHERE username = ?';
            $query = $db->prepare($sql);
            $query->execute([$hash, bin2hex(random_bytes(16)), $name]);
        } else {
            $query = $db->prepare('UPDATE accounts SET enabled = ?, revision = ? WHERE username = ?');
            $query->execute([(int) ($cmd === 'enable'), bin2hex(random_bytes(16)), $name]);
        }
        if (!$query->rowCount()) throw new RuntimeException($cmd === 'delete'
            ? 'Account changed or removed. Check the account list.' : 'Unknown account');
        echo "$cmd $name OK\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

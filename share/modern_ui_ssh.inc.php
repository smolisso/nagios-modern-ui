<?php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

const MODERN_SSH_KNOWN_HOSTS = '/var/lib/nagios-modern-ui/ssh-known-hosts/known_hosts';

require_once __DIR__ . '/modern_ui_remote.inc.php';

function modernUiSshSettings(): array
{
    return modernUiRemoteSettings('ssh');
}

function modernUiPhpSshPolicy(array $cgi, array $server, bool $post, ?array $policy = null): ?array
{
    return modernUiRemotePolicy($cgi, $server, $post, $policy ?? modernUiSshSettings());
}

function modernUiSshRequest(array $cgi, array $server, array $object, ?string $login = null): ?array
{
    $policy = modernUiPhpSshPolicy($cgi, $server, $login !== null);
    if (!$policy) return null;
    $target = modernUiPhpSshTarget($policy, $object, $login);
    if ($target && $login !== null) {
        $target['ticket'] = modernUiPhpSshStart($policy, $object['host_name'], $target);
    }
    return $target;
}

// OpenSSH creates the shared file on the first accepted host key.
// Diagnostics and host previews must not create files.
function modernUiSshKnownHostsReady(): bool
{
    $file = MODERN_SSH_KNOWN_HOSTS;
    $dir = dirname($file);
    if (!is_dir($dir) || is_link($dir) || !is_readable($dir) || !is_writable($dir) ||
        !is_executable($dir) || (fileperms($dir) & 0077) || fileowner($dir) !== fileowner('/proc/self'))
        return false;
    if (is_link($file)) return false;
    return !file_exists($file) || (is_file($file) && is_readable($file) && is_writable($file)
        && fileowner($file) === fileowner($dir) && !(fileperms($file) & 0077));
}

function modernUiPhpSshTarget(array $policy, array $object, ?string $login): ?array
{
    $address = $object['address'] ?? '';
    $port = filter_var($object['_ssh_port'] ?? 22, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    $key = $policy['private_key'] ?? null;
    $name = $object['_ssh_username'] ?? ($policy['default_username'] ?? '');
    $allowed = $policy['allowed_logins'] ?? [];
    if (($object['_ssh_enabled'] ?? '') !== '1' || !$port ||
        !modernUiRemoteAddressAllowed($address, $policy['allowed_addresses'] ?? []) ||
        !is_array($allowed) || !$allowed || !modernUiSshKnownHostsReady()) return null;
    if ($key !== null && (!is_string($key) || substr($key, 0, 1) !== '/' ||
        !is_file($key) || !is_readable($key) || (fileperms($key) & 0077) ||
        !in_array($name, $allowed, true) || ($login !== null && $login !== $name))) return null;
    if ($login !== null && (!preg_match('/^[a-zA-Z_][a-zA-Z0-9._-]{0,63}$/D', $login) ||
        !in_array($login, $allowed, true))) return null;
    foreach (['/usr/bin/php', '/usr/bin/ssh', '/usr/bin/setsid', '/usr/bin/stty'] as $tool) {
        if (!is_executable($tool)) return null;
    }
    if (PHP_VERSION_ID < 70400 || !function_exists('proc_open') || !function_exists('stream_socket_client')) return null;
    return ['username' => $login ?? $name, 'key' => $key !== null, 'address' => $address,
        'port' => $port];
}

function modernUiPhpSshStart(array $policy, string $host, array $target): string
{
    $ticket = bin2hex(random_bytes(32));
    $path = modernUiRemoteSocket('ssh', $policy, $host, $ticket);
    // setsid forks once. Only the short-lived launcher is waited on by HTTP.
    $process = proc_open(['/usr/bin/setsid', '--fork', '/usr/bin/php', '-d', 'display_errors=0',
        __DIR__ . '/modern_ui_ssh_worker.inc.php'], [
            ['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a']
        ], $pipes, '/', ['PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8']);
    if (!$process) throw new RuntimeException('Launcher unavailable');
    try {
        // Refuse to launch with a different policy if the configuration changed mid-request.
        unset($policy['user']);
        fwrite($pipes[0], json_encode([$path, $target, hash('sha256', serialize($policy))], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 3);
        if (fgets($pipes[1], 16) !== "ready\n") throw new RuntimeException('SSH worker unavailable');
        return $ticket;
    } finally {
        proc_close($process);
    }
}

function modernUiPhpSshExchange(array $cgi, string $host): void
{
    $policy = modernUiPhpSshPolicy($cgi, $_SERVER, true);
    $ticket = $_POST['ticket'] ?? '';
    if (!$policy || !is_string($ticket) || !preg_match('/^[a-f0-9]{64}$/D', $ticket))
        modernUiSecurityError(403, 'SSH access denied.', true);
    $input = $_POST['input'] ?? '';
    if (!is_string($input) || strlen($input) > 12000 || base64_decode($input, true) === false)
        modernUiSecurityError(400, 'Invalid terminal input.', true);
    $request = json_encode(['input' => $input, 'close' => isset($_POST['close']),
        'cols' => (int) ($_POST['cols'] ?? 0), 'rows' => (int) ($_POST['rows'] ?? 0)]);
    $path = modernUiRemoteSocket('ssh', $policy, $host, $ticket);
    $socket = @stream_socket_client('unix://' . $path, $errno, $error, 1);
    if (!$socket) modernUiSecurityError(410, 'SSH session expired.', true);
    stream_set_timeout($socket, 3);
    if (@fwrite($socket, $request . "\n") !== strlen($request) + 1 ||
        !($reply = @fgets($socket, 100000))) modernUiSecurityError(503, 'SSH unavailable.', true);
    fclose($socket);
    header('Content-Type: application/json');
    echo $reply;
    exit;
}

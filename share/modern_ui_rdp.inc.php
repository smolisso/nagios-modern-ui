<?php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/modern_ui_remote.inc.php';
require_once __DIR__ . '/modern_ui_rdp_certificate.inc.php';

function modernUiRdpTools(): array
{
    return [
        'php' => '/usr/bin/php', 'setsid' => '/usr/bin/setsid', 'xauth' => '/usr/bin/xauth',
        'xfreerdp' => is_executable('/usr/bin/xfreerdp3') ? '/usr/bin/xfreerdp3' : '/usr/bin/xfreerdp',
        'xvnc' => is_executable('/usr/bin/Xtigervnc') ? '/usr/bin/Xtigervnc' : '/usr/bin/Xvnc',
    ];
}

function modernUiRdpCertificateMode(array $config, array $object): string
{
    if (isset($object['_rdp_fingerprint'])) return 'configured';
    return ($config['trust_on_first_use'] ?? true) === true ? 'first_use' : 'ca';
}

// All destination parameters come from the effective Nagios object.
function modernUiRdpTarget(array $config, array $object, array &$checks): ?array
{
    $address = $object['address'] ?? '';
    $port = filter_var($object['_rdp_port'] ?? 3389, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    $pin = strtolower(str_replace(':', '', trim($object['_rdp_fingerprint'] ?? '')));
    $mode = modernUiRdpCertificateMode($config, $object);
    $checks = [
        'host_enabled_in_cache' => ($object['_rdp_enable'] ?? '') === '1',
        'address_allowed' => modernUiRemoteAddressAllowed($address, $config['allowed_addresses'] ?? []),
        'port_valid' => $port !== false,
        'fingerprint_valid' => !isset($object['_rdp_fingerprint']) || preg_match('/^[a-f0-9]{64}$/D', $pin) === 1,
        'openssl' => function_exists('openssl_x509_fingerprint') && function_exists('openssl_x509_parse')
            && function_exists('stream_socket_enable_crypto'),
        'known_hosts_ready' => $mode !== 'first_use' || modernUiRdpStoreReady(),
        'php_version' => PHP_VERSION_ID >= 70400,
        'proc_open' => function_exists('proc_open'),
        'stream_socket_client' => function_exists('stream_socket_client'),
        'novnc' => is_readable(__DIR__ . '/vendor/novnc/core/rfb.js'),
    ];
    foreach (modernUiRdpTools() as $name => $path) $checks[$name] = is_executable($path);
    if (in_array(false, $checks, true)) return null;
    return ['address' => $address, 'port' => $port, 'pin' => $pin, 'certificate_mode' => $mode];
}

function modernUiRdpCredentials(array $fields): ?array
{
    $login = $fields['login'] ?? null;
    $domain = $fields['domain'] ?? '';
    $password = $fields['password'] ?? null;
    foreach ([$login, $domain, $password] as $value) {
        if (!is_string($value) || preg_match('/[\x00\r\n]/', $value)) return null;
    }
    $login = trim($login);
    $domain = trim($domain);
    if ($login === '' || $password === '' || strlen($login) > 254 || strlen($domain) > 255 ||
        strlen($password) > 510 || !preg_match('//u', $password)) return null;
    if (strpos($login, '\\') !== false) {
        if ($domain !== '') return null;
        [$domain, $login] = explode('\\', $login, 2);
    }
    if (!preg_match('/^[\pL\pN_.@ $-]+$/uD', $login) || !preg_match('/^[\pL\pN_.-]*$/uD', $domain)) return null;
    return compact('login', 'domain', 'password');
}

// The session is bound to the identity and current access configuration.
function modernUiRdpSocket(array $policy, string $host, string $ticket): string
{
    return modernUiRemoteSocket('rdp', $policy, $host, hash('sha256', $ticket . serialize($policy)));
}

function modernUiRdpStart(array $policy, string $host, array $target, array $credentials): string
{
    $ticket = bin2hex(random_bytes(32));
    $path = modernUiRdpSocket($policy, $host, $ticket);
    unset($policy['user']);
    $process = proc_open(['/usr/bin/setsid', '--fork', '/usr/bin/php', '-d', 'display_errors=0',
        __DIR__ . '/modern_ui_rdp_worker.inc.php'], [
            ['pipe', 'r'], ['pipe', 'w'], ['file', '/dev/null', 'a']
        ], $pipes, '/', ['PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8']);
    if (!$process) throw new RuntimeException('Worker unavailable');
    try {
        $message = json_encode([$path, $target, $credentials, hash('sha256', serialize($policy))], JSON_THROW_ON_ERROR);
        $sent = fwrite($pipes[0], $message);
        fclose($pipes[0]);
        stream_set_timeout($pipes[1], 9);
        if ($sent !== strlen($message)) throw new RuntimeException('Startup failed');
        $status = trim((string) fgets($pipes[1], 64));
        if ($status === 'busy') modernUiSecurityError(429, 'All RDP sessions are in use.', true);
        if ($status !== 'ready') throw new RuntimeException('Startup failed');
        return $ticket;
    } finally {
        fclose($pipes[1]);
        proc_close($process);
    }
}

// One exchange per request. Never replay a possibly delivered mouse or key event.
function modernUiRdpExchange(array $policy, string $host): void
{
    $ticket = $_POST['ticket'] ?? '';
    $input = $_POST['input'] ?? '';
    if (!is_string($ticket) || !preg_match('/^[a-f0-9]{64}$/D', $ticket) || !is_string($input) ||
        strlen($input) > 90000 || ($bytes = base64_decode($input, true)) === false || strlen($bytes) > 65536)
        modernUiSecurityError(400, 'Invalid RDP request.', true);
    $path = modernUiRdpSocket($policy, $host, $ticket);
    $socket = @stream_socket_client('unix://' . $path, $errno, $error, 1);
    if (!$socket) modernUiSecurityError(410, 'Session closed or expired.', true);
    stream_set_timeout($socket, 3);
    $frame = isset($_POST['close']) ? 'C' : (isset($_POST['active']) ? 'I' : 'P') . $bytes;
    if (@fwrite($socket, $frame) !== strlen($frame) || !stream_socket_shutdown($socket, STREAM_SHUT_WR))
        modernUiSecurityError(503, 'Session unavailable.', true);
    $reply = stream_get_contents($socket, 524290);
    $complete = feof($socket);
    fclose($socket);
    if (!$complete || !$reply || $reply[0] !== 'D') {
        $messages = ['A' => 'Windows sign-in failed. Check your username, domain and password.',
            'T' => 'RDP certificate verification failed. Check the host certificate or fingerprint.',
            'E' => 'Session expired.', 'F' => 'RDP connection ended. Check the server, credentials and certificate.'];
        modernUiSecurityError(410, $messages[$reply] ?? 'Remote desktop disconnected.', true);
    }
    header('Content-Type: application/octet-stream');
    echo substr($reply, 1);
    exit;
}

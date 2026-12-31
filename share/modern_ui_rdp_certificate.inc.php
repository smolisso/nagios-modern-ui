<?php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

const MODERN_RDP_KNOWN_HOSTS = '/var/lib/nagios-modern-ui/rdp-known-hosts/known_hosts';

function modernUiRdpEndpoint(array $target): string
{
    return '[' . inet_ntop(inet_pton($target['address'])) . ']:' . $target['port'];
}

function modernUiRdpStoreReady(string $file = MODERN_RDP_KNOWN_HOSTS): bool
{
    $dir = dirname($file);
    $uid = @fileowner('/proc/self');
    clearstatcache();
    if ($uid === false || is_link($dir) || !is_dir($dir) || !is_readable($dir) ||
        !is_writable($dir) || !is_executable($dir) || fileowner($dir) !== $uid ||
        (fileperms($dir) & 0077) || is_link($file)) return false;
    return !file_exists($file) || (is_file($file) && is_readable($file) && is_writable($file)
        && fileowner($file) === $uid && !(fileperms($file) & 0077));
}

// Serialize first acceptance across operators. A different fingerprint can never
// replace an existing entry. A read-only check never creates the file.
function modernUiRdpStoredPin(array $target, ?string $accept = null, string $file = MODERN_RDP_KNOWN_HOSTS): ?string
{
    if (!modernUiRdpStoreReady($file)) throw new RuntimeException('Unsafe RDP trust store');
    if ($accept === null && !file_exists($file)) return null;
    $endpoint = modernUiRdpEndpoint($target);
    $mask = umask(0077);
    try {
        $fp = @fopen($file, $accept === null ? 'rb' : 'a+b');
    } finally {
        umask($mask);
    }
    if (!$fp) throw new RuntimeException('Cannot open RDP trust store');
    try {
        if (!flock($fp, $accept === null ? LOCK_SH : LOCK_EX) || !rewind($fp))
            throw new RuntimeException('Cannot lock RDP trust store');
        $saved = null;
        while (($line = fgets($fp, 160)) !== false) {
            if (!preg_match('/^(\[[0-9a-f:.]+\]:[0-9]{1,5}) ([a-f0-9]{64})\n$/D', $line, $match))
                throw new RuntimeException('Invalid RDP trust entry');
            if ($match[1] !== $endpoint) continue;
            if ($saved !== null) throw new RuntimeException('Duplicate RDP trust entry');
            $saved = $match[2];
        }
        if (!feof($fp)) throw new RuntimeException('Cannot read RDP trust store');
        if ($saved !== null || $accept === null) return $saved;
        $line = "$endpoint $accept\n";
        if (!preg_match('/^[0-9a-f]{64}$/D', $accept) || fwrite($fp, $line) !== strlen($line) || !fflush($fp))
            throw new RuntimeException('Cannot save RDP trust entry');
        return $accept;
    } finally {
        fclose($fp);
    }
}

// Negotiate only the X.224 connection and TLS. No CredSSP, credentials or
// session data are sent here. The peer certificate is untrusted until compared.
function modernUiRdpCertificate(array $target): array
{
    $context = stream_context_create(['ssl' => [
        'capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false
    ]]);
    $ip = $target['address'];
    $address = strpos($ip, ':') === false ? $ip : "[$ip]";
    $socket = @stream_socket_client("tcp://$address:" . $target['port'], $errno, $error, 4,
        STREAM_CLIENT_CONNECT, $context);
    if (!$socket) throw new RuntimeException('RDP server unavailable');
    try {
        stream_set_timeout($socket, 4);
        // TPKT + X.224 Connection Request + RDP_NEG_REQ (TLS | HYBRID).
        $request = hex2bin('030000130ee000000000000100080003000000');
        if (@fwrite($socket, $request) !== strlen($request)) throw new RuntimeException('RDP request failed');
        $reply = @stream_get_contents($socket, 19);
        if (strlen($reply) !== 19 || substr($reply, 0, 6) !== hex2bin('030000130ed0') ||
            $reply[11] !== "\x02" || substr($reply, 13) !== hex2bin('080002000000'))
            throw new RuntimeException('RDP NLA unavailable');
        if (@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true)
            throw new RuntimeException('RDP TLS unavailable');
        $certificate = stream_context_get_options($socket)['ssl']['peer_certificate'] ?? null;
        if (!$certificate) throw new RuntimeException('Missing RDP certificate');
        $pin = openssl_x509_fingerprint($certificate, 'sha256');
        $info = openssl_x509_parse($certificate);
        if (!$pin || !isset($info['validFrom_time_t'], $info['validTo_time_t']))
            throw new RuntimeException('Invalid RDP certificate');
        $name = $info['subject']['CN'] ?? '';
        return ['fingerprint' => $pin, 'endpoint' => modernUiRdpEndpoint($target),
            'name' => is_string($name) ? $name : '', 'expires' => gmdate('Y-m-d H:i', $info['validTo_time_t']),
            'valid' => $info['validFrom_time_t'] <= time() && $info['validTo_time_t'] >= time()];
    } finally {
        fclose($socket);
    }
}

function modernUiRdpVerify(array $target, string $action, array $fields): string
{
    if ($target['certificate_mode'] === 'ca') {
        // CA-only mode. FreeRDP performs normal verification with /cert:deny.
        if ($action === 'trust') modernUiSecurityError(403, 'Certificate enrollment is disabled.', true);
        if ($action === 'connect') return '';
        header('Content-Type: application/json');
        echo json_encode(['caOnly' => true]);
        exit;
    }
    try {
        $cert = modernUiRdpCertificate($target);
    } catch (Throwable $e) {
        modernUiSecurityError(503, 'Cannot read the RDP certificate. Check the address, port and NLA support.', true);
    }
    if (!$cert['valid']) modernUiSecurityError(403, 'The RDP certificate has expired or is not yet valid.', true);
    $pin = $cert['fingerprint'];
    $configured = $target['pin'] !== '';
    $accept = $action === 'trust';
    if ($accept && ($configured || ($fields['endpoint'] ?? null) !== $cert['endpoint'] ||
        ($fields['fingerprint'] ?? null) !== $pin))
        modernUiSecurityError(409, 'Certificate or destination changed. Reload and verify the host.', true);
    try {
        $expected = $configured ? $target['pin'] : modernUiRdpStoredPin($target, $accept ? $pin : null);
    } catch (Throwable $e) {
        modernUiSecurityError(503, 'Cannot access the RDP trust file. Ask the administrator to check it.', true);
    }
    if ($expected !== null && $expected !== $pin)
        modernUiSecurityError(409, 'The RDP certificate has changed. Connection blocked. Ask the administrator to verify the new certificate.', true);
    if ($action === 'connect') {
        if ($expected === null) modernUiSecurityError(403, 'Verify the RDP certificate before signing in.', true);
        return $expected;
    }
    header('Content-Type: application/json');
    echo json_encode(['trusted' => $expected !== null] + $cert, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

<?php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/modern_ui_sysadmin.inc.php';

function modernUiRemoteSettings(string $section): array
{
    try {
        $file = __DIR__ . '/modern-ui-config.php';
        // Check for edits even on servers with a long OPcache revalidation interval.
        // Do not force recompilation of an unchanged file on terminal polls.
        if (function_exists('opcache_invalidate')) @opcache_invalidate($file, false);
        $settings = require $file;
    } catch (Throwable $e) {
        return [];
    }
    return is_array($settings[$section] ?? null) ? $settings[$section] : [];
}

function modernUiRemoteBasePolicy(array $cgi, array $server, bool $post, array $policy): ?array
{
    if (($policy['enabled'] ?? false) !== true || ($cgi['use_authentication'] ?? '1') === '0') return null;
    unset($cgi['default_user_name']);
    $user = modernUiAuthenticatedUser($cgi, $server);
    $origin = $policy['origin'] ?? '';
    if (!is_string($origin) || !preg_match('~^https://[a-zA-Z0-9.\[\]:-]+$~D', $origin) ||
        $origin !== 'https://' . ($server['HTTP_HOST'] ?? '') ||
        ($post && ($server['HTTP_ORIGIN'] ?? '') !== $origin) ||
        $user === '' || !is_array($policy['users'] ?? null) || !in_array($user, $policy['users'], true)) return null;
    if (($server['HTTPS'] ?? '') !== 'on') {
        $peer = $server['REMOTE_ADDR'] ?? '';
        if (!filter_var($peer, FILTER_VALIDATE_IP) ||
            !is_array($policy['trusted_proxies'] ?? null) || !in_array($peer, $policy['trusted_proxies'], true) ||
            ($server['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https') return null;
    }
    $policy['user'] = $user;
    return $policy;
}

// A valid Nagios identity alone never opens either protocol, including exchanges.
function modernUiRemotePolicy(array $cgi, array $server, bool $post, array $policy): ?array
{
    $base = modernUiRemoteBasePolicy($cgi, $server, $post, $policy);
    return $base && modernAdminSession($base) ? $base : null;
}

// Match literal Nagios addresses against individual IPs or canonical CIDR networks.
// Apply the same exclusions to all destinations, even with a broad prefix.
function modernUiRemoteAddressAllowed(string $address, $entries): bool
{
    if (!is_array($entries)) return false;
    if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE)) return false;
    $ip = inet_pton($address);
    if ((strlen($ip) === 4 && ord($ip[0]) >= 224) ||
        (strlen($ip) === 16 && (ord($ip[0]) === 255 || substr($ip, 0, 12) === str_repeat(chr(0), 10) . "\xff\xff"))) return false;

    $bytes = strlen($ip);
    foreach ($entries as $entry) {
        if (!is_string($entry)) continue;
        $parts = explode('/', trim($entry), 2);
        $network = @inet_pton($parts[0]);
        if ($network === false || strlen($network) !== $bytes) continue;
        if (!isset($parts[1])) {
            if ($ip === $network) return true;
            continue;
        }
        if (!preg_match('/^(0|[1-9][0-9]{0,2})$/D', $parts[1])) continue;
        $bits = (int) $parts[1];
        if ($bits > $bytes * 8) continue;
        $mask = str_repeat(chr(255), intdiv($bits, 8));
        if ($bits % 8) $mask .= chr(255 << (8 - $bits % 8));
        // Comparing to the unmasked network rejects prefixes with host bits set.
        if (($ip & str_pad($mask, $bytes, chr(0))) === $network) return true;
    }
    return false;
}

// Bind the random session capability to the authenticated user and exact host.
// No credentials, terminal bytes or tickets are stored in the filesystem.
function modernUiRemoteSocket(string $protocol, array $policy, string $host, string $ticket): string
{
    $binding = json_encode([$policy['origin'], $policy['user'], modernAdminDigest(), $host, $ticket], JSON_THROW_ON_ERROR);
    $uid = fileowner('/proc/self');
    if ($uid === false) throw new RuntimeException('Cannot determine PHP worker identity');
    $dir = sys_get_temp_dir() . '/nagios-' . $protocol . '-' . $uid;
    if (!is_dir($dir)) @mkdir($dir, 0700);
    if (is_link($dir) || !is_dir($dir) || fileowner($dir) !== $uid ||
        (fileperms($dir) & 0077)) throw new RuntimeException('Unsafe runtime directory');
    $path = $dir . '/' . hash('sha256', $binding);
    if (strlen($path) > 107) throw new RuntimeException('Runtime path too long');
    return $path;
}

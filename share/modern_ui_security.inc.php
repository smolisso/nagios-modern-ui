<?php
// Internal helper: do not expose this file as a web endpoint.
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

// Only display preferences may be serialized into window.NagiosModernUIConfig.
function modernUiBrowserConfig(?array $settings = null): array
{
    if ($settings === null) $settings = require __DIR__ . '/modern-ui-config.php';
    return array_intersect_key($settings, array_flip(['timezone', 'language', 'live_refresh_seconds']));
}

/** Use only server-authenticated identities, never client-supplied HTTP headers. */
function modernUiAuthenticatedUser(array $cgiConfig, array $server): string
{
    $key = ($cgiConfig['use_ssl_authentication'] ?? '0') === '1'
        ? 'SSL_CLIENT_S_DN_CN' : 'REMOTE_USER';
    $user = (string) ($server[$key] ?? '');
    if ($user === '') {
        $user = (string) ($cgiConfig['default_user_name'] ?? '');
    }
    return $user;
}

function modernUiSecurityError(int $status, string $message, bool $json): void
{
    http_response_code($status);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($json ? 'application/json' : 'text/plain') . '; charset=UTF-8');
    echo $json ? json_encode(['success' => false, 'error' => $message]) : $message;
    exit;
}

/**
 * Preserve Nagios authentication settings, including SSL and default identities.
 * Object visibility and command authorization remain the responsibility of their
 * existing consumers; this gate establishes authentication only.
 */
function modernUiRequireAuthentication(bool $json = false): array
{
    global $cfg;
    $configFile = __DIR__ . '/config.inc.php';
    if (!is_readable($configFile)) {
        modernUiSecurityError(503, 'Nagios authentication configuration unavailable.', $json);
    }
    require_once $configFile;

    $cgiConfigFile = $cfg['cgi_config_file'] ?? '';
    $handle = is_string($cgiConfigFile) && $cgiConfigFile !== '' ? @fopen($cgiConfigFile, 'rb') : false;
    if ($handle === false) {
        modernUiSecurityError(503, 'Nagios authentication configuration unavailable.', $json);
    }
    $cgiConfig = [];
    while (($line = fgets($handle)) !== false) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        // Match Nagios PHP config parsing: semicolons start inline comments.
        $parts = explode('=', explode(';', $line, 2)[0], 2);
        if (count($parts) === 2) $cgiConfig[trim($parts[0])] = trim($parts[1]);
    }
    $readFailed = !feof($handle);
    fclose($handle);
    if ($readFailed) {
        modernUiSecurityError(503, 'Nagios authentication configuration unavailable.', $json);
    }

    if (($cgiConfig['use_authentication'] ?? '1') !== '0'
        && modernUiAuthenticatedUser($cgiConfig, $_SERVER) === '') {
        modernUiSecurityError(403, 'Authentication required.', $json);
    }
    return $cgiConfig;
}

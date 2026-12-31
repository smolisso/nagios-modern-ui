<?php
require_once __DIR__ . '/modern_ui_security.inc.php';
modernUiRequireAuthentication(true);
require_once __DIR__ . '/includes/utils.inc.php';
require_once __DIR__ . '/modern_ui_logs.inc.php';
require_once __DIR__ . '/modern_ui_host_url.inc.php';

require_once __DIR__ . '/modern_ui_ssh.inc.php';
require_once __DIR__ . '/modern_ui_rdp.inc.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$host = $_GET['host'] ?? '';
if (!is_string($host) || $host === '' || strlen($host) > 1024 || preg_match('/[\x00-\x1f\x7f]/', $host)) modernUiSecurityError(400, 'Invalid host.', true);
$cgi = read_cgi_config_file();
$mainFile = $cgi['main_config_file'] ?? ($cfg['main_config_file'] ?? '');
if (!is_string($mainFile) || !is_readable($mainFile)) modernUiSecurityError(503, 'Host configuration unavailable.', true);
$main = read_main_config_file($mainFile);
try {
    $access = modernUiLogAccess($cgi, $main, $_SERVER);
    // System-log access or service-only visibility must not grant host access.
    if (!($access['hosts'][$host] ?? false)) modernUiSecurityError(403, 'Host access denied.', true);
    $object = modernUiHostObject((string) ($main['object_cache_file'] ?? (__DIR__ . '/../var/objects.cache')), $host);
} catch (Throwable $error) { modernUiSecurityError(503, 'Host configuration unavailable.', true); }
// Opt-in troubleshooting from the actual web request. Never request a ticket.
$rdpCheck = ($_GET['rdp_check'] ?? '') === '1';
if ($rdpCheck || ($_GET['ssh_check'] ?? '') === '1') {
    unset($cgi['default_user_name']);
    $user = modernUiAuthenticatedUser($cgi, $_SERVER);
    $config = modernUiRemoteSettings($rdpCheck ? 'rdp' : 'ssh');
    $allowed = in_array($user, (array) ($config['users'] ?? []), true);
    $admin = in_array($user, modernUiLogList($cgi['authorized_for_system_commands'] ?? ''), true);
    if (($cgi['use_authentication'] ?? '1') === '0' || $user === '' || (!$admin && !$allowed))
        modernUiSecurityError(403, 'Remote access diagnostics denied.', true);
    $peer = $_SERVER['REMOTE_ADDR'] ?? '';
    $checks = [
        'config_readable' => !empty($config),
        'config_enabled' => ($config['enabled'] ?? false) === true,
        'user_allowed' => $allowed,
        'public_host_matches' => ($config['origin'] ?? '') === 'https://' . ($_SERVER['HTTP_HOST'] ?? ''),
        'transport_allowed' => ($_SERVER['HTTPS'] ?? '') === 'on' ||
            (filter_var($peer, FILTER_VALIDATE_IP) && in_array($peer, (array) ($config['trusted_proxies'] ?? []), true)
            && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
    ];
    $policy = modernUiRemotePolicy($cgi, $_SERVER, false, $config);
    $checks['sysadmin_mode'] = modernAdminSession(['user' => $user, 'origin' => 'https://' . ($_SERVER['HTTP_HOST'] ?? '')]) !== null;
    if ($rdpCheck) {
        $targetChecks = [];
        $target = modernUiRdpTarget($config, $object ?? [], $targetChecks);
        $checks += $targetChecks;
        $checks['access_policy'] = $policy !== null;
        $ready = $policy && $target;
    } else {
        $checks += [
            'host_enabled_in_cache' => ($object['_ssh_enabled'] ?? '') === '1',
            'address_allowed' => modernUiRemoteAddressAllowed($object['address'] ?? '', $config['allowed_addresses'] ?? []),
            'known_hosts_ready' => modernUiSshKnownHostsReady(),
            'proc_open' => function_exists('proc_open'),
            'stream_socket_client' => function_exists('stream_socket_client')
        ];
        foreach (['php', 'ssh', 'setsid', 'stty'] as $tool) $checks[$tool] = is_executable('/usr/bin/' . $tool);
        $ready = false;
        try {
            $ready = $policy && $object && modernUiPhpSshTarget($policy, $object, null);
        } catch (Throwable $e) { $checks['configuration_valid'] = false; }
    }
    $diagnostic = $rdpCheck ? ['certificate_mode' => modernUiRdpCertificateMode($config, $object ?? []),
        'remote_certificate_checked' => false] : [];
    echo json_encode($diagnostic + [
        ($rdpCheck ? 'rdp_button' : 'ssh_button') => $ready, 'failed' => array_keys(array_filter($checks, static function ($ok) { return !$ok; })),
        'https_on' => ($_SERVER['HTTPS'] ?? '') === 'on',
        'remote_addr' => $peer, 'forwarded_https' => ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
        'checks' => $checks
    ], JSON_PRETTY_PRINT);
    exit;
}
$result = ['success' => true, 'associated_url' => modernUiHostWebsite($object ?? [])];
if ($object && modernUiSshRequest($cgi, $_SERVER, $object)) $result['ssh'] = true;
if (($object['_rdp_enable'] ?? '') === '1') {
    $policy = modernUiRemotePolicy($cgi, $_SERVER, false, modernUiRemoteSettings('rdp'));
    $checks = [];
    if ($policy && modernUiRdpTarget($policy, $object, $checks)) $result['rdp'] = true;
}
echo json_encode($result);

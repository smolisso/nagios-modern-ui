<?php
// Offline checks only. No desktop processes or network connections.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../share/modern_ui_security.inc.php';
require __DIR__ . '/../share/modern_ui_host_url.inc.php';
require __DIR__ . '/../share/modern_ui_rdp.inc.php';
$count = 0;
function checkRdp(bool $ok, string $test): void
{
    global $count;
    if (!$ok) throw new RuntimeException($test);
    $count++;
}
$config = modernUiRemoteSettings('rdp');
checkRdp($config['enabled'] === false && !isset($config['password']), 'RDP disabled by default');
$server = ['REMOTE_USER' => 'alice', 'HTTP_HOST' => 'nagios.example.org', 'HTTP_ORIGIN' => $config['origin'],
    'REMOTE_ADDR' => '192.0.2.11', 'HTTP_X_FORWARDED_PROTO' => 'https'];
$config['enabled'] = true;
$config['trusted_proxies'] = ['192.0.2.12', '192.0.2.11'];
checkRdp(modernUiRemoteBasePolicy([], $server, true, $config)['user'] === 'alice', 'trusted proxy');
foreach (['HTTP_ORIGIN' => 'https://other.invalid', 'HTTP_HOST' => 'example.test', 'REMOTE_ADDR' => '192.0.2.20',
    'REMOTE_USER' => 'bob', 'HTTP_X_FORWARDED_PROTO' => 'http'] as $name => $value) {
    checkRdp(!modernUiRemoteBasePolicy([], [$name => $value] + $server, true, $config), "reject $name");
}
checkRdp(!modernUiRemoteBasePolicy(['use_authentication' => '0'], $server, true, $config), 'require Nagios authentication');
checkRdp(!modernUiRemotePolicy([], $server, true, $config), 'require Sysadmin mode even with a trusted proxy');
$cache = tempnam(sys_get_temp_dir(), 'rdp-check-');
try {
    file_put_contents($cache, "define host {\nhost_name box\naddress 192.0.2.10\n_RDP_ENABLE 1\n_rdp_port 3390\n_RDP_FINGERPRINT " . str_repeat('AB:', 31) . "AB\n}\n");
    $object = modernUiHostObject($cache, 'box');
} finally { unlink($cache); }
$checks = [];
$target = modernUiRdpTarget($config, $object, $checks);
checkRdp($object['_rdp_port'] === '3390' && $checks['host_enabled_in_cache'] && $checks['address_allowed']
    && $checks['fingerprint_valid'] && $checks['port_valid'], 'read effective host settings');
checkRdp($target === null || ($target['pin'] === str_repeat('ab', 32) && $target['port'] === 3390), 'normalize fingerprint and port');
checkRdp(modernUiRdpCertificateMode([], []) === 'first_use', 'preview defaults to first-use verification');
checkRdp(modernUiRdpCertificateMode(['trust_on_first_use' => false], []) === 'ca', 'CA-only mode');
checkRdp(modernUiRdpCertificateMode([], $object) === 'configured' && $checks['known_hosts_ready'],
    'explicit fingerprint does not require writable trust storage');
$dir = sys_get_temp_dir() . '/rdp-pins-' . bin2hex(random_bytes(6));
$file = "$dir/known_hosts";
$first = str_repeat('ac', 32);
$second = str_repeat('dc', 32);
$serverA = ['address' => '192.0.2.10', 'port' => 3389];
$serverB = ['address' => '192.0.2.10', 'port' => 3390];
checkRdp(!modernUiRdpStoreReady($file), 'missing directory');
mkdir($dir, 0700);
try {
    checkRdp(modernUiRdpStoreReady($file) && modernUiRdpStoredPin($serverA, null, $file) === null &&
        !file_exists($file), 'no writes before approval');
    checkRdp(modernUiRdpStoredPin($serverA, $first, $file) === $first &&
        (fileperms($file) & 0777) === 0600, 'first acceptance creates private file');
    checkRdp(modernUiRdpStoredPin($serverA, $second, $file) === $first &&
        modernUiRdpStoredPin($serverA, null, $file) === $first && count(file($file)) === 1,
        'cannot overwrite or duplicate prior acceptance');
    checkRdp(modernUiRdpStoredPin($serverB, null, $file) === null &&
        modernUiRdpStoredPin($serverB, $second, $file) === $second, 'port isolation');
    checkRdp(modernUiRdpEndpoint(['address' => '2001:0db8::1', 'port' => 3389]) === '[2001:db8::1]:3389',
        'canonical IPv6 endpoint');
    chmod($file, 0644);
    checkRdp(!modernUiRdpStoreReady($file), 'reject public trust file');
    chmod($file, 0600);
    chmod($dir, 0755);
    checkRdp(!modernUiRdpStoreReady($file), 'reject public directory');
    chmod($dir, 0700);
    symlink($file, "$dir/link");
    checkRdp(!modernUiRdpStoreReady("$dir/link"), 'reject symlink');
    file_put_contents($file, "bad record\n", FILE_APPEND);
    try {
        modernUiRdpStoredPin($serverA, $second, $file);
        $rejected = false;
    } catch (RuntimeException $e) { $rejected = true; }
    checkRdp($rejected, 'reject malformed trust file');
} finally {
    if (is_link("$dir/link")) unlink("$dir/link");
    if (file_exists($file)) unlink($file);
    rmdir($dir);
}
foreach (['_rdp_enable' => '0', '_rdp_port' => '65536', '_rdp_fingerprint' => 'bad', 'address' => '198.18.0.1'] as $name => $value) {
    checkRdp(!modernUiRdpTarget($config, [$name => $value] + $object, $checks), "reject $name");
}
$fields = ['login' => 'COMPANY\\alice', 'password' => 'test-only'];
$login = modernUiRdpCredentials($fields);
checkRdp($login['login'] === 'alice' && $login['domain'] === 'COMPANY', 'domain prefix');
checkRdp(modernUiRdpCredentials(['login'=>'alice@example.org'] + $fields)['domain'] === '', 'UPN');
foreach ([['login' => ''], ['password' => ''], ['password' => "test\nextra"], ['domain' => 'ambiguous'],
    ['login' => []], ['password' => []], ['login' => "name\r"], ['password' => "a\0b"]] as $override) {
    checkRdp(!modernUiRdpCredentials($override + $fields), 'require single-line credentials');
}
echo "RDP checks passed: $count\n";

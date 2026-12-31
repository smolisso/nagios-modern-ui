<?php
// Run offline with PHP CLI. No SSH process or connection is started.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../share/modern_ui_security.inc.php';
$fixture = sys_get_temp_dir() . '/ssh-check-' . bin2hex(random_bytes(6));
mkdir($fixture, 0700);
$checks = 0;
function sshCheck($ok, $label) {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
}
try {
    $source = file_get_contents(__DIR__ . '/../share/modern_ui_ssh.inc.php');
    $source = str_replace('/var/lib/nagios-modern-ui/ssh-known-hosts', "$fixture/personal", $source);
    file_put_contents("$fixture/helper.php", $source);
    copy(__DIR__ . '/../share/modern_ui_remote.inc.php', "$fixture/modern_ui_remote.inc.php");
    copy(__DIR__ . '/../share/modern_ui_sysadmin.inc.php', "$fixture/modern_ui_sysadmin.inc.php");
    require "$fixture/helper.php";
    $uiFile = "$fixture/modern-ui-config.php";
    copy(__DIR__ . '/../share/modern-ui-config.php', $uiFile);
    $config = modernUiSshSettings();
    sshCheck($config['enabled'] === false, 'default PHP template');
    $server = ['REMOTE_USER' => 'alice', 'HTTPS' => 'on', 'HTTP_HOST' => 'nagios.example.org',
               'HTTP_ORIGIN' => $config['origin']];
    sshCheck(!modernUiPhpSshPolicy([], $server, false), 'disabled by default');
    $config['enabled'] = true;
    $config['trusted_proxies'] = ['192.0.2.11'];
    file_put_contents($uiFile, '<?php return ["language" => "it"];');
    sshCheck(modernUiSshSettings() === [], 'missing SSH section disables access');
    sshCheck(!modernUiSshRequest([], $server, ['_ssh_enabled' => '1']), 'no terminal without explicit configuration');
    foreach ([null, 'invalid', false, ['enabled' => 'true'] + $config, ['users' => 'alice'] + $config] as $section) {
        file_put_contents($uiFile, '<?php return ' . var_export(['ssh' => $section], true) . ';');
        sshCheck(!modernUiPhpSshPolicy([], $server, true), 'invalid SSH configuration denied');
    }
    file_put_contents($uiFile, '<?php return ' . var_export(['ssh' => $config], true) . ';');
    sshCheck(modernUiSshSettings() === $config, 'SSH settings from modern-ui-config.php');
    sshCheck(!modernUiPhpSshPolicy([], $server, true), 'base user alone cannot connect');
    $policy = modernUiRemoteBasePolicy([], $server, true, $config);
    sshCheck($policy['user'] === 'alice', 'explicitly authorized user');
    $host = ['_ssh_enabled' => '1', 'address' => '192.0.2.10'];
    $store = MODERN_SSH_KNOWN_HOSTS;
    $dir = dirname($store);
    sshCheck(!modernUiSshKnownHostsReady(), 'missing directory');
    sshCheck(!modernUiPhpSshTarget($policy, $host, null), 'no SSH without safe storage');
    mkdir($dir, 0700);
    sshCheck(modernUiSshKnownHostsReady() && !file_exists($store), 'empty directory ready without creating a file');
    symlink("$fixture/missing", $store);
    sshCheck(!modernUiSshKnownHostsReady(), 'reject dangling symlink');
    unlink($store);
    touch($store);
    chmod($store, 0600);
    clearstatcache();
    sshCheck(modernUiSshKnownHostsReady(), 'existing private known_hosts');
    chmod($store, 0644);
    clearstatcache();
    sshCheck(!modernUiSshKnownHostsReady(), 'reject public file');
    unlink($store);
    chmod($dir, 0755);
    clearstatcache();
    sshCheck(!modernUiSshKnownHostsReady(), 'reject shared directory');
    chmod($dir, 0700);
    clearstatcache();
    sshCheck(!modernUiRemoteBasePolicy(['use_authentication' => '0'], $server, true, $config), 'disabled auth denied');
    foreach (['HTTP_HOST' => 'other.example', 'HTTP_ORIGIN' => 'null', 'REMOTE_USER' => 'bob',
              'HTTPS' => 'off'] as $name => $value) {
        sshCheck(!modernUiRemoteBasePolicy([], [$name => $value] + $server, true, $config), "invalid $name");
    }
    $proxy = ['HTTPS' => 'off', 'REMOTE_ADDR' => '192.0.2.11', 'HTTP_X_FORWARDED_PROTO' => 'https'] + $server;
    sshCheck(modernUiRemoteBasePolicy([], $proxy, true, $config) === $policy, 'trusted proxy');
    sshCheck(!modernUiRemoteBasePolicy([], ['REMOTE_ADDR' => '192.0.2.12'] + $proxy, true, $config), 'untrusted proxy');
    if (is_executable('/usr/bin/ssh') && is_executable('/usr/bin/setsid') && is_executable('/usr/bin/stty')) {
        sshCheck(modernUiPhpSshTarget($policy, $host, null) !== null && modernUiSshRequest([], $server, $host) === null && !file_exists($store), 'eligible host remains locked before elevation');
    }
    foreach (['address' => '192.0.2.20', '_ssh_enabled' => '0', '_ssh_port' => '65536'] as $name => $value) {
        sshCheck(!modernUiPhpSshTarget($policy, [$name => $value] + $host, 'ops'), "deny invalid $name");
    }
    sshCheck(!modernUiPhpSshTarget($policy, $host, 'root'), 'login outside allowed list');
    foreach (['127.0.0.1', '::1', '::ffff:127.0.0.1', '169.254.1.1', '224.0.0.1'] as $address) {
        $restricted = ['allowed_addresses' => [$address]] + $policy;
        sshCheck(!modernUiPhpSshTarget($restricted, ['address' => $address] + $host, 'ops'), 'reserved IP');
    }
    foreach ([
        ['192.0.2.10', '192.0.2.10', true],
        ['192.0.2.10', '192.0.2.11', false],
        ['192.168.100.134', '192.168.100.0/24', true],
        ['192.168.101.1', '192.168.100.0/24', false],
        ['192.168.100.127', '192.168.100.128/25', false],
        ['192.168.100.128', '192.168.100.128/25', true],
        ['192.168.100.134', '192.168.100.134/32', true],
        ['192.168.100.135', '192.168.100.134/32', false],
        ['192.168.100.134', '0.0.0.0', false],
        ['192.168.100.134', '::/0', false],
        ['fd00::1', 'fd00::/64', true],
        ['fd00::1', 'fd00:0:0:0:0:0:0:1/128', true],
        ['fd00::2', 'fd00::/127', false],
        ['fd00::2', 'fd00::/129', false],
        ['fd00::2', '0.0.0.0/0', false],
        ['127.0.0.1', '0.0.0.0/0', false],
        ['::ffff:192.0.2.10', '::/0', false],
        ['192.0.2.10', '192.0.2.10/24', false],
        ['192.0.2.10', '192.0.2.0/33', false],
        ['192.0.2.10', '192.0.2.0/', false],
        ['192.0.2.10', '192.0.2.0/24oops', false],
    ] as [$ip, $rule, $expected]) {
        sshCheck(modernUiRemoteAddressAllowed($ip, [$rule]) === $expected, "$ip against $rule");
    }
    sshCheck(modernUiRemoteAddressAllowed('198.51.100.42', $policy['allowed_addresses']), 'mixed IP and subnet list');
    echo "SSH policy checks passed: $checks\n";
} finally {
    foreach (glob("$fixture/personal/*") as $file) unlink($file);
    if (is_dir("$fixture/personal")) rmdir("$fixture/personal");
    foreach (glob("$fixture/*") as $file) unlink($file);
    rmdir($fixture);
}

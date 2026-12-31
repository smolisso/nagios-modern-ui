<?php
// One detached CLI worker per desktop. The browser never supplies a display or socket path.
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/modern_ui_rdp.inc.php';

function rdpProcess(array $args, array $env, string $input, array &$children, &$errors = null)
{
    $null = ['file', '/dev/null', 'a'];
    $process = proc_open($args, [['pipe', 'r'], $null, func_num_args() === 5 ? ['pipe', 'w'] : $null],
        $pipes, $env['HOME'], $env);
    if (!$process) throw new RuntimeException('Cannot start process');
    $children[] = $process;
    if (isset($pipes[2])) {
        $errors = $pipes[2];
        stream_set_blocking($errors, false);
    }
    $sent = fwrite($pipes[0], $input);
    fclose($pipes[0]);
    if ($sent !== strlen($input)) throw new RuntimeException('Incomplete startup data');
    return $process;
}

function rdpStop($process): void
{
    if (!is_resource($process)) return;
    if (proc_get_status($process)['running']) {
        proc_terminate($process);
        for ($i = 0; $i < 15 && proc_get_status($process)['running']; $i++) usleep(40000);
        if (proc_get_status($process)['running']) proc_terminate($process, 9);
    }
    proc_close($process);
}

function rdpDisplay(string $dir, array $tools, array &$children, bool $export, bool $import): array
{
    for ($i = 0; $i < 10; $i++) {
        $number = random_int(200, 2000);
        if (!file_exists("/tmp/.X11-unix/X$number") && !file_exists("/tmp/.X$number-lock")) break;
    }
    if ($i === 10) throw new RuntimeException('No display available');
    $env = ['HOME' => $dir, 'DISPLAY' => ':' . $number, 'XAUTHORITY' => "$dir/auth",
        'PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8', 'XDG_RUNTIME_DIR' => $dir, 'TMPDIR' => $dir];
    $auth = rdpProcess([$tools['xauth'], '-q', '-f', "$dir/auth", 'source', '-'], $env,
        "add :$number . " . bin2hex(random_bytes(16)) . "\n", $children);
    if (proc_close($auth) !== 0) throw new RuntimeException('X authority unavailable');
    // No X11 or VNC TCP listener. Only this worker connects to the private Unix socket.
    $x = rdpProcess([$tools['xvnc'], ":$number", '-auth', "$dir/auth", '-geometry', '1280x720',
        '-depth', '24', '-nolisten', 'tcp', '-rfbport', '-1', '-rfbunixpath', "$dir/vnc",
        '-rfbunixmode', '0600', '-SecurityTypes', 'None', '-localhost', 'yes', '-AcceptCutText=' . (int) $import,
        '-SendCutText=' . (int) $export, '-SendPrimary=0', '-AcceptSetDesktopSize=0', '-noreset'], $env, '', $children);
    for ($i = 0; $i < 120 && proc_get_status($x)['running']; $i++) {
        $rfb = @stream_socket_client("unix://$dir/vnc", $errno, $error, 0.1);
        if ($rfb) {
            stream_set_timeout($rfb, 2);
            return [$env, $rfb];
        }
        usleep(25000);
    }
    throw new RuntimeException('Virtual display unavailable');
}

function rdpClient(array $tools, array $env, array $target, array $credentials, array &$children, &$errors, bool $export, bool $import)
{
    $address = $target['address'];
    if (strpos($address, ':') !== false) $address = "[$address]";
    $version3 = basename($tools['xfreerdp']) === 'xfreerdp3';
    $pin = $version3 ? $target['pin'] : implode(':', str_split($target['pin'], 2));
    // FreeRDP 2 exchanges CLIPBOARD with this session's private X display only.
    $direction = $export && $import ? 'all' : ($export ? 'local' : 'remote');
    $clipboard = $version3 ? "/clipboard:direction-to:$direction,files-to:off" : '+clipboard';
    $args = ['/v:' . $address . ':' . $target['port'], '/u:' . $credentials['login'],
        '/sec:nla', '/size:1280x720', ($export || $import) ? $clipboard : '-clipboard', '-decorations', '-grab-keyboard', '-grab-mouse',
        $pin === '' ? '/cert:deny' : '/cert:fingerprint:sha256:' . $pin];
    if ($credentials['domain'] !== '') $args[] = '/d:' . $credentials['domain'];
    // Never use a shell, password argument, environment variable or password file.
    $program = $tools['xfreerdp'];
    if ($version3) {
        $args[] = '/p:' . $credentials['password'];
        return rdpProcess([$program, '/args-from:stdin'], $env, implode("\n", $args) . "\n", $children, $errors);
    }
    return rdpProcess(array_merge([$program, '/from-stdin:force'], $args), $env,
        $credentials['password'] . "\n", $children, $errors);
}

function rdpRun($server, $rfb, $client, $errors, array $config): void
{
    $started = $active = hrtime(true);
    $idle = max(1, min(3600, (int) ($config['idle_seconds'] ?? 600)));
    $max = max(1, min(28800, (int) ($config['max_seconds'] ?? 3600)));
    $failure = 'F';
    while ($peer = @stream_socket_accept($server, 20)) {
        try {
            stream_set_timeout($peer, 2);
            $frame = stream_get_contents($peer, 65538);
            if (!$frame || !feof($peer) || strlen($frame) > 65537) break;
            if ($frame === 'C') {
                @fwrite($peer, 'D');
                break;
            }
            $now = hrtime(true);
            if ($now - $active >= $idle * 1e9 || $now - $started >= $max * 1e9) {
                @fwrite($peer, 'E');
                break;
            }
            if ($frame[0] === 'I') $active = $now;
            // Do not log or forward raw client errors. They may include connection metadata.
            $log = (string) stream_get_contents($errors, 65536);
            if (preg_match('/LOGON_FAILURE|AUTHENTICATION_FAILED|ACCOUNT_LOCKED|PASSWORD_EXPIRED/i', $log)) $failure = 'A';
            if (preg_match('/certificate (verification|name mismatch|validation)|CERTIFICATE_MISMATCH|CERT_NOT_TRUSTED/i', $log)) $failure = 'T';
            if (!proc_get_status($client)['running'] || feof($rfb)) {
                @fwrite($peer, $failure);
                break;
            }
            $data = substr($frame, 1);
            if ($data !== '' && @fwrite($rfb, $data) !== strlen($data)) break;
            $read = [$rfb];
            $write = $except = null;
            $wait = $now - $active < 2e9 ? 18000 : 100000;
            $available = stream_select($read, $write, $except, 0, $wait);
            if ($available === false) break;
            $output = $available ? fread($rfb, 524288) : '';
            if ($output === false) break;
            // Bytes are ordered and never retried after a partial transmission.
            $buffer = 'D' . $output;
            if (@fwrite($peer, $buffer) !== strlen($buffer)) break;
        } finally {
            fclose($peer);
        }
    }
}

umask(0077);
$children = [];
$server = null;
$dir = null;
try {
    [$path, $target, $credentials, $expected] = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
    $config = modernUiRemoteSettings('rdp');
    if (($config['enabled'] ?? false) !== true || $expected !== hash('sha256', serialize($config))) return;
    $root = dirname($path);
    $limit = max(1, min(16, (int) ($config['max_sessions'] ?? 2)));
    for ($i = 0; $i < $limit; $i++) {
        $slot = fopen("$root/slot-$i", 'c');
        if (flock($slot, LOCK_EX | LOCK_NB)) break;
        fclose($slot);
    }
    if ($i === $limit) {
        fwrite(STDOUT, "busy\n");
        return;
    }
    $work = $root . '/d-' . bin2hex(random_bytes(12));
    if (!mkdir($work, 0700)) return;
    $dir = $work;
    $tools = modernUiRdpTools();
    $export = ($config['clipboard_export'] ?? true) === true;
    $import = ($config['clipboard_import'] ?? $export) === true;
    [$env, $rfb] = rdpDisplay($dir, $tools, $children, $export, $import);
    $client = rdpClient($tools, $env, $target, $credentials, $children, $errors, $export, $import);
    unset($credentials);
    $server = stream_socket_server('unix://' . $path);
    if (!$server) return;
    fwrite(STDOUT, "ready\n");
    fclose(STDOUT);
    rdpRun($server, $rfb, $client, $errors, $config);
} finally {
    if ($server) {
        fclose($server);
        unlink($path);
    }
    foreach (array_reverse($children) as $process) rdpStop($process);
    if ($dir) {
        $files = new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator($files, RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            if (!$entry->isLink() && $entry->isDir()) rmdir($entry->getPathname());
            else unlink($entry->getPathname());
        }
        rmdir($dir);
    }
}

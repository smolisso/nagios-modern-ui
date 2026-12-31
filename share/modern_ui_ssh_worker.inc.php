<?php
// One CLI child per open tab. Never accept commands or destinations over HTTP here.
if (PHP_SAPI !== 'cli' || realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/modern_ui_ssh.inc.php';

function sshWorkerCommand(array $target, array $policy): array
{
    $args = ['/usr/bin/setsid', '--ctty', '/usr/bin/ssh', '-F', '/dev/null', '-tt', '-e', 'none'];
    $options = [
        // OpenSSH handles the prompt on the PTY and rejects changed keys.
        'StrictHostKeyChecking=ask',
        'UserKnownHostsFile=' . MODERN_SSH_KNOWN_HOSTS,
        'GlobalKnownHostsFile=/dev/null',
        'UpdateHostKeys=no', 'IdentityAgent=none',
        'IdentitiesOnly=yes', 'ForwardAgent=no', 'ForwardX11=no', 'ClearAllForwardings=yes',
        'ConnectTimeout=12', 'ServerAliveInterval=30', 'ServerAliveCountMax=3',
        'NumberOfPasswordPrompts=2'
    ];
    $methods = [];
    if ($target['key']) {
        array_push($args, '-i', $policy['private_key']);
        $methods[] = 'publickey';
    } else {
        $options[] = 'IdentityFile=none';
        $options[] = 'PubkeyAuthentication=no';
    }
    if (!$target['key'] || ($policy['password_fallback'] ?? false) === true)
        array_push($methods, 'keyboard-interactive', 'password');
    $options[] = 'PreferredAuthentications=' . implode(',', $methods);
    foreach ($options as $option) array_push($args, '-o', $option);
    return array_merge($args, ['-p', (string) $target['port'], '-l', $target['username'], $target['address']]);
}

function sshWorkerSlot(string $dir, int $limit)
{
    for ($i = 0; $i < $limit; $i++) {
        $slot = fopen($dir . '/slot-' . $i, 'c');
        if (flock($slot, LOCK_EX | LOCK_NB)) return $slot;
        fclose($slot);
    }
    throw new RuntimeException('Session limit reached');
}

function sshWorkerResize($pty, int $rows, int $cols): void
{
    if ($rows < 1 || $rows > 500 || $cols < 1 || $cols > 1000)
        throw new RuntimeException('Invalid size');
    $stty = proc_open(['/usr/bin/stty', 'rows', (string) $rows, 'cols', (string) $cols],
        [$pty, ['file', '/dev/null', 'w'], STDERR], $pipes);
    if (!$stty || proc_close($stty) !== 0) throw new RuntimeException('Cannot resize terminal');
}

function sshWorkerRun($server, array $policy, array $target): void
{
    $started = $active = hrtime(true);
    $idle = min(3600, max(1, (int) ($policy['idle_seconds'] ?? 600)));
    $max = min(28800, max(1, (int) ($policy['max_seconds'] ?? 3600)));
    $ssh = null;
    $size = [];
    try {
        while (true) {
            $client = @stream_socket_accept($server, $ssh ? 20 : 5);
            if (!$client) break; // Browser disappeared, or the tab never connected.
            stream_set_timeout($client, 2);
            $frame = json_decode((string) fgets($client, 16384), true);
            $now = hrtime(true);
            if (!$frame || $frame['close'] || $now - $active >= $idle * 1e9 || $now - $started >= $max * 1e9) {
                fwrite($client, '{"closed":true,"output":""}' . "\n");
                break;
            }
            if (!$ssh) {
                $ssh = proc_open(sshWorkerCommand($target, $policy), [['pty'], ['pty'], ['pty']],
                    $pipes, '/', ['PATH' => '/usr/bin:/bin', 'TERM' => 'xterm-256color', 'LANG' => 'C.UTF-8']);
                if (!$ssh) throw new RuntimeException('PTY unavailable');
                $pty = $pipes[0];
                stream_set_blocking($pty, false);
            }
            if ($size !== [$frame['rows'], $frame['cols']]) {
                $size = [$frame['rows'], $frame['cols']];
                sshWorkerResize($pty, ...$size);
            }
            $input = base64_decode($frame['input'], true);
            if ($input !== '') {
                $active = $now;
                // An incomplete write must never silently discard part of a command.
                if (fwrite($pty, $input) !== strlen($input)) break;
            }
            $read = [$pty];
            $write = $except = null;
            $output = '';
            if (stream_select($read, $write, $except, 0, 30000)) {
                $output = (string) @fread($pty, 65536);
            }
            $status = $output === '' ? proc_get_status($ssh) : null;
            $closed = $status && !$status['running'];
            $reply = json_encode(['output' => base64_encode($output), 'closed' => $closed,
                'failed' => $closed && $status['exitcode'] !== 0]) . "\n";
            if (fwrite($client, $reply) !== strlen($reply) || $closed) break;
            fclose($client);
        }
    } finally {
        if ($ssh) {
            foreach ($pipes as $pipe) fclose($pipe);
            if (proc_get_status($ssh)['running']) proc_terminate($ssh, 9);
            proc_close($ssh);
        }
    }
}

umask(0077);
[$path, $target, $expectedPolicy] = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
$policy = modernUiSshSettings();
if (($policy['enabled'] ?? false) !== true || !modernUiSshKnownHostsReady() ||
    $expectedPolicy !== hash('sha256', serialize($policy))) exit(1);
$slot = sshWorkerSlot(dirname($path), min(64, (int) ($policy['max_sessions'] ?? 4)));
$server = stream_socket_server('unix://' . $path);
if (!$server) exit(1);
try {
    fwrite(STDOUT, "ready\n");
    fclose(STDOUT);
    sshWorkerRun($server, $policy, $target);
} finally {
    fclose($server);
    unlink($path);
    fclose($slot);
}

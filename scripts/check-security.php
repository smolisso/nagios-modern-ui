<?php
// Run with PHP CLI. All HTTP fixtures live in a disposable temporary directory.
if (PHP_SAPI !== 'cli') exit(1);

$source = dirname(__DIR__) . '/share';
$fixture = sys_get_temp_dir() . '/modern-ui-security-' . bin2hex(random_bytes(6));
mkdir($fixture . '/share/includes', 0700, true);
mkdir($fixture . '/share/nagiosgraph_modern', 0700, true);
mkdir($fixture . '/etc', 0700);
mkdir($fixture . '/var', 0700);
$count = 0;
function verify(bool $condition, string $label): void
{
    global $count;
    if (!$condition) throw new RuntimeException($label);
    $count++;
}
function removeFixture(string $path): void
{
    foreach (new FilesystemIterator($path) as $entry) {
        if ($entry->isDir() && !$entry->isLink()) removeFixture($entry->getPathname());
        else unlink($entry->getPathname());
    }
    rmdir($path);
}
foreach (glob($source . '/*.php') as $file) copy($file, $fixture . '/share/' . basename($file));
foreach (glob($source . '/nagiosgraph_modern/*.php') as $file) copy($file, $fixture . '/share/nagiosgraph_modern/' . basename($file));
$nativeUtils = getenv('NAGIOS_TEST_UTILS');
if ($nativeUtils) {
    copy($nativeUtils, $fixture . '/share/includes/utils.inc.php');
} else {
    // Minimal Nagios API fixture; optionally test with the real upstream utility.
    file_put_contents($fixture . '/share/includes/utils.inc.php', '<?php
require_once __DIR__ . "/../config.inc.php";
function read_cgi_config_file() { global $cfg; return parse_ini_file($cfg["cgi_config_file"], false, INI_SCANNER_RAW); }
function read_main_config_file($file) { return parse_ini_file($file, false, INI_SCANNER_RAW); }
');
}
file_put_contents($fixture . '/share/config.inc.php', '<?php $cfg = ' . var_export([
    'cgi_config_file' => $fixture . '/etc/cgi.cfg',
    'main_config_file' => $fixture . '/etc/nagios.cfg',
    'cgi_base_url' => '/nagios/cgi-bin', 'theme' => 'dark',
], true) . ';');
file_put_contents($fixture . '/etc/nagios.cfg', 'status_file=' . $fixture . '/var/status.dat' . "\n");
file_put_contents($fixture . '/var/status.dat', "programstatus {\nenable_notifications=1\nactive_service_checks_enabled=1\nactive_host_checks_enabled=1\npassive_service_checks_enabled=1\npassive_host_checks_enabled=1\nenable_event_handlers=1\n}\nhoststatus {\nhost_name=fixture-host\ncurrent_state=0\nhas_been_checked=1\nplugin_output=Host UP\n}\nservicestatus {\nhost_name=fixture-host\nservice_description=HTTP\ncurrent_state=1\nhas_been_checked=1\nplugin_output=Fixture warning\n}\n");
file_put_contents($fixture . '/var/objects.cache', "define host {\nhost_name fixture-host\nalias Fixture host\naddress 192.0.2.1\n}\ndefine service {\nhost_name fixture-host\nservice_description HTTP\n}\ndefine hostgroup {\nhostgroup_name fixture-group\nalias Fixture group\nmembers fixture-host\n}\n");
// Test identity is server-side fixture state, never an HTTP request parameter.
file_put_contents($fixture . '/router.php', '<?php
$identity = json_decode(file_get_contents(__DIR__ . "/identity.json"), true);
foreach ($identity as $key => $value) $_SERVER[$key] = $value;
return false;
');
file_put_contents($fixture . '/identity.json', '{}');
$cgiBase = 'main_config_file=' . $fixture . "/etc/nagios.cfg\n";
file_put_contents($fixture . '/etc/cgi.cfg', $cgiBase . "use_authentication=1\n");
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) throw new RuntimeException($error);
$address = stream_socket_get_name($socket, false);
fclose($socket);
$log = $fixture . '/server.log';
$process = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-S', $address, '-t', $fixture . '/share', $fixture . '/router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
if (!is_resource($process)) throw new RuntimeException('Cannot start PHP HTTP fixture.');
fclose($pipes[0]);
function request(string $path, string $method = 'GET', array $headers = []): array
{
    global $address;
    $context = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true,
        'timeout' => 5, 'header' => implode("\r\n", $headers)]]);
    $body = file_get_contents('http://' . $address . '/' . $path, false, $context);
    preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? '', $match);
    return [(int) ($match[1] ?? 0), $body, $http_response_header ?? []];
}
try {
    $ready = false;
    for ($i = 0; $i < 50; $i++) {
        $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($probe !== false) { fclose($probe); $ready = true; break; }
        usleep(100000);
    }
    verify($ready, 'HTTP fixture starts');
    $pages = ['index.php', 'side.php', 'live.php', 'problems.php',
        'nagiosgraph_modern/show.php'];
    $apis = ['event_log.php', 'modern_ui_logs.php', 'modern_ui_status.php', 'modern_ui_host_url.php', 'modern_ui_update.php', 'nagiosgraph_modern/data.php'];
    foreach (array_merge($pages, $apis) as $page) {
        [$status, $body] = request($page);
        verify($status === 403, $page . ' rejects anonymous requests before doing work');
        if ($page !== 'event_log.php' && in_array($page, $apis, true)) verify(json_decode($body, true)['success'] === false, $page . ' returns JSON denial');
    }
    [$status] = request('live.php', 'GET', ['X-Remote-User: admin', 'Remote-User: admin', 'X-Forwarded-User: admin', 'Authorization: Basic ' . base64_encode('admin:fake')]);
    verify($status === 403, 'Untrusted identity headers cannot authenticate');
    verify(request('modern_ui_update.php?action=install', 'POST')[0] === 403, 'Anonymous updater POST denied');
    $internal = ['modern_ui_logs.inc.php', 'modern_ui_host_url.inc.php', 'modern_ui_security.inc.php', 'modern_ui_graphs.inc.php', 'modern_ui_live_widgets.inc.php',
        'modern_ui_updater.inc.php', 'modern-ui-config.php', 'nagiosgraph_modern/config.example.php'];
    copy($fixture . '/share/nagiosgraph_modern/config.example.php', $fixture . '/share/nagiosgraph_modern/config.php');
    $internal[] = 'nagiosgraph_modern/config.php';
    foreach (array_merge($internal, ['live_trend_snapshot.php']) as $file) {
        foreach (['GET', 'POST', 'HEAD'] as $method) {
            [$status, $body] = request($file, $method);
            verify($status === 404 && $body === '', $file . ' denies direct ' . $method);
        }
    }
    verify(!file_exists($fixture . '/share/live_trend_snapshot.json'), 'Web requests cannot create snapshots');
    file_put_contents($fixture . '/identity.json', '{"REMOTE_USER":"admin"}');
    foreach ($pages as $page) {
        [$status, $body] = request($page);
        verify($status === 200 && strpos($body, '<html') !== false, $page . ' still renders for authenticated users');
    }
    foreach (['live.php', 'problems.php'] as $page) {
        [$status, $body] = request($page);
        $hostUrl = '/nagios/cgi-bin/extinfo.cgi?type=1&amp;host=fixture-host';
        verify($status === 200 && strpos($body, 'href="' . $hostUrl . '"') !== false, $page . ' links host names to native Host Information');
        verify(strpos($body, 'data-card-url="' . $hostUrl . '"') !== false, $page . ' opens native Host Information from host cards');
    }
    // Live filtering is present in server HTML, even before JavaScript initializes.
    $originalStatus = file_get_contents($fixture . '/var/status.dat');
    $mixedStatus = $originalStatus;
    foreach (['ack' => "problem_has_been_acknowledged=1", 'maintenance' => "scheduled_downtime_depth=2"] as $name => $flag) {
        $mixedStatus .= "hoststatus {\nhost_name=$name\ncurrent_state=1\nhas_been_checked=1\n$flag\n}\nservicestatus {\nhost_name=$name\nservice_description=HTTP\ncurrent_state=2\nhas_been_checked=1\n}\n";
    }
    $mixedStatus .= "servicestatus {\nhost_name=fixture-host\nservice_description=Acknowledged\ncurrent_state=2\nhas_been_checked=1\nproblem_has_been_acknowledged=1\n}\n";
    $mixedStatus .= "servicestatus {\nhost_name=fixture-host\nservice_description=Maintenance\ncurrent_state=1\nhas_been_checked=1\nscheduled_downtime_depth=1\n}\n";
    file_put_contents($fixture . '/var/status.dat', $mixedStatus);
    [$status, $live] = request('live.php');
    verify($status === 200, 'Live mixed handling fixture renders');
    verify(substr_count($live, 'class="incident-host-services"') === 3 &&
        substr_count($live, 'class="incident-host-services" href="/nagios/cgi-bin/status.cgi?host=fixture-host"') === 1,
        'Live links each incident group to all services for its host exactly once');
    verify(substr_count($live, 'data-unhandled="false" hidden') === 6 && substr_count($live, 'data-unhandled="true"') === 1, 'Live hides own and inherited ACK/downtime problems by default');
    verify(preg_match('/data-incident-count[^>]*>1 host · 1 problem</', $live) === 1, 'Live initial counts match visible unhandled incidents');
    verify(strpos($live, 'Include handled · 6') !== false && strpos($live, '>host maintenance</span>') !== false, 'Live offers handled toggle and parent maintenance reason');
    // All-handled state must remain understandable and keep the hidden rows available.
    file_put_contents($fixture . '/var/status.dat', str_replace('plugin_output=Fixture warning', "problem_has_been_acknowledged=1\nplugin_output=Fixture warning", $originalStatus));
    [$status, $allHandled] = request('live.php');
    verify(strpos($allHandled, 'No unhandled incidents. Include handled') !== false && strpos($allHandled, 'data-unhandled="false" hidden') !== false, 'All-handled Live retains incidents behind an explicit empty state');
    file_put_contents($fixture . '/var/status.dat', $originalStatus);
    foreach (['hostgroups.php', 'hostgroups_summary.php'] as $retired) {
        verify(!is_file($source . '/' . $retired) && request($retired)[0] === 404, $retired . ' is retired');
    }
    [$status, $sidebar] = request('side.php');
    preg_match('/<button[^>]*title="Host Groups"[^>]*>.*?<\/ul>/s', $sidebar, $groupMenu);
    $menu = $groupMenu[0] ?? '';
    verify(substr_count($menu, '<a ') === 3 && strpos($menu, '>Overview<') !== false && strpos($menu, '>Summary<') !== false && strpos($menu, 'navbadge') === false, 'Host Groups menu contains only Overview, Summary and Grid');
    verify(strpos($menu, 'Modern View') === false && strpos($menu, 'Modern Summary') === false && strpos($menu, 'Classic Overview') === false && strpos($menu, 'Classic Summary') === false, 'Retired Host Group menu labels removed');
    preg_match('/<li class="navgroup navgroup-problems">.*?<\/ul>/s', $sidebar, $problemMenu);
    $problemLinks = $problemMenu[0] ?? '';
    verify(substr_count($problemLinks, '<a ') === 2 && substr_count($problemLinks, '>All problems<') === 2 && strpos($problemLinks, '>Unhandled<') === false, 'Problems menu has one entry for services and hosts');
    verify(strpos($problemLinks, 'servicestatustypes=28&amp;serviceprops=10&amp;hostprops=10') !== false && strpos($problemLinks, 'hoststatustypes=12&amp;hostprops=10') !== false, 'Both problem menu entries default to unacknowledged results outside own/parent maintenance');
    [$code, $body] = request('modern_ui_status.php');
    $program = json_decode($body, true);
    verify($code === 200 && array_key_exists('program_start', $program) && $program['program_start'] === null, 'Missing start time leaves program status available');
    verify($program['last_check'] === null && $program['checks_per_minute'] === null, 'Missing checks are not reported as zero');
    $stats = "cached_host_check_stats=99,99,99\n";
    foreach (['host', 'service'] as $type) {
        foreach (['active_scheduled', 'active_ondemand', 'passive'] as $kind) {
            $stats .= "{$kind}_{$type}_check_stats=2,10,30\n";
        }
    }
    $withChecks = str_replace(['programstatus {', 'hoststatus {', 'servicestatus {'],
        ["programstatus {\n" . $stats, "hoststatus {\nlast_check=1700000010", "servicestatus {\nlast_check=1700000020"], $originalStatus);
    file_put_contents($fixture . '/var/status.dat', $withChecks . "hoststatus {\nlast_check=9999999999\n}\n");
    $program = json_decode(request('modern_ui_status.php')[1], true);
    verify($program['last_check'] === 1700000020 && $program['checks_per_minute'] === 12, 'Latest valid check and one-minute totals without cache');
    file_put_contents($fixture . '/var/status.dat', str_replace('=2,10,30', '=0,10,30', $withChecks));
    verify(json_decode(request('modern_ui_status.php')[1], true)['checks_per_minute'] === 0, 'Zero checks is a valid rate');
    foreach ([1700000000, 0, 'invalid', time() + 3600] as $start) {
        file_put_contents($fixture . '/var/status.dat', str_replace('programstatus {', "programstatus {\nprogram_start=$start", $originalStatus));
        $program = json_decode(request('modern_ui_status.php')[1], true);
        verify($program['program_start'] === ($start === 1700000000 ? $start : null)
            && is_int($program['server_time']) && $program['flags']['enable_notifications'] === true, 'Validate program start and retain monitoring flags');
    }
    file_put_contents($fixture . '/var/status.dat', $originalStatus);
    verify(request('modern_ui_host_url.php?host=fixture-host')[0] === 403, 'Authentication alone does not grant host URL access');
    verify(request('modern_ui_host_url.php?host[]=fixture-host')[0] === 400, 'Host URL rejects non-scalar host input');
    $originalObjects = file_get_contents($fixture . '/var/objects.cache');
    file_put_contents($fixture . '/var/objects.cache', "define contact {\ncontact_name admin\n}\ndefine host {\nhost_name fixture-host\ncontacts admin\naction_url https://graphs.example/fixture-host\n_associated_url https://192.0.2.1:8007/\n}\ndefine host {\nhost_name private\n_associated_url https://private.example/\n}\ndefine host {\nhost_name no-url\ncontacts admin\naction_url https://graphs.example/no-url\n}\n");
    [$status, $body, $headers] = request('modern_ui_host_url.php?host=fixture-host');
    verify($status === 200 && json_decode($body, true) === ['success' => true, 'associated_url' => 'https://192.0.2.1:8007/'], 'Authorized host URL returns only the custom website URL');
    verify(stripos(implode("\n", $headers), 'Cache-Control: no-store') !== false, 'Host URL response is not cached');
    verify(request('modern_ui_host_url.php?host=private')[0] === 403, 'Other host URLs remain private');
    [$status, $body] = request('modern_ui_host_url.php?host=no-url');
    verify($status === 200 && json_decode($body, true)['associated_url'] === null, 'Absent website variable does not reuse graph action');
    file_put_contents($fixture . '/etc/cgi.cfg', $cgiBase . "use_authentication=1\nauthorized_for_system_information=admin\nauthorized_for_all_services=admin\n");
    verify(request('modern_ui_host_url.php?host=private')[0] === 403, 'System and service privileges cannot disclose a host website');
    file_put_contents($fixture . '/var/objects.cache', $originalObjects);
    file_put_contents($fixture . '/etc/cgi.cfg', $cgiBase . "use_authentication=1\n");
    [$status, $body] = request('modern_ui_update.php?action=install', 'POST');
    verify($status === 403 && strpos($body, 'Only users authorized') !== false, 'Authenticated non-admin cannot install');
    file_put_contents($fixture . '/etc/cgi.cfg', $cgiBase . "use_authentication=1\nauthorized_for_system_commands=admin\n");
    [$status, $body] = request('modern_ui_update.php?action=install', 'POST');
    verify($status === 403 && strpos($body, 'Update session expired') !== false, 'Admin cannot install without CSRF token');
    // Optional before/after comparison in the same fixture and PHP runtime.
    $baseline = getenv('NAGIOS_TEST_BASELINE');
    if ($baseline) {
        foreach (array_merge($pages, ['modern_ui_status.php']) as $page) {
            $file = explode('?', $page, 2)[0];
            $target = $fixture . '/share/' . $file;
            $patched = file_get_contents($target);
            [$newStatus, $newBody] = request($page);
            try {
                copy($baseline . '/' . $file, $target);
                [$oldStatus, $oldBody] = request($page);
                verify($newStatus === $oldStatus && $newBody === $oldBody, $page . ' output identical to baseline');
            } finally {
                file_put_contents($target, $patched);
            }
        }
    }
    mkdir($fixture . '/rrd/fixture-host', 0700, true);
    file_put_contents($fixture . '/rrd/fixture-host/HTTP___time.rrd', 'listing fixture only');
    file_put_contents($fixture . '/share/nagiosgraph_modern/config.php', '<?php return ' . var_export([
        'backend' => 'nagiosgraph', 'rrd_root' => $fixture . '/rrd',
        'status_file' => $fixture . '/var/status.dat',
    ], true) . ';');
    [$status, $body] = request('nagiosgraph_modern/data.php?list=hosts');
    verify($status === 200 && json_decode($body, true)['hosts'] === ['fixture-host'], 'Authenticated graph host listing preserved');
    [$status, $body] = request('nagiosgraph_modern/data.php?list=services&host=fixture-host');
    verify($status === 200 && json_decode($body, true)['services'] === ['HTTP'], 'Authenticated graph service listing preserved');
    file_put_contents($fixture . '/identity.json', '{}');
    file_put_contents($fixture . '/etc/cgi.cfg', $cgiBase . "use_authentication=0\n");
    verify(request('modern_ui_status.php')[0] === 200, 'Explicit authentication-disabled setting preserved');
    file_put_contents($fixture . '/etc/cgi.cfg', $cgiBase . "use_authentication=1\ndefault_user_name=viewer\n");
    verify(request('modern_ui_status.php')[0] === 200, 'Configured default user preserved');
    file_put_contents($fixture . '/etc/cgi.cfg', $cgiBase . "use_authentication=1\nuse_ssl_authentication=1\n");
    file_put_contents($fixture . '/identity.json', '{"REMOTE_USER":"admin"}');
    verify(request('modern_ui_status.php')[0] === 403, 'SSL authentication does not accept REMOTE_USER');
    file_put_contents($fixture . '/identity.json', '{"SSL_CLIENT_S_DN_CN":"viewer"}');
    verify(request('modern_ui_status.php')[0] === 200, 'Server-verified SSL identity accepted');
    unlink($fixture . '/etc/cgi.cfg');
    verify(request('modern_ui_status.php')[0] === 503, 'Unreadable CGI configuration fails closed');
    unlink($fixture . '/share/config.inc.php');
    verify(request('live.php')[0] === 503, 'Missing Nagios PHP configuration fails closed');
    // Test the cron path with only its installation-specific input path replaced.
    $cron = str_replace("'/usr/local/nagios/var/status.dat'", var_export($fixture . '/var/status.dat', true), file_get_contents($source . '/live_trend_snapshot.php'));
    file_put_contents($fixture . '/share/live_trend_snapshot.php', $cron);
    $command = proc_open([PHP_BINARY, $fixture . '/share/live_trend_snapshot.php'], [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $cronPipes);
    fclose($cronPipes[0]);
    verify(proc_close($command) === 0 && file_exists($fixture . '/share/live_trend_snapshot.json'), 'CLI snapshot generation still works');
    echo "Security checks passed: {$count}\n";
} catch (Throwable $error) {
    fwrite(STDERR, file_get_contents($log));
    throw $error;
} finally {
    proc_terminate($process);
    proc_close($process);
    removeFixture($fixture);
}

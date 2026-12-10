<?php
require_once __DIR__ . '/modern_ui_security.inc.php';
modernUiRequireAuthentication(true);
require_once __DIR__ . '/includes/utils.inc.php';
require_once __DIR__ . '/modern_ui_logs.inc.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function logsReply(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    exit;
}
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') logsReply(405, ['success' => false, 'error' => 'Only read-only requests are supported.']);
    $cgi = read_cgi_config_file();
    $mainFile = $cgi['main_config_file'] ?? ($cfg['main_config_file'] ?? '');
    if (!is_string($mainFile) || !is_readable($mainFile)) throw new RuntimeException('Nagios log configuration is unavailable.');
    $main = read_main_config_file($mainFile);
    $access = modernUiLogAccess($cgi, $main, $_SERVER);
    if (!$access['system'] && !in_array(true, $access['hosts'], true) && !array_filter($access['services'], function ($values) { return in_array(true, $values, true); })) logsReply(403, ['success' => false, 'error' => 'You are not authorized to view logs or alert history.']);
    $string = function (string $key, int $max = 512): string {
        $value = $_GET[$key] ?? '';
        if (!is_string($value) || strlen($value) > $max || preg_match('//u', $value) !== 1) throw new InvalidArgumentException('Invalid filter: ' . $key);
        return trim($value);
    };
    if ($string('action') === 'options') {
        $selectedHost = $string('host'); $hosts = []; $services = [];
        foreach ($access['hosts'] as $name => $allowed) if ($allowed || $access['system']) $hosts[$name] = true;
        foreach ($access['services'] as $host => $names) foreach ($names as $name => $allowed) if (($allowed || $access['system']) && ($selectedHost === '' || $selectedHost === $host)) { $services[$name] = true; $hosts[$host] = true; }
        $hosts = array_keys($hosts); $services = array_keys($services); natcasesort($hosts); natcasesort($services);
        logsReply(200, ['success' => true, 'hosts' => array_values($hosts), 'services' => array_values($services), 'system' => $access['system']]);
    }
    $from = filter_var($string('from', 20), FILTER_VALIDATE_INT); $to = filter_var($string('to', 20), FILTER_VALIDATE_INT);
    if ($from === false || $to === false || $from < 0 || $to < $from || $to - $from > 31 * 86400) throw new InvalidArgumentException('Choose a valid interval of 31 days or less.');
    $types = $string('types', 200); $types = $types === '' ? [] : explode(',', $types);
    if (array_diff($types, ['alerts','notifications','downtime','commands','handlers','passive','states','flapping','system','other'])) throw new InvalidArgumentException('Invalid event type.');
    sort($types); $state = $string('state', 20);
    if (!in_array($state, ['', 'problems', 'recovery', 'CRITICAL', 'WARNING', 'UNKNOWN', 'DOWN', 'UNREACHABLE', 'OK', 'UP'], true)) throw new InvalidArgumentException('Invalid event state filter.');
    $stateType = $string('stateType', 10);
    if (!in_array($stateType, ['', 'HARD', 'SOFT'], true)) throw new InvalidArgumentException('Invalid state type.');
    $hour = $string('hour', 2); $weekday = $string('weekday', 1);
    if (($hour !== '' && (!ctype_digit($hour) || (int) $hour > 23)) || ($weekday !== '' && (!ctype_digit($weekday) || (int) $weekday > 6))) throw new InvalidArgumentException('Invalid time distribution filter.');
    $timezone = $string('timezone', 100) ?: 'UTC';
    try { new DateTimeZone($timezone); } catch (Throwable $error) { throw new InvalidArgumentException('Invalid timezone.'); }
    $action = $string('action');
    if (!in_array($action, ['', 'analytics'], true)) throw new InvalidArgumentException('Invalid action.');
    $limit = $string('limit', 3); $limit = $limit === '' ? 100 : filter_var($limit, FILTER_VALIDATE_INT);
    if ($limit === false || $limit < 1 || $limit > 100) throw new InvalidArgumentException('Invalid page size.');
    $query = ['from' => $from, 'to' => $to, 'host' => $string('host'), 'service' => $string('service'), 'q' => $string('q', 1000), 'types' => $types, 'state' => $state, 'stateType' => $stateType, 'hour' => $hour, 'weekday' => $weekday, 'timezone' => $timezone, '_access' => $access];
    if ($action === 'analytics') {
        $query['_timezone'] = $timezone; $query['_mode'] = 'analytics';
        $result = modernUiSearchLogs($main, $query, $string('cursor', 4096), 2000);
        $result['analytics'] = modernUiLogAnalytics($result['items'], $timezone); unset($result['items']);
        logsReply(200, ['success' => true] + $result);
    }
    logsReply(200, ['success' => true] + modernUiSearchLogs($main, $query, $string('cursor', 4096), $limit));
} catch (InvalidArgumentException $error) {
    logsReply(422, ['success' => false, 'error' => $error->getMessage()]);
} catch (Throwable $error) {
    logsReply(503, ['success' => false, 'error' => $error instanceof RuntimeException ? $error->getMessage() : 'Log search is unavailable.']);
}

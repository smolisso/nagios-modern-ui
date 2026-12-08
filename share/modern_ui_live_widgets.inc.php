<?php
// Internal helper: do not expose this file as a web endpoint.
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}


/** Services inherit handling from their parent host without changing object state. */
function modernUiLiveIncidentHandling(array $row, array $host = []): array
{
    $flags = [
        'acknowledged' => (int) ($row['problem_has_been_acknowledged'] ?? 0) > 0,
        'downtime' => (int) ($row['scheduled_downtime_depth'] ?? 0) > 0,
        'host_acknowledged' => (int) ($host['problem_has_been_acknowledged'] ?? 0) > 0,
        'host_downtime' => (int) ($host['scheduled_downtime_depth'] ?? 0) > 0,
    ];
    $flags['unhandled'] = !in_array(true, $flags, true);
    return $flags;
}

/** Preserve severity/recency order while collecting complete host groups. */
function modernUiGroupLiveIncidents(array $incidents): array
{
    $groups = [];
    foreach ($incidents as $incident) {
        $host = $incident['host_name'];
        $key = 'host:' . $host;
        if (!isset($groups[$key])) $groups[$key] = ['host_name' => $host, 'incidents' => []];
        $groups[$key]['incidents'][] = $incident;
    }
    return array_values($groups);
}

/** Aggregate the full snapshot, independently of the truncated incident lists. */
function modernUiLiveWidgetData(array $hosts, array $services, array $incidents, int $now): array
{
    $health = [];
    $rank = ['ok' => 0, 'pending' => 1, 'unknown' => 2, 'warning' => 3, 'critical' => 4, 'unreachable' => 5, 'down' => 6];
    foreach ($hosts as $host) {
        $name = (string) ($host['host_name'] ?? '');
        if ($name === '') continue;
        $state = (int) ($host['current_state'] ?? -1);
        $key = isset($host['has_been_checked']) && (int) $host['has_been_checked'] === 0
            ? 'pending' : ([0 => 'ok', 1 => 'down', 2 => 'unreachable'][$state] ?? 'pending');
        $health[$name] = ['name' => $name, 'state' => $key, 'host_state' => $key, 'problems' => 0, 'services' => []];
    }
    foreach ($services as $service) {
        $name = (string) ($service['host_name'] ?? '');
        if ($name === '') continue;
        if (!isset($health[$name])) $health[$name] = ['name' => $name, 'state' => 'pending', 'host_state' => 'pending', 'problems' => 0, 'services' => []];
        $state = (int) ($service['current_state'] ?? -1);
        $key = isset($service['has_been_checked']) && (int) $service['has_been_checked'] === 0
            ? 'pending' : ([0 => 'ok', 1 => 'warning', 2 => 'critical', 3 => 'unknown'][$state] ?? 'pending');
        if (in_array($key, ['warning', 'critical', 'unknown'], true)) $health[$name]['problems']++;
        if ($key !== 'ok') $health[$name]['services'][] = ['name' => (string) ($service['service_description'] ?? 'Unnamed service'), 'state' => $key];
        if ($rank[$key] > $rank[$health[$name]['state']]) $health[$name]['state'] = $key;
    }
    ksort($health, SORT_NATURAL | SORT_FLAG_CASE);
    $counts = array_fill_keys(array_keys($rank), 0);
    foreach ($health as $host) $counts[$host['state']]++;

    $handled = 0;
    $ages = [0, 0, 0, 0];
    $unknownAge = 0;
    foreach ($incidents as $incident) {
        if (!empty($incident['acknowledged']) || !empty($incident['downtime'])
            || !empty($incident['host_acknowledged']) || !empty($incident['host_downtime'])) $handled++;
        $changed = (int) ($incident['last_state_change'] ?? 0);
        if ($changed <= 0 || $changed > $now) { $unknownAge++; continue; }
        $age = $now - $changed;
        $bucket = $age < 3600 ? 0 : ($age < 86400 ? 1 : ($age < 604800 ? 2 : 3));
        $ages[$bucket]++;
    }
    return ['hosts' => array_values($health), 'counts' => $counts, 'handled' => $handled,
        'total' => count($incidents), 'ages' => $ages, 'unknownAge' => $unknownAge];
}

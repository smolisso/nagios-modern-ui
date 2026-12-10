<?php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

function modernUiLogList(string $value): array {
    return array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
}

/** Same system-information entitlement as showlog.cgi, including contact groups. */
function modernUiLogsAuthorized(array $cgi, array $main, array $server): bool {
    if (($cgi['use_authentication'] ?? '1') === '0') return true;
    $user = modernUiAuthenticatedUser($cgi, $server);
    if ($user === '') return false;
    $allowed = modernUiLogList((string) ($cgi['authorized_for_system_information'] ?? ''));
    if (in_array('*', $allowed, true) || in_array($user, $allowed, true)) return true;
    $allowedGroups = modernUiLogList((string) ($cgi['authorized_contactgroup_for_system_information'] ?? ''));
    if (!$allowedGroups) return false;
    $cache = (string) ($main['object_cache_file'] ?? (__DIR__ . '/../var/objects.cache'));
    $handle = @fopen($cache, 'rb');
    if (!$handle) return false;
    $type = ''; $object = []; $groups = []; $contactExists = false;
    while (($line = fgets($handle)) !== false) {
        $line = trim($line);
        if (preg_match('/^define\s+(contact|contactgroup)\s*\{$/', $line, $match)) { $type = $match[1]; $object = []; continue; }
        if ($line === '}') {
            if ($type === 'contact' && ($object['contact_name'] ?? '') === $user) $contactExists = true;
            if ($type === 'contactgroup' && isset($object['contactgroup_name'])) $groups[$object['contactgroup_name']] = $object;
            $type = ''; continue;
        }
        if ($type && preg_match('/^(\w+)\s+(.+)$/', $line, $match)) $object[$match[1]] = trim($match[2]);
    }
    $readOK = feof($handle); fclose($handle);
    if (!$readOK || !$contactExists) return false;
    // objects.cache normally has expanded members. Resolve nested groups too.
    $member = function (string $name, array $seen = []) use (&$member, $groups, $user): bool {
        if (isset($seen[$name]) || !isset($groups[$name])) return false;
        $seen[$name] = true;
        if (in_array($user, modernUiLogList((string) ($groups[$name]['members'] ?? '')), true)) return true;
        foreach (modernUiLogList((string) ($groups[$name]['contactgroup_members'] ?? '')) as $child) if ($member($child, $seen)) return true;
        return false;
    };
    foreach ($allowedGroups as $group) if ($member($group)) return true;
    return false;
}

/** Resolve native host/service contacts and escalated contacts from expanded objects.cache. */
function modernUiLogAccess(array $cgi, array $main, array $server): array {
    $system = modernUiLogsAuthorized($cgi, $main, $server);
    $user = modernUiAuthenticatedUser($cgi, $server);
    $objects = []; $object = []; $type = '';
    $handle = @fopen((string) ($main['object_cache_file'] ?? (__DIR__ . '/../var/objects.cache')), 'rb');
    if (!$handle) {
        if ($system) return ['system' => true, 'hosts' => [], 'services' => []];
        throw new RuntimeException('Object permissions are unavailable.');
    }
    while (($line = fgets($handle)) !== false) {
        $line = trim($line);
        if (preg_match('/^define\s+(\w+)\s*\{$/', $line, $m)) { $type = $m[1]; $object = []; }
        elseif ($line === '}') { if ($type) $objects[$type][] = $object; $type = ''; }
        elseif ($type && preg_match('/^(\w+)\s+(.+)$/', $line, $m)) $object[$m[1]] = trim($m[2]);
    }
    $ok = feof($handle); fclose($handle);
    if (!$ok) throw new RuntimeException('Object permissions are unavailable.');
    $contacts = []; foreach ($objects['contact'] ?? [] as $c) $contacts[$c['contact_name'] ?? ''] = true;
    $groups = []; foreach ($objects['contactgroup'] ?? [] as $g) $groups[$g['contactgroup_name'] ?? ''] = $g;
    $member = function (string $name, array $seen = []) use (&$member, $groups, $contacts, $user): bool {
        if (!isset($contacts[$user]) || isset($seen[$name]) || !isset($groups[$name])) return false;
        $seen[$name] = true;
        if (in_array($user, modernUiLogList($groups[$name]['members'] ?? ''), true)) return true;
        foreach (modernUiLogList($groups[$name]['contactgroup_members'] ?? '') as $child) if ($member($child, $seen)) return true;
        return false;
    };
    $entitled = function (string $key) use ($cgi, $user, $member): bool {
        if (($cgi['use_authentication'] ?? '1') === '0') return true;
        if ($user === '') return false;
        $names = modernUiLogList($cgi['authorized_for_' . $key] ?? '');
        if (in_array('*', $names, true) || in_array($user, $names, true)) return true;
        foreach (modernUiLogList($cgi['authorized_contactgroup_for_' . $key] ?? '') as $group) if ($member($group)) return true;
        return false;
    };
    $contact = function (array $object) use ($contacts, $user, $member): bool {
        if (!isset($contacts[$user])) return false;
        if (in_array($user, modernUiLogList($object['contacts'] ?? ''), true)) return true;
        foreach (modernUiLogList($object['contact_groups'] ?? '') as $group) if ($member($group)) return true;
        return false;
    };
    $allHosts = $entitled('all_hosts'); $allServices = $entitled('all_services');
    $hosts = []; $services = [];
    foreach ($objects['host'] ?? [] as $h) if (isset($h['host_name'])) $hosts[$h['host_name']] = $allHosts || $contact($h);
    foreach ($objects['hostescalation'] ?? [] as $e) if ($contact($e)) foreach (modernUiLogList($e['host_name'] ?? '') as $h) if (isset($hosts[$h])) $hosts[$h] = true;
    foreach ($objects['service'] ?? [] as $v) {
        $h = $v['host_name'] ?? ''; $name = $v['service_description'] ?? '';
        if ($h !== '' && $name !== '') $services[$h][$name] = $allServices || ($hosts[$h] ?? false) || $contact($v);
    }
    foreach ($objects['serviceescalation'] ?? [] as $e) if ($contact($e)) foreach (modernUiLogList($e['host_name'] ?? '') as $h) foreach (modernUiLogList($e['service_description'] ?? '') as $name) if (isset($services[$h][$name])) $services[$h][$name] = true;
    return ['system' => $system, 'hosts' => $hosts, 'services' => $services];
}

function modernUiLogVisible(array $entry, array $access): bool {
    if ($access['system']) return true;
    if (!in_array($entry['kind'], ['alerts', 'flapping', 'downtime'], true) || $entry['host'] === '') return false;
    return $entry['service'] === '' ? ($access['hosts'][$entry['host']] ?? false) : ($access['services'][$entry['host']][$entry['service']] ?? false);
}

function modernUiParseLog(string $line): ?array {
    if (!preg_match('/^\[(\d{1,12})\]\s*(.*)$/s', trim($line), $match)) return null;
    $body = $match[2]; $event = 'SYSTEM'; $message = $body; $host = ''; $service = ''; $state = ''; $stateType = ''; $kind = 'system';
    if (preg_match('/^([A-Z][A-Z0-9 _-]+):\s*(.*)$/s', $body, $parts)) {
        $event = $parts[1]; $payload = $parts[2]; $fields = explode(';', $payload);
        $serviceEvent = in_array($event, ['SERVICE ALERT', 'CURRENT SERVICE STATE', 'INITIAL SERVICE STATE', 'SERVICE EVENT HANDLER', 'SERVICE FLAPPING ALERT', 'SERVICE DOWNTIME ALERT', 'PASSIVE SERVICE CHECK'], true);
        $hostEvent = in_array($event, ['HOST ALERT', 'CURRENT HOST STATE', 'INITIAL HOST STATE', 'HOST EVENT HANDLER', 'HOST FLAPPING ALERT', 'HOST DOWNTIME ALERT', 'PASSIVE HOST CHECK'], true);
        if ($serviceEvent || $hostEvent) {
            $host = $fields[0] ?? ''; $service = $serviceEvent ? ($fields[1] ?? '') : ''; $state = $fields[$serviceEvent ? 2 : 1] ?? '';
            $kind = strpos($event, 'DOWNTIME') !== false ? 'downtime' : (strpos($event, 'FLAPPING') !== false ? 'flapping' : (strpos($event, 'EVENT HANDLER') !== false ? 'handlers' : (strpos($event, 'PASSIVE') === 0 ? 'passive' : (strpos($event, ' STATE') !== false ? 'states' : 'alerts'))));
            $outputIndex = in_array($kind, ['alerts', 'states', 'handlers'], true) ? ($serviceEvent ? 5 : 4) : ($serviceEvent ? 3 : 2);
            $message = implode(';', array_slice($fields, $outputIndex));
            if (in_array($kind, ['alerts', 'states', 'handlers'], true)) $stateType = in_array($fields[$serviceEvent ? 3 : 2] ?? '', ['HARD', 'SOFT'], true) ? $fields[$serviceEvent ? 3 : 2] : '';
            if ($kind === 'passive' && ctype_digit($state)) $state = ($serviceEvent ? ['OK', 'WARNING', 'CRITICAL', 'UNKNOWN'] : ['UP', 'DOWN', 'UNREACHABLE'])[(int) $state] ?? $state;
        } elseif ($event === 'HOST NOTIFICATION' || $event === 'SERVICE NOTIFICATION') {
            $isService = $event === 'SERVICE NOTIFICATION'; $host = $fields[1] ?? ''; $service = $isService ? ($fields[2] ?? '') : ''; $state = $fields[$isService ? 3 : 2] ?? '';
            $message = implode(';', array_slice($fields, $isService ? 5 : 4)); $kind = 'notifications';
            if (preg_match('/\b(OK|WARNING|CRITICAL|UNKNOWN|UP|DOWN|UNREACHABLE|RECOVERY)\b/', $state, $notificationState)) $state = $notificationState[1];
        } elseif ($event === 'EXTERNAL COMMAND') {
            $kind = 'commands'; $message = $payload; $command = $fields[0] ?? '';
            // Explicit schemas: IDs/contact names/group names must never become hosts.
            $serviceCommands = ['PROCESS_SERVICE_CHECK_RESULT','SCHEDULE_SVC_CHECK','SCHEDULE_FORCED_SVC_CHECK','ACKNOWLEDGE_SVC_PROBLEM','REMOVE_SVC_ACKNOWLEDGEMENT','SCHEDULE_SVC_DOWNTIME','DEL_ALL_SVC_COMMENTS','ADD_SVC_COMMENT','SEND_CUSTOM_SVC_NOTIFICATION','ENABLE_SVC_CHECK','DISABLE_SVC_CHECK','ENABLE_SVC_NOTIFICATIONS','DISABLE_SVC_NOTIFICATIONS','START_OBSESSING_OVER_SVC','STOP_OBSESSING_OVER_SVC','ENABLE_PASSIVE_SVC_CHECKS','DISABLE_PASSIVE_SVC_CHECKS','ENABLE_SVC_EVENT_HANDLER','DISABLE_SVC_EVENT_HANDLER','ENABLE_SVC_FLAP_DETECTION','DISABLE_SVC_FLAP_DETECTION'];
            $hostCommands = ['PROCESS_HOST_CHECK_RESULT','SCHEDULE_HOST_CHECK','SCHEDULE_FORCED_HOST_CHECK','SCHEDULE_HOST_SVC_CHECKS','SCHEDULE_FORCED_HOST_SVC_CHECKS','ACKNOWLEDGE_HOST_PROBLEM','REMOVE_HOST_ACKNOWLEDGEMENT','SCHEDULE_HOST_DOWNTIME','SCHEDULE_HOST_SVC_DOWNTIME','DEL_ALL_HOST_COMMENTS','ADD_HOST_COMMENT','SEND_CUSTOM_HOST_NOTIFICATION','ENABLE_HOST_CHECK','DISABLE_HOST_CHECK','ENABLE_HOST_NOTIFICATIONS','DISABLE_HOST_NOTIFICATIONS','ENABLE_HOST_SVC_CHECKS','DISABLE_HOST_SVC_CHECKS','ENABLE_HOST_SVC_NOTIFICATIONS','DISABLE_HOST_SVC_NOTIFICATIONS','START_OBSESSING_OVER_HOST','STOP_OBSESSING_OVER_HOST','ENABLE_PASSIVE_HOST_CHECKS','DISABLE_PASSIVE_HOST_CHECKS','ENABLE_HOST_EVENT_HANDLER','DISABLE_HOST_EVENT_HANDLER','ENABLE_HOST_FLAP_DETECTION','DISABLE_HOST_FLAP_DETECTION'];
            if (in_array($command, $serviceCommands, true)) { $host = $fields[1] ?? ''; $service = $fields[2] ?? ''; }
            elseif (in_array($command, $hostCommands, true)) $host = $fields[1] ?? '';
        } else {
            $kind = in_array($event, ['LOG ROTATION','LOG VERSION','Warning','Error'], true) ? 'system' : 'other'; $message = $payload;
        }
    }
    return ['timestamp' => (int) $match[1], 'event' => $event, 'kind' => $kind, 'host' => $host, 'service' => $service, 'state' => $state, 'stateType' => $stateType, 'message' => $message !== '' ? $message : $body, 'raw' => trim($line)];
}

/** Backward-compatible single states/presets, or an OR-combination of states. */
function modernUiLogStates(string $value): array {
    if ($value === '') return [];
    $states = [];
    foreach (explode(',', $value) as $state) {
        if ($state === 'problems') $states = array_merge($states, ['WARNING','CRITICAL','UNKNOWN','DOWN','UNREACHABLE']);
        elseif ($state === 'recovery') $states = array_merge($states, ['OK','UP','RECOVERY']);
        elseif (in_array($state, ['CRITICAL','WARNING','UNKNOWN','DOWN','UNREACHABLE','OK','UP','RECOVERY'], true)) $states[] = $state;
        else throw new InvalidArgumentException('Invalid event state filter.');
    }
    $states = array_values(array_unique($states)); sort($states); return $states;
}

function modernUiLogMatches(array $entry, array $query): bool {
    if (isset($query['_access']) && !modernUiLogVisible($entry, $query['_access'])) return false;
    if (($query['stateType'] ?? '') !== '' && $entry['stateType'] !== $query['stateType']) return false;
    $states = $query['states'] ?? modernUiLogStates($query['state'] ?? '');
    if ($states && !in_array($entry['state'], $states, true)) return false;
    if (($query['hour'] ?? '') !== '' || ($query['weekday'] ?? '') !== '') {
        $date = (new DateTimeImmutable('@' . $entry['timestamp']))->setTimezone(new DateTimeZone($query['timezone'] ?? 'UTC'));
        if (($query['hour'] ?? '') !== '' && (int) $date->format('G') !== (int) $query['hour']) return false;
        if (($query['weekday'] ?? '') !== '' && (int) $date->format('N') - 1 !== (int) $query['weekday']) return false;
    }
    if ($entry['timestamp'] < $query['from'] || $entry['timestamp'] > $query['to']) return false;
    if ($query['host'] !== '' && $entry['host'] !== $query['host']) return false;
    if ($query['service'] !== '' && $entry['service'] !== $query['service']) return false;
    if ($query['types'] && !in_array($entry['kind'], $query['types'], true)) return false;
    return $query['q'] === '' || (function_exists('mb_stripos') ? mb_stripos($entry['raw'], $query['q'], 0, 'UTF-8') : stripos($entry['raw'], $query['q'])) !== false;
}

/** Reverse blocks, not read_file_into_lifo(): bounded memory even on large logs. */
function modernUiReverseLog($handle, int $end): Generator {
    $position = $end; $buffer = '';
    while ($position > 0) {
        $length = min(65536, $position); $position -= $length;
        if (fseek($handle, $position) !== 0) throw new RuntimeException('Unable to read a log file.');
        $chunk = fread($handle, $length);
        if ($chunk === false || strlen($chunk) !== $length) throw new RuntimeException('Log files changed. Run the search again.');
        $buffer = $chunk . $buffer;
        while (($newline = strrpos($buffer, "\n")) !== false) {
            $line = substr($buffer, $newline + 1); $offset = $position + $newline + 1; $buffer = substr($buffer, 0, $newline);
            if ($line !== '') yield [$line, $offset];
        }
        if (strlen($buffer) > 262144) throw new RuntimeException('A log entry exceeds the supported size.');
    }
    if ($buffer !== '') yield [$buffer, 0];
}

function modernUiLogFiles(array $main, int $from, int $to): array {
    $path = (string) ($main['log_file'] ?? '');
    if ($path === '') throw new RuntimeException('The Nagios log file is not configured.');
    $archives = []; $directory = (string) ($main['log_archive_path'] ?? '');
    $zone = new DateTimeZone(trim((string) ($main['use_timezone'] ?? '')) ?: date_default_timezone_get());
    if ($directory !== '' && (!is_dir($directory) || !is_readable($directory))) throw new RuntimeException('The log archive directory is unavailable.');
    if ($directory !== '' && is_dir($directory)) {
        foreach (new DirectoryIterator($directory) as $file) {
            if (!$file->isFile() || $file->isLink() || !preg_match('/^nagios-(\d{2}-\d{2}-\d{4}-\d{2})\.log$/D', $file->getFilename(), $match)) continue;
            $date = DateTimeImmutable::createFromFormat('!m-d-Y-H', $match[1], $zone);
            if ($date && $date->format('m-d-Y-H') === $match[1]) $archives[] = ['key' => $file->getFilename(), 'path' => $file->getPathname(), 'end' => $date->getTimestamp()];
        }
    }
    usort($archives, function ($a, $b) { return $a['end'] <=> $b['end']; });
    $selected = []; $previous = 0;
    // Conservative one-day padding covers timezone/DST boundaries; timestamps
    // inside each record remain the final authority for the requested interval.
    foreach ($archives as $file) {
        if ($file['end'] + 86400 >= $from && $previous - 86400 <= $to) $selected[] = $file;
        $previous = $file['end'];
    }
    if ($previous - 86400 <= $to) $selected[] = ['key' => 'current', 'path' => $path, 'end' => PHP_INT_MAX];
    return array_reverse($selected);
}

function modernUiSearchLogs(array $main, array $query, string $cursor = '', int $limit = 100): array {
    $files = modernUiLogFiles($main, $query['from'], $query['to']);
    $hash = hash('sha256', json_encode($query)); $resume = null;
    if ($cursor !== '') {
        $resume = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);
        if (!is_array($resume) || ($resume['hash'] ?? '') !== $hash || !isset($resume['file'], $resume['offset'], $resume['inode']) || !is_string($resume['file']) || !is_string($resume['inode']) || !is_int($resume['offset']) || $resume['offset'] < 0) throw new InvalidArgumentException('Invalid search cursor.');
    }
    $items = []; $bytes = 0; $lines = 0; $started = microtime(true); $next = null; $foundCursor = $resume === null; $visited = 0;
    foreach ($files as $index => $file) {
        if (!$foundCursor) { if ($resume['file'] !== $file['key']) continue; $foundCursor = true; }
        $handle = @fopen($file['path'], 'rb');
        if (!$handle) throw new RuntimeException('A log file is unavailable. Check log access and run the search again.');
        try {
            $stat = fstat($handle); $inode = (string) $stat['dev'] . ':' . $stat['ino']; $end = (int) $stat['size'];
            if ($resume && $resume['file'] === $file['key']) {
                if ($resume['inode'] !== $inode || $resume['offset'] > $end) throw new RuntimeException('Log files changed. Run the search again.');
                $end = $resume['offset']; $resume = null;
            }
            foreach (modernUiReverseLog($handle, $end) as [$line, $offset]) {
                $bytes += strlen($line) + 1; $lines++;
                $entry = modernUiParseLog($line);
                if ($entry && modernUiLogMatches($entry, $query)) {
                    if (count($items) === $limit) return ['items' => $items, 'cursor' => $next, 'complete' => false, 'lines' => $lines, 'files' => count($files), 'visited' => $visited, 'bytes' => $bytes];
                    $entry['source'] = $file['key'] === 'current' ? 'Current log' : $file['key']; $items[] = $entry;
                }
                $next = rtrim(strtr(base64_encode(json_encode(['hash' => $hash, 'file' => $file['key'], 'offset' => $offset, 'inode' => $inode])), '+/', '-_'), '=');
                if ($bytes >= 4 * 1024 * 1024 || microtime(true) - $started > 2.5) return ['items' => $items, 'cursor' => $next, 'complete' => false, 'lines' => $lines, 'files' => count($files), 'visited' => $visited, 'bytes' => $bytes];
            }
        } finally { fclose($handle); }
        $visited++;
    }
    if (!$foundCursor) throw new RuntimeException('Log archives changed. Run the search again.');
    return ['items' => $items, 'cursor' => null, 'complete' => true, 'lines' => $lines, 'files' => count($files), 'visited' => $visited, 'bytes' => $bytes];
}

/** Each analytics batch covers its full cursor segment, not a displayed page. */
function modernUiLogAnalytics(array $items, string $timezone): array {
    $result = ['total' => 0, 'alerts' => 0, 'notifications' => 0, 'problems' => 0, 'recoveries' => 0, 'states' => [], 'kinds' => [], 'stateTypes' => [], 'hosts' => [], 'services' => [], 'days' => [], 'hours' => array_fill(0, 24, 0), 'weekdays' => array_fill(0, 7, 0)];
    $zone = new DateTimeZone($timezone);
    foreach ($items as $e) {
        $result['total']++;
        $result['kinds'][$e['kind']] = ($result['kinds'][$e['kind']] ?? 0) + 1;
        if ($e['kind'] === 'notifications') $result['notifications']++;
        if ($e['kind'] !== 'alerts') continue;
        $result['alerts']++;
        if (in_array($e['state'], ['WARNING','CRITICAL','UNKNOWN','DOWN','UNREACHABLE'], true)) $result['problems']++;
        if (in_array($e['state'], ['OK','UP','RECOVERY'], true)) $result['recoveries']++;
        $result['states'][$e['state']] = ($result['states'][$e['state']] ?? 0) + 1;
        $st = $e['stateType'] ?: 'Unspecified'; $result['stateTypes'][$st] = ($result['stateTypes'][$st] ?? 0) + 1;
        if ($e['host'] !== '') $result['hosts'][$e['host']] = ($result['hosts'][$e['host']] ?? 0) + 1;
        if ($e['service'] !== '') { $key = json_encode([$e['host'], $e['service']]); $result['services'][$key] = ($result['services'][$key] ?? 0) + 1; }
        $date = (new DateTimeImmutable('@' . $e['timestamp']))->setTimezone($zone); $day = $date->format('Y-m-d');
        $result['days'][$day] = ($result['days'][$day] ?? 0) + 1;
        $result['hours'][(int) $date->format('G')]++; $result['weekdays'][(int) $date->format('N') - 1]++;
    }
    return $result;
}

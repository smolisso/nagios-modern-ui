<?php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

/** Read the effective custom host variable, including inherited template values. */
function modernUiHostObject(string $cache, string $host): ?array
{
    $handle = @fopen($cache, 'rb');
    if (!$handle) throw new RuntimeException('Host configuration unavailable.');
    $object = null;
    try {
        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if (preg_match('/^define\s+host\s*\{$/', $line)) { $object = []; continue; }
            if ($object === null) continue;
            if ($line === '}') {
                if (($object['host_name'] ?? '') === $host) return $object;
                $object = null;
                continue;
            }
            if (preg_match('/^(host_name|address|_associated_url|_ssh_enabled|_ssh_username|_ssh_port|_rdp_enable|_rdp_port|_rdp_fingerprint)\s+(.+)$/i', $line, $match)) $object[strtolower($match[1])] = trim($match[2]);
        }
        if (!feof($handle)) throw new RuntimeException('Host configuration unavailable.');
        return null;
    } finally { fclose($handle); }
}

function modernUiHostWebsite(array $object): ?string
{
    $url = trim($object['_associated_url'] ?? '');
    $parts = parse_url($url);
    if (!filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
        || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
        || isset($parts['user']) || isset($parts['pass'])
        || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return null;
    return $url;
}

function modernUiAssociatedHostUrl(string $cache, string $host): ?string
{
    return modernUiHostWebsite(modernUiHostObject($cache, $host) ?? []);
}

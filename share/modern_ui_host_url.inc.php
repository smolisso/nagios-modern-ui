<?php
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

/** Read the effective custom host variable, including inherited template values. */
function modernUiAssociatedHostUrl(string $cache, string $host): ?string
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
                if (($object['host_name'] ?? '') === $host) {
                    $url = trim($object['_associated_url'] ?? '');
                    $parts = parse_url($url);
                    if (!filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
                        || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                        || isset($parts['user']) || isset($parts['pass'])
                        || preg_match('/[\x00-\x20\x7f\\\\]/', $url)) return null;
                    return $url;
                }
                $object = null;
                continue;
            }
            if (preg_match('/^(host_name|_associated_url)\s+(.+)$/i', $line, $match)) $object[strtolower($match[1])] = trim($match[2]);
        }
        if (!feof($handle)) throw new RuntimeException('Host configuration unavailable.');
        return null;
    } finally { fclose($handle); }
}

<?php
require_once __DIR__ . '/../share/modern_ui_security.inc.php';
require_once __DIR__ . '/../share/modern_ui_logs.inc.php';
require_once __DIR__ . '/../share/modern_ui_host_url.inc.php';
$cache = tempnam(sys_get_temp_dir(), 'host-url-');
$count = 0;
function checkHostUrl(bool $ok, string $label): void {
    global $count;
    if (!$ok) throw new RuntimeException('FAILED: ' . $label);
    $count++;
}
try {
    file_put_contents($cache, "define contact {\ncontact_name alice\n}\ndefine contact {\ncontact_name bob\n}\ndefine host {\nhost_name pbs\ncontacts alice\naction_url https://graphs.example/pbs\n_ASSOCIATED_URL https://192.168.181.10:8007/\n}\ndefine host {\nhost_name snipeit\ncontacts bob\n_associated_url https://snipeit.collextion.cloud\n}\ndefine host {\nhost_name plain\naction_url https://graphs.example/plain\n}\n");
    checkHostUrl(modernUiAssociatedHostUrl($cache, 'pbs') === 'https://192.168.181.10:8007/', 'custom port independent of graph action');
    checkHostUrl(modernUiAssociatedHostUrl($cache, 'snipeit') === 'https://snipeit.collextion.cloud', 'case-insensitive variable');
    checkHostUrl(modernUiAssociatedHostUrl($cache, 'plain') === null, 'graph action is never used as website');
    checkHostUrl(modernUiAssociatedHostUrl($cache, 'missing') === null, 'exact host selection');
    $access = modernUiLogAccess([], ['object_cache_file' => $cache], ['REMOTE_USER' => 'alice']);
    checkHostUrl($access['hosts']['pbs'] && !$access['hosts']['snipeit'], 'host contact permissions');
    $access = modernUiLogAccess(['authorized_for_system_information' => 'alice', 'authorized_for_all_services' => 'alice'], ['object_cache_file' => $cache], ['REMOTE_USER' => 'alice']);
    checkHostUrl(!$access['hosts']['snipeit'], 'system and service access do not grant host access');
    $access = modernUiLogAccess(['authorized_for_all_hosts' => 'alice'], ['object_cache_file' => $cache], ['REMOTE_USER' => 'alice']);
    checkHostUrl($access['hosts']['snipeit'], 'all-host access respected');
    foreach (['javascript:alert(1)', 'https://user:pass@example.com', '//example.com', 'https://example.com/a b', 'https://example.com\\evil'] as $url) {
        file_put_contents($cache, "define host {\nhost_name pbs\n_ASSOCIATED_URL $url\n}\n");
        checkHostUrl(modernUiAssociatedHostUrl($cache, 'pbs') === null, 'invalid URL rejected: ' . $url);
    }
    file_put_contents($cache, "define host {\nhost_name pbs\n_ASSOCIATED_URL https://[2001:db8::1]:8007/\n}\n");
    checkHostUrl(modernUiAssociatedHostUrl($cache, 'pbs') === 'https://[2001:db8::1]:8007/', 'IPv6 with port');
    echo "Host URL checks passed: $count\n";
} finally { unlink($cache); }

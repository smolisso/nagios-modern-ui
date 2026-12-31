<?php
// Internal helper: do not expose this file as a web endpoint.
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    http_response_code(404);
    exit;
}

return [
    // Empty: use the browser timezone. Example: 'Europe/Rome'.
    'timezone' => '',

    // Empty: use the browser language, or the configured timezone's language.
    // Examples: 'it', 'en', 'de', 'fr', 'es'. Applies to dates only.
    'language' => '',

    // Automatic refresh interval for live.php, in seconds (positive integer).
    'live_refresh_seconds' => 30,

    // Personal unlock for SSH and RDP. Both limits are in seconds.
    'sysadmin' => [
        'idle_seconds' => 1800, // Lock after 30 minutes without user input.
        'max_seconds' => 28800, // Require a new sign-in after 8 hours.
    ],

    // Browser SSH (server only). Enable after configuring host access.
    'ssh' => [
        'enabled' => false,

        // Use the public HTTPS origin without a path or trailing slash.
        'origin' => 'https://nagios.example.org',
        'trusted_proxies' => [], // Exact IPs of TLS proxies. Empty for direct HTTPS.

        // Nagios users, permitted destinations (IPs or CIDRs) and SSH logins.
        // Each destination must also have _ssh_enabled 1 in Nagios.
        'users' => ['alice'],
        'allowed_addresses' => ['192.0.2.10', '198.51.100.0/24', '2001:db8:1::/64'],
        'allowed_logins' => ['ops'],
        'default_username' => 'ops',

        // null for interactive login. Otherwise use an absolute path outside share/.
        // Never put passwords or private key contents in this file.
        'private_key' => null,
        'password_fallback' => false,

        'idle_seconds' => 600,
        'max_seconds' => 3600,
        'max_sessions' => 4,
    ],

    // Browser RDP. Each Windows host also needs _rdp_enable 1 in Nagios.
    // Credentials are requested at every connection. Do not store them here.
    'rdp' => [
        'enabled' => false,
        // First use requires a private rdp-known-hosts directory. See docs/RDP.md.
        // Set false for CA validation only. Explicit host fingerprints take precedence.
        'trust_on_first_use' => true,
        // Ctrl+C copies text to this PC. Ctrl+V sends pasted text to RDP.
        'clipboard_export' => true,
        'clipboard_import' => true,
        'origin' => 'https://nagios.example.org',
        'trusted_proxies' => [],
        'users' => ['alice'],
        'allowed_addresses' => ['192.0.2.10', '198.51.100.0/24'],
        'idle_seconds' => 600,
        'max_seconds' => 3600,
        'max_sessions' => 2,
    ],
];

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
];

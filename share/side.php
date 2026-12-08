<?php

require_once __DIR__ . '/modern_ui_security.inc.php';
modernUiRequireAuthentication(false);
include_once(dirname(__FILE__).'/includes/utils.inc.php');

// Local SVGs keep navigation icons consistent across fonts and platforms.
function modernUiSidebarIcon(string $name): string
{
    static $icons = [
        'home' => '<path d="m3 10 9-7 9 7v10H3z"/><path d="M9 20v-7h6v7"/>',
        'docs' => '<path d="M4 4h6a3 3 0 0 1 3 3v14a4 4 0 0 0-4-2H4zM13 7a3 3 0 0 1 3-3h5v15h-4a4 4 0 0 0-4 2"/>',
        'live' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18M8 9v11M12 16l2-3 2 3 2-4"/>',
        'hosts' => '<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6.5h.01M7 17.5h.01M12 6.5h5M12 17.5h5"/>',
        'services' => '<path d="m12 3 9 5-9 5-9-5zM3 12l9 5 9-5M3 16l9 5 9-5"/>',
        'hostgroups' => '<rect x="2" y="3" width="12" height="8" rx="1"/><rect x="10" y="14" width="12" height="8" rx="1"/><path d="M6 7h4M14 18h4M8 11v7h2M14 7h4v7"/>',
        'servicegroups' => '<path d="m8 2 6 3.5L8 9 2 5.5zM2 9l6 3.5 6-3.5M2 12.5 8 16l6-3.5M16 9l6 3.5-6 3.5M10 19l6 3.5 6-3.5"/>',
        'problems' => '<path d="M2 12h5l3-8 4 16 3-8h5"/>',
        'service-problems' => '<path d="m9 3 7 4-7 4-7-4zM2 12l7 4 4-2M2 17l7 4 3-2M19 11v5M19 20h.01"/>',
        'host-problems' => '<rect x="2" y="3" width="16" height="7" rx="2"/><path d="M6 6.5h.01M11 6.5h3M11 14H4a2 2 0 0 0-2 2v3a2 2 0 0 0 2 2h7M6 17.5h.01M18 13v4M18 21h.01"/>',
        'availability' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'graphs' => '<path d="M3 3v18h18M6 16l4-6 4 3 5-8"/>',
        'alerts' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'notifications' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>',
        'log' => '<path d="M8 5h13M8 12h13M8 19h13M3 5h.01M3 12h.01M3 19h.01"/>',
        'comments' => '<path d="M21 15a3 3 0 0 1-3 3H9l-6 4V6a3 3 0 0 1 3-3h12a3 3 0 0 1 3 3zM7 8h10M7 12h7"/>',
        'downtime' => '<path d="M14 6a5 5 0 0 0-6-4l2 5-3 3-5-2a5 5 0 0 0 6 6l7 7a4 4 0 0 0 6-6z"/>',
        'process' => '<rect x="6" y="6" width="12" height="12" rx="2"/><rect x="9" y="9" width="6" height="6" rx="1"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
        'performance' => '<path d="M3 19a10 10 0 1 1 18 0M12 13l5-5M5 10l2 1M9 5l1 2M17 15l2 1"/><circle cx="12" cy="13" r="2"/>',
        'queue' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M7 14h3M7 17h7"/>',
        'config' => '<path d="M3 6h7M14 6h7M3 12h11M18 12h3M3 18h3M10 18h11"/><circle cx="12" cy="6" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="8" cy="18" r="2"/>',
        'overview' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'summary' => '<path d="M3 3v18h18M7 17v-5M12 17V7M17 17V4"/>',
        'grid' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18M15 3v18M3 9h18M3 15h18"/>',
        'history' => '<path d="M3 11a9 9 0 1 1 2 7M3 4v7h7M12 7v5l3 2"/>',
        'histogram' => '<path d="M3 21h18M5 21V10h4v11M10 21V3h4v18M15 21V7h4v14"/>',
        'trends' => '<path d="m3 17 6-6 4 4L21 5M15 5h6v6"/>',
    ];
    return '<svg class="nav-icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . ($icons[$name] ?? '') . '</svg>';
}

$this_version = '4.5.11';
$link_target = 'main';
// Keep the normal CGI search available if the local Nagios files are unavailable.
$quick_search_hosts = [];
$quick_search_status = @fopen(__DIR__ . '/../var/status.dat', 'rb');
if ($quick_search_status !== false) {
	$quick_search_in_status = false;
	while (($quick_search_line = fgets($quick_search_status)) !== false) {
		$quick_search_line = trim($quick_search_line);
		if ($quick_search_line === 'hoststatus {' || $quick_search_line === 'servicestatus {') {
			$quick_search_in_status = true;
		} elseif ($quick_search_line === '}') {
			$quick_search_in_status = false;
		} elseif ($quick_search_in_status && strpos($quick_search_line, 'host_name=') === 0) {
			$quick_search_host = trim(substr($quick_search_line, 10));
			if ($quick_search_host !== '') {
				$quick_search_hosts[$quick_search_host] = $quick_search_host;
			}
		}
	}
	fclose($quick_search_status);
}
natcasesort($quick_search_hosts);
// Join configured addresses only to hosts already present in the status data.
$quick_search_addresses = [];
$quick_search_cache = @fopen(__DIR__ . '/../var/objects.cache', 'rb');
if ($quick_search_cache !== false) {
	$quick_search_in_host = false;
	$quick_search_object = [];
	while (($quick_search_line = fgets($quick_search_cache)) !== false) {
		$quick_search_line = trim($quick_search_line);
		if (preg_match('/^define\s+host\s*\{?$/', $quick_search_line) === 1) {
			$quick_search_in_host = true;
			$quick_search_object = [];
		} elseif ($quick_search_in_host && $quick_search_line === '}') {
			$quick_search_name = $quick_search_object['host_name'] ?? '';
			if (isset($quick_search_hosts[$quick_search_name])) {
				$quick_search_addresses[$quick_search_name] = $quick_search_object['address'] ?? '';
			}
			$quick_search_in_host = false;
		} elseif ($quick_search_in_host && preg_match('/^(host_name|address)\s+(.+)$/', $quick_search_line, $quick_search_fields) === 1) {
			$quick_search_object[$quick_search_fields[1]] = trim($quick_search_fields[2]);
		}
	}
	fclose($quick_search_cache);
}
foreach ($quick_search_hosts as $quick_search_name => $quick_search_host) {
	$quick_search_hosts[$quick_search_name] = [
		'name' => $quick_search_host,
		'address' => $quick_search_addresses[$quick_search_name] ?? '',
	];
}
$quick_search_hosts_json = json_encode(array_values($quick_search_hosts), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$theme = isset($cfg['theme']) ? $cfg['theme'] : 'dark';
if ($theme != 'dark' && $theme != 'light') {
	$theme = 'dark';
}
$modern_ui_version_file = dirname(__FILE__) . '/modern_ui_version.txt';
$modern_ui_version = '0.0.0';
if (is_readable($modern_ui_version_file)) {
	$version_from_file = trim((string)@file_get_contents($modern_ui_version_file));
	if ($version_from_file !== '') {
		$modern_ui_version = $version_from_file;
	}
}
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.0 Transitional//EN">

<html id="side" class="<?= $theme ?>">

<head>
<meta name="ROBOTS" content="NOINDEX, NOFOLLOW">
<title>Nagios Core</title>
<script src="stylesheets/theme.js"></script>
<link href="stylesheets/common.css?<?php echo $this_version; ?>" type="text/css" rel="stylesheet">
<style>
html#side {
	background-color: var(--cgi-panel);
	overflow-y: auto;
	overflow-x: hidden;
}

body.navbar {
	margin: 0;
	background: var(--cgi-panel);
	color: var(--cgi-text);
	gap: 8px;
	padding: 12px 10px 12px 10px;
	min-height: 100vh;
	box-sizing: border-box;
	overflow-y: auto;
	overflow-x: hidden;
	transition: padding 0.18s ease;
}

body.navbar::after {
	content: none !important;
	display: none !important;
}

.navbarlogo {
	display: flex;
	align-items: center;
	justify-content: flex-start;
	flex-wrap: wrap;
	position: sticky;
	top: 0;
	z-index: 20;
	margin-bottom: 10px;
	padding: 0 0 10px;
	gap: 8px;
	background: transparent;
}

.navbarbrand {
	display: inline-flex;
	align-items: center;
	min-width: 0;
	text-decoration: none;
}

.navbarbrand-mark {
	width: 22px;
	height: 22px;
	object-fit: contain;
	display: none;
}

.navbarbrand-full {
	display: block;
	margin-bottom: 4px;
}

.modern-ui-meta {
	flex: 0 0 100%;
	display: flex;
	align-items: center;
	justify-content: flex-start;
	gap: 0;
	margin-top: 2px;
	padding: 0 4px 0 2px;
}

.modern-ui-version {
	flex: 1 1 auto;
	text-align: left;
	color: rgba(194, 209, 229, 0.82);
	font-size: 9px;
	font-family: "Trebuchet MS", "Segoe UI", Arial, sans-serif;
	font-weight: 600;
	letter-spacing: 0.02em;
	line-height: 1.2;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.modern-ui-updates {
	flex: 0 0 100%;
	display: flex;
	flex-direction: column;
	gap: 4px;
	align-items: flex-start;
	margin-top: 1px;
	padding: 0 4px 0 2px;
}

.update-check-btn {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	align-self: flex-start;
	flex: 0 0 auto;
	width: auto;
	height: 22px;
	padding: 0 8px;
	border: 1px solid var(--cgi-border);
	border-radius: 8px;
	background: var(--cgi-panel-alt);
	color: var(--cgi-text);
	font-size: 9px;
	font-family: "Trebuchet MS", "Segoe UI", Arial, sans-serif;
	font-weight: 700;
	line-height: 1;
	cursor: pointer;
	transition: background-color 0.14s ease, border-color 0.14s ease, transform 0.14s ease;
}

.update-check-btn:hover {
	background: var(--cgi-hover);
	border-color: var(--cgi-border);
	transform: translateY(-1px);
}

.update-check-btn[hidden] {
	display: none;
}

.update-check-btn:disabled {
	opacity: 0.7;
	cursor: default;
	transform: none;
}

.update-status {
	width: 100%;
	max-width: 100%;
	padding: 0;
	text-align: left;
	font-size: 8px;
	font-family: "Trebuchet MS", "Segoe UI", Arial, sans-serif;
	font-weight: 600;
	letter-spacing: 0.01em;
	line-height: 1.2;
	color: rgba(187, 202, 222, 0.86);
	white-space: normal;
	overflow-wrap: anywhere;
}

.update-status.is-ok {
	color: #79d7a5;
}

.update-status.is-update {
	color: #ffd27d;
}

.update-status.is-error {
	color: #f0a2a7;
}

.update-status a {
	color: inherit;
	text-decoration: underline;
}

.navbar-toggle {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 30px;
	height: 30px;
	border: none;
	border-radius: 9px;
	background: var(--cgi-panel-alt);
	color: var(--cgi-text);
	font-size: 15px;
	cursor: pointer;
	transition: background-color 0.14s ease, transform 0.14s ease;
}

.navbar-toggle:hover {
	background: var(--cgi-hover);
	transform: translateY(-1px);
}

.theme-switch {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 32px;
	height: 28px;
	margin-left: 0;
	margin-right: 10px;
	padding: 0;
	border: 1px solid var(--cgi-border);
	border-radius: 9px;
	background: var(--cgi-panel-alt);
	color: var(--cgi-text);
	font-size: 14px;
	font-weight: 700;
	line-height: 1;
	cursor: pointer;
	transition: background-color 0.14s ease, transform 0.14s ease, border-color 0.14s ease;
}

.theme-switch:hover {
	background: var(--cgi-hover);
	border-color: var(--cgi-border);
	transform: translateY(-1px);
}

.theme-switch-icon {
	line-height: 1;
}

.theme-switch-row {
	order: 3;
	flex: 0 0 100%;
	display: inline-flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	margin-left: 0;
	margin-top: 0;
	padding: 0;
}

.theme-switch-section {
	order: 3;
	flex: 0 0 100%;
	margin-top: 4px;
	padding-top: 7px;
	border-top: 1px solid var(--cgi-border);
}

.theme-switch-panel {
	display: flex;
	align-items: center;
	width: 100%;
	padding: 8px 10px;
	border-radius: 10px;
	background: var(--cgi-panel-alt);
	border: 1px solid var(--cgi-border);
}

.theme-switch-title {
	color: var(--cgi-muted);
	font-size: 9px;
	font-weight: 800;
	letter-spacing: 0.16em;
	text-transform: uppercase;
	line-height: 1;
}

div.navsection {
	gap: 6px;
	padding: 7px 0 0;
	border-top: 1px solid var(--cgi-border);
}

div.navsection:first-of-type {
	padding-top: 0;
	border-top: none;
}

div.navsectiontitle {
	margin: 0;
	padding: 0 4px;
	border-bottom: none;
	color: var(--cgi-muted);
	font-size: 9px;
	font-weight: 800;
	letter-spacing: 0.16em;
	text-transform: uppercase;
}

ul.navsectionlinks {
	gap: 4px;
}

ul.navsectionlinks li {
	padding: 0;
	border-radius: 0;
}

ul.navsectionlinks li:hover:not(:has(li:hover)) {
	background: none;
}

.navlink,
.navgroup-label {
	display: flex;
	align-items: center;
	justify-content: flex-start;
	gap: 8px;
	padding: 8px 10px;
	border-radius: 10px;
	background: var(--cgi-panel-alt);
	border: 1px solid var(--cgi-border);
	transition: transform 0.14s ease, background-color 0.14s ease, border-color 0.14s ease;
}

.nav-icon {
    display: block; width: 18px; height: 18px; flex: 0 0 18px;
    fill: none; stroke: currentColor; stroke-width: 1.7;
    stroke-linecap: round; stroke-linejoin: round;
}

@keyframes live-overview-icon-blink {
	0%,
	45%,
	100% {
		opacity: 1;
	}
	55%,
	90% {
		opacity: 0.65;
	}
}

.navlink.live-overview-link > .nav-icon {
	animation: live-overview-icon-blink 1.2s ease-in-out infinite;
}

.navlink:hover,
.navgroup:hover > .navgroup-label {
	background: var(--cgi-hover);
	border-color: var(--cgi-border);
	text-decoration: none;
	transform: translateY(-1px);
}

.navlink.is-active,
.navgroup-label.is-active {
	background: color-mix(in srgb, var(--cgi-link) 12%, var(--cgi-panel));
	border-color: var(--cgi-link);
	color: var(--cgi-link);
	box-shadow: none;
}

.navlink.is-active .navlink-text,
.navgroup-label.is-active .label-main,
.navlink.is-active::before,
.navgroup-label.is-active::before,
.navgroup-label.is-active .navgroup-caret {
	color: var(--cgi-link);
}

.navlink.is-active .navbadge.modern,
.navgroup-label.is-active .navbadge.modern {
	background: rgba(108, 213, 189, 0.20);
	border-color: rgba(108, 213, 189, 0.16);
	color: #7be2ae;
}

.navgroup > ul .navlink.is-active {
	background: color-mix(in srgb, var(--cgi-link) 12%, var(--cgi-panel));
	border-color: var(--cgi-link);
	box-shadow: none;
}

.navgroup > ul .navlink.is-active .navlink-text {
	color: var(--cgi-link);
}

.navgroup-label {
	color: var(--cgi-text);
	font-size: 8.5pt;
	font-weight: 600;
	cursor: pointer;
	width: 100%;
	border: 1px solid var(--cgi-border);
	text-align: left;
}

.navgroup-label .label-main,
.navlink .label-main,
.navlink-text {
	min-width: 0;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

.navlink-main {
	display: flex;
	align-items: center;
	gap: 6px;
	min-width: 0;
	flex: 1 1 auto;
}

.navlink-text {
	font-size: 8.5pt;
	font-weight: 600;
	color: var(--cgi-text);
	text-align: left;
}

.navlink-meta {
	margin-left: auto;
	flex: 0 0 auto;
	display: inline-flex;
	align-items: center;
	gap: 6px;
}

.navbadge {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	padding: 2px 6px;
	border-radius: 999px;
	font-size: 7px;
	font-weight: 800;
	letter-spacing: 0.08em;
	text-transform: uppercase;
	white-space: nowrap;
	min-width: 18px;
}

.navbadge.modern {
	color: #68e1a3;
	background: rgba(70, 214, 145, 0.12);
	border: 1px solid rgba(70, 214, 145, 0.16);
}

.navbadge.classic {
	color: var(--cgi-muted);
	background: var(--cgi-border);
	border: 1px solid var(--cgi-border);
}

.navgroup > ul {
	margin-top: 4px;
	padding: 0 0 0 10px;
	gap: 4px;
}

.navgroup.is-collapsed > ul {
	display: none;
}

.navgroup > ul li {
	padding: 0;
}

.navgroup > ul .navlink {
	padding: 7px 9px;
	border-radius: 9px;
	background: var(--cgi-bg);
}

.navgroup > ul .navlink-text {
	font-size: 8pt;
	font-weight: 500;
	color: var(--cgi-text);
}

.navgroup > ul .navlink {
	justify-content: flex-start;
}

.navgroup-caret {
	color: var(--cgi-muted);
	font-size: 10px;
	transition: transform 0.14s ease;
}

.navgroup.is-collapsed .navgroup-caret {
	transform: rotate(-90deg);
}

.nav-inline-links {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	flex-wrap: wrap;
}

.nav-inline-links .navlink {
	padding: 6px 8px;
	border-radius: 9px;
}

.navgroup-problems .navlink > .nav-icon { display: none; }
.problem-category { margin: 3px 0 6px; }
.problem-category-title { padding: 5px 3px; color: var(--cgi-muted); font-size: 10px; font-weight: 600; }
.navgroup-problems .nav-inline-links { display: grid; grid-template-columns: minmax(0, 1fr); gap: 5px; width: 100%; }
.navgroup-problems .nav-inline-links .navlink { min-width: 0; justify-content: center; padding: 8px 5px; border-radius: 6px; }
.navgroup-problems .navlink-text { font-size: 10px; }
body.compact .problem-category-title { display: none; }
body.compact .navgroup-problems .nav-inline-links { display: flex; flex-direction: column; align-items: center; }
body.compact .navgroup-problems .navlink > .nav-icon { display: block; }

.navbarsearch {
	margin-top: 8px;
	padding: 10px;
	border-radius: 12px;
	background: var(--cgi-panel-alt);
	border: 1px solid var(--cgi-border);
}

.navbarsearch form {
	gap: 6px;
}

.search-title {
	color: var(--cgi-muted);
	font-size: 9px;
	font-weight: 800;
	letter-spacing: 0.16em;
	text-transform: uppercase;
}

.navbarsearch input {
	padding: 7px 9px;
	border-radius: 9px;
	background: var(--cgi-bg);
	border: 1px solid var(--cgi-border);
}

/* Stay inside the sidebar frame and move following links down while open. */
.navbarsearch .quick-search-suggestions {
	list-style: none;
	margin: 6px 0 0;
	padding: 4px;
	max-height: 220px;
	overflow-y: auto;
	background: var(--cgi-panel);
	border: 1px solid var(--cgi-border);
	border-radius: 9px;
	color: var(--cgi-text);
}

.navbarsearch .quick-search-suggestions[hidden] { display: none; }

.quick-search-suggestions [role="option"] {
	padding: 8px 6px;
	border-radius: 5px;
	font-size: 12px;
	line-height: 1.4;
	overflow-wrap: anywhere;
	cursor: pointer;
}

.quick-search-suggestions [role="option"]:hover,
.quick-search-suggestions [aria-selected="true"] {
	background: var(--cgi-hover);
}

.quick-search-address {
	display: block;
	font-size: 11px;
}

html.light .quick-search-suggestions,
:root[data-theme="light"] .quick-search-suggestions {
	background: var(--cgi-panel);
	border-color: var(--cgi-border);
	color: var(--cgi-text);
}

html.light .quick-search-suggestions [role="option"]:hover,
html.light .quick-search-suggestions [aria-selected="true"],
:root[data-theme="light"] .quick-search-suggestions [role="option"]:hover,
:root[data-theme="light"] .quick-search-suggestions [aria-selected="true"] {
	background: var(--cgi-hover);
}

.quick-search-status {
	position: absolute;
	width: 1px;
	height: 1px;
	padding: 0;
	overflow: hidden;
	clip-path: inset(50%);
}

body.compact {
	padding: 12px 6px;
}

body.compact div.navsectiontitle,
body.compact .search-title,
body.compact .navbarsearch {
	display: none !important;
}

body.compact .navbarlogo {
	justify-content: center;
	gap: 0;
}

body.compact .navbarbrand-full,
body.compact .navbarbrand-text {
	display: none;
}

body.compact .navbarbrand-mark {
	display: none;
}

body.compact .modern-ui-version {
	display: none !important;
}

body.compact .modern-ui-meta {
	display: none !important;
}

body.compact .modern-ui-updates {
	display: none !important;
}

body.compact .navlink,
body.compact .navgroup-label {
	box-sizing: border-box;
	min-height: 40px;
	width: 40px;
	padding: 0;
	justify-content: center;
	border-radius: 10px;
	gap: 0;
}

body.compact .navbarbrand {
	display: none;
}

body.compact .theme-switch {
	width: 32px;
	height: 32px;
	padding: 0;
	margin-left: 0;
	margin-right: 0;
}

body.compact .theme-switch-row {
	margin-left: 0;
	justify-content: center;
}

body.compact .theme-switch-title {
	display: none;
}

body.compact .theme-switch-section {
	margin-top: 0;
	padding-top: 0;
	border-top: none;
}

body.compact .theme-switch-panel {
	padding: 0;
	background: transparent;
	border: none;
}

body.compact .navlink-text,
body.compact .label-main,
body.compact .navlink-main,
body.compact .navlink-meta,
body.compact .navgroup-caret {
	display: none !important;
}

body.compact .nav-icon { margin: 0; }
@media (prefers-reduced-motion: reduce) {
    .navlink.live-overview-link > .nav-icon { animation: none; }
}

body.compact div.navsection {
	align-items: center;
}

body.compact ul.navsectionlinks {
	align-items: center;
}

body.compact .navgroup > ul {
	padding-left: 0;
	align-items: center;
}

body.compact .navgroup > ul .navlink,
body.compact .nav-inline-links .navlink {
	width: 40px;
	min-height: 40px;
	padding: 0;
	justify-content: center;
	gap: 0;
}

html.light body.navbar,
:root[data-theme="light"] body.navbar {
	background: var(--cgi-panel);
	color: var(--cgi-text);
}

html#side:is(.light, [data-theme="light"]) {
	background-color: var(--cgi-panel);
}

html.light .navlink,
html.light .navgroup-label,
html.light .navbarsearch,
html.light .theme-switch-panel,
html.light .theme-switch,
html.light .update-check-btn,
:root[data-theme="light"] .update-check-btn,
:root[data-theme="light"] .navlink,
:root[data-theme="light"] .navgroup-label,
:root[data-theme="light"] .navbarsearch,
:root[data-theme="light"] .theme-switch-panel,
:root[data-theme="light"] .theme-switch {
	background: var(--cgi-panel-alt);
	border-color: var(--cgi-border);
}

html.light .navlink:hover,
html.light .navgroup:hover > .navgroup-label,
html.light .theme-switch:hover,
html.light .update-check-btn:hover,
:root[data-theme="light"] .update-check-btn:hover,
:root[data-theme="light"] .navlink:hover,
:root[data-theme="light"] .navgroup:hover > .navgroup-label,
:root[data-theme="light"] .theme-switch:hover {
	background: var(--cgi-hover);
}

html.light .navlink.is-active,
html.light .navgroup-label.is-active,
:root[data-theme="light"] .navlink.is-active,
:root[data-theme="light"] .navgroup-label.is-active {
	background: color-mix(in srgb, var(--cgi-link) 12%, var(--cgi-panel));
	border-color: var(--cgi-link);
	box-shadow: none;
}

html.light .navlink.is-active .navlink-text,
html.light .navgroup-label.is-active .label-main,
html.light .navlink.is-active::before,
html.light .navgroup-label.is-active::before,
html.light .navgroup-label.is-active .navgroup-caret,
:root[data-theme="light"] .navlink.is-active .navlink-text,
:root[data-theme="light"] .navgroup-label.is-active .label-main,
:root[data-theme="light"] .navlink.is-active::before,
:root[data-theme="light"] .navgroup-label.is-active::before,
:root[data-theme="light"] .navgroup-label.is-active .navgroup-caret {
	color: var(--cgi-link);
}

html.light .navlink-text,
html.light .navgroup-label .label-main,
html.light .modern-ui-version,
html.light .update-status,
html.light .update-check-btn,
html.light .theme-switch,
html.light .search-title,
:root[data-theme="light"] .navlink-text,
:root[data-theme="light"] .navgroup-label .label-main,
:root[data-theme="light"] .modern-ui-version,
:root[data-theme="light"] .update-status,
:root[data-theme="light"] .update-check-btn,
:root[data-theme="light"] .theme-switch,
:root[data-theme="light"] .search-title {
	color: var(--cgi-text);
}

html.light .navgroup > ul .navlink,
:root[data-theme="light"] .navgroup > ul .navlink {
	background: var(--cgi-bg);
}

html.light .navbarsearch,
:root[data-theme="light"] .navbarsearch {
	background: var(--cgi-panel);
	border-color: var(--cgi-border);
}

html.light .navbarsearch input,
:root[data-theme="light"] .navbarsearch input {
	background: var(--cgi-panel);
	border-color: var(--cgi-border);
	color: var(--cgi-text);
}

html.light .navbarsearch input::placeholder,
:root[data-theme="light"] .navbarsearch input::placeholder {
	color: var(--cgi-muted);
}

html.light .navgroup > ul .navlink.is-active,
:root[data-theme="light"] .navgroup > ul .navlink.is-active {
	background: color-mix(in srgb, var(--cgi-link) 12%, var(--cgi-panel));
	border-color: var(--cgi-link);
}

html.light .navgroup > ul .navlink.is-active .navlink-text,
html.light .navgroup > ul .navlink.is-active::before,
:root[data-theme="light"] .navgroup > ul .navlink.is-active .navlink-text,
:root[data-theme="light"] .navgroup > ul .navlink.is-active::before {
	color: var(--cgi-link);
}

html.light .navbadge.classic,
:root[data-theme="light"] .navbadge.classic {
	color: var(--cgi-muted);
	background: rgba(87, 122, 160, 0.12);
	border-color: rgba(87, 122, 160, 0.14);
}

html.light .update-status.is-ok,
:root[data-theme="light"] .update-status.is-ok {
	color: #198754;
}

html.light .update-status.is-update,
:root[data-theme="light"] .update-status.is-update {
	color: #9a6700;
}

html.light .update-status.is-error,
:root[data-theme="light"] .update-status.is-error {
	color: #b4232d;
}
</style>
</head>


<body class='navbar'>

<div class="navbarlogo">
	<button class="navbar-toggle" type="button" aria-label="Toggle navigation" onclick="if (window.parent && typeof window.parent.toggleSidebar === 'function') { window.parent.toggleSidebar(); }">&#9776;</button>
	<a class="navbarbrand" href="main.php" target="<?php echo $link_target;?>">
		<img class="navbarbrand-mark" src="nagios.png" alt="Nagios">
		<div class="navbarbrand-full fulllogo nagioslogo"></div>
	</a>
	<div class="modern-ui-meta">
		<div class="modern-ui-version">Modern UI v <?php echo htmlspecialchars($modern_ui_version, ENT_QUOTES, 'UTF-8'); ?></div>
	</div>
	<div class="modern-ui-updates">
		<button class="update-check-btn" id="check-updates-btn" type="button">Check updates</button>
		<button class="update-check-btn" id="install-update-btn" type="button" hidden>Update now</button>
		<div class="update-status" id="update-status" aria-live="polite"></div>
	</div>
	<div class="theme-switch-section">
		<div class="theme-switch-panel">
			<div class="theme-switch-row">
				<span class="theme-switch-title">Theme</span>
				<button class="theme-switch" id="theme-toggle" type="button" aria-label="Cambia tema">
					<span class="theme-switch-icon" id="theme-toggle-icon" aria-hidden="true">&#9728;</span>
				</button>
			</div>
		</div>
	</div>
</div>

<div class="navsection">
	<div class="navsectiontitle">General</div>
	<div class="navsectionlinks">
		<ul class="navsectionlinks">
			<li><a class="navlink" data-icon="home" href="main.php" target="<?php echo $link_target;?>" title="Home"><?= modernUiSidebarIcon('home') ?><span class="navlink-text">Home</span></a></li>
			<li><a class="navlink" data-icon="docs" href="https://assets.nagios.com/downloads/nagioscore/docs/nagioscore/4/en/" target="_blank" title="Documentation"><?= modernUiSidebarIcon('docs') ?><span class="navlink-text">Documentation</span></a></li>
		</ul>
	</div>
</div>

<div class="navsection">
	<div class="navsectiontitle">Current Status</div>
	<div class="navsectionlinks">
		<ul class="navsectionlinks">
			<!-- <li><a href="<?php echo $cfg["cgi_base_url"];?>/tac.cgi" target="<?php echo $link_target;?>">Tactical Overview</a></li> -->
			<li><a class="navlink live-overview-link" data-icon="live" href="live.php" target="<?php echo $link_target;?>" title="Live Overview"><?= modernUiSidebarIcon('live') ?><span class="navlink-main"><span class="navlink-text">Live Overview</span></span><span class="navlink-meta"><span class="navbadge modern">Modern</span></span></a></li>
			<li><a class="navlink" data-icon="hosts" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?hostgroup=all&amp;style=hostdetail" target="<?php echo $link_target;?>" title="Hosts"><?= modernUiSidebarIcon('hosts') ?><span class="navlink-text">Hosts</span></a></li>
			<li><a class="navlink" data-icon="services" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?host=all" target="<?php echo $link_target;?>" title="Services"><?= modernUiSidebarIcon('services') ?><span class="navlink-text">Services</span></a></li>
			<li class="navgroup is-collapsed">
				<button class="navgroup-label" data-icon="hostgroups" type="button" aria-expanded="false" title="Host Groups"><?= modernUiSidebarIcon('hostgroups') ?><span class="label-main">Host Groups</span><span class="navgroup-caret">▾</span></button>
				<ul>
					<li><a class="navlink" data-icon="overview" title="Host Groups: Overview" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?hostgroup=all&amp;style=overview" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('overview') ?><span class="navlink-text">Overview</span></a></li>
					<li><a class="navlink" data-icon="summary" title="Host Groups: Summary" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?hostgroup=all&amp;style=summary" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('summary') ?><span class="navlink-text">Summary</span></a></li>
					<li><a class="navlink" data-icon="grid" title="Host Groups: Grid" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?hostgroup=all&amp;style=grid" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('grid') ?><span class="navlink-text">Grid</span></a></li>
				</ul>
			</li>
			<li class="navgroup is-collapsed">
				<button class="navgroup-label" data-icon="servicegroups" type="button" aria-expanded="false" title="Service Groups"><?= modernUiSidebarIcon('servicegroups') ?><span class="label-main">Service Groups</span><span class="navgroup-caret">▾</span></button>
				<ul>
					<li><a class="navlink" data-icon="overview" title="Service Groups: Overview" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?servicegroup=all&amp;style=overview" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('overview') ?><span class="navlink-text">Overview</span></a></li>
					<li><a class="navlink" data-icon="summary" title="Service Groups: Summary" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?servicegroup=all&amp;style=summary" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('summary') ?><span class="navlink-text">Summary</span></a></li>
					<li><a class="navlink" data-icon="grid" title="Service Groups: Grid" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?servicegroup=all&amp;style=grid" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('grid') ?><span class="navlink-text">Grid</span></a></li>
				</ul>
			</li>
			<li class="navgroup navgroup-problems">
				<button class="navgroup-label" data-icon="problems" type="button" aria-expanded="true" title="Problems"><?= modernUiSidebarIcon('problems') ?><span class="label-main">Problems</span><span class="navgroup-caret">▾</span></button>
				<ul>
					<li class="problem-category">
						<div class="problem-category-title">Services</div>
						<div class="nav-inline-links" role="group" aria-label="Service problems">
							<a class="navlink" data-icon="service-problems" aria-label="All service problems" title="All service problems" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?host=all&amp;servicestatustypes=28&amp;serviceprops=10&amp;hostprops=10" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('service-problems') ?><span class="navlink-text">All problems</span></a>
						</div>
					</li>
					<li class="problem-category">
						<div class="problem-category-title">Hosts</div>
						<div class="nav-inline-links" role="group" aria-label="Host problems">
							<a class="navlink" data-icon="host-problems" aria-label="All host problems" title="All host problems" href="<?php echo $cfg["cgi_base_url"];?>/status.cgi?hostgroup=all&amp;style=hostdetail&amp;hoststatustypes=12&amp;hostprops=10" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('host-problems') ?><span class="navlink-text">All problems</span></a>
						</div>
					</li>
				</ul>
			</li>
		</ul>
	</div>
	<div class="navbarsearch">
		<form id="quick-search-form" method="get" action="<?php echo $cfg["cgi_base_url"];?>/status.cgi" target="<?php echo $link_target;?>">
			<label class="search-title" for="quick-search-host">Quick Search</label>
			<input type='hidden' name='navbarsearch' value='1'>
			<input id="quick-search-host" type="text" name="host" size="15" class="NavBarSearchItem" placeholder="Host name or IP" aria-label="Search by host name or IP address" autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="quick-search-suggestions" aria-describedby="quick-search-status">
			<ul id="quick-search-suggestions" class="quick-search-suggestions" role="listbox" aria-label="Matching hosts" hidden></ul>
			<span id="quick-search-status" class="quick-search-status" role="status" aria-live="polite"></span>
		</form>
	</div>
</div>

<div class="navsection">
	<div class="navsectiontitle">Reports</div>
	<div class="navsectionlinks">
		<ul class="navsectionlinks">
			<li><a class="navlink" data-icon="availability" href="<?php echo $cfg["cgi_base_url"];?>/avail.cgi" target="<?php echo $link_target;?>" title="Availability"><?= modernUiSidebarIcon('availability') ?><span class="navlink-text">Availability</span></a></li>
			<li><a class="navlink" data-icon="graphs" href="/nagios/nagiosgraph_modern/show.php" target="<?php echo $link_target;?>" title="Nagiosgraph"><?= modernUiSidebarIcon('graphs') ?><span class="navlink-text">Nagiosgraph</span><span class="navlink-meta"><span class="navbadge modern">Modern</span></span></a></li>
			<li><a class="navlink" data-icon="trends" href="<?php echo $cfg["cgi_base_url"];?>/trends.cgi" target="<?php echo $link_target;?>" title="Trends"><?= modernUiSidebarIcon('trends') ?><span class="navlink-text">Trends</span></a></li>
			<li class="navgroup is-collapsed">
				<button class="navgroup-label" data-icon="alerts" type="button" aria-expanded="false" title="Alerts"><?= modernUiSidebarIcon('alerts') ?><span class="label-main">Alerts</span><span class="navgroup-caret">▾</span></button>
			<ul>
				<li><a class="navlink" data-icon="history" title="Alerts: History" href="<?php echo $cfg["cgi_base_url"];?>/history.cgi?host=all" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('history') ?><span class="navlink-text">History</span></a></li>
				<li><a class="navlink" data-icon="summary" title="Alerts: Summary" href="<?php echo $cfg["cgi_base_url"];?>/summary.cgi" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('summary') ?><span class="navlink-text">Summary</span></a></li>
				<li><a class="navlink" data-icon="histogram" title="Alerts: Histogram" href="<?php echo $cfg["cgi_base_url"];?>/histogram.cgi" target="<?php echo $link_target;?>"><?= modernUiSidebarIcon('histogram') ?><span class="navlink-text">Histogram</span></a></li>
			</ul>
			</li>
			<li><a class="navlink" data-icon="notifications" href="<?php echo $cfg["cgi_base_url"];?>/notifications.cgi?contact=all" target="<?php echo $link_target;?>" title="Notifications"><?= modernUiSidebarIcon('notifications') ?><span class="navlink-text">Notifications</span></a></li>
			<li><a class="navlink" data-icon="log" href="<?php echo $cfg["cgi_base_url"];?>/showlog.cgi" target="<?php echo $link_target;?>" title="Event Log"><?= modernUiSidebarIcon('log') ?><span class="navlink-text">Event Log</span></a></li>
		</ul>
	</div>
</div>

<div class="navsection">
	<div class="navsectiontitle">System</div>
	<div class="navsectionlinks">
		<ul class="navsectionlinks">
			<li><a class="navlink" data-icon="comments" href="<?php echo $cfg["cgi_base_url"];?>/extinfo.cgi?type=3" target="<?php echo $link_target;?>" title="Comments"><?= modernUiSidebarIcon('comments') ?><span class="navlink-text">Comments</span></a></li>
			<li><a class="navlink" data-icon="downtime" href="<?php echo $cfg["cgi_base_url"];?>/extinfo.cgi?type=6" target="<?php echo $link_target;?>" title="Downtime"><?= modernUiSidebarIcon('downtime') ?><span class="navlink-text">Downtime</span></a></li>
			<li><a class="navlink" data-icon="process" href="<?php echo $cfg["cgi_base_url"];?>/extinfo.cgi?type=0" target="<?php echo $link_target;?>" title="Process Info"><?= modernUiSidebarIcon('process') ?><span class="navlink-text">Process Info</span></a></li>
			<li><a class="navlink" data-icon="performance" href="<?php echo $cfg["cgi_base_url"];?>/extinfo.cgi?type=4" target="<?php echo $link_target;?>" title="Performance Info"><?= modernUiSidebarIcon('performance') ?><span class="navlink-text">Performance Info</span></a></li>
			<li><a class="navlink" data-icon="queue" href="<?php echo $cfg["cgi_base_url"];?>/extinfo.cgi?type=7" target="<?php echo $link_target;?>" title="Scheduling Queue"><?= modernUiSidebarIcon('queue') ?><span class="navlink-text">Scheduling Queue</span></a></li>
			<li><a class="navlink" data-icon="config" href="<?php echo $cfg["cgi_base_url"];?>/config.cgi" target="<?php echo $link_target;?>" title="Configuration"><?= modernUiSidebarIcon('config') ?><span class="navlink-text">Configuration</span></a></li>
		</ul>
	</div>
</div>

<script>
(function () {
	var hosts = <?php echo $quick_search_hosts_json !== false ? $quick_search_hosts_json : '[]'; ?>;
	var form = document.getElementById('quick-search-form');
	var input = document.getElementById('quick-search-host');
	var list = document.getElementById('quick-search-suggestions');
	var status = document.getElementById('quick-search-status');
	var matches = [];
	var active = -1;

	function close() {
		list.hidden = true;
		input.setAttribute('aria-expanded', 'false');
		input.removeAttribute('aria-activedescendant');
		status.textContent = '';
		active = -1;
	}

	function choose(host) {
		input.value = host.name;
		close();
		form.requestSubmit();
	}

	function showMatches() {
		var query = input.value.trim().toLowerCase();
		matches = query ? hosts.filter(function (host) {
			return host.name.toLowerCase().includes(query) || host.address.toLowerCase().includes(query);
		}) : [];
		list.replaceChildren();
		close();
		matches.forEach(function (host, index) {
			var option = document.createElement('li');
			option.id = 'quick-search-option-' + index;
			option.setAttribute('role', 'option');
			option.setAttribute('aria-selected', 'false');
			option.textContent = host.name;
			if (host.address) {
				var address = document.createElement('span');
				address.className = 'quick-search-address';
				address.textContent = host.address;
				option.appendChild(address);
			}
			option.addEventListener('pointerdown', function (event) { event.preventDefault(); });
			option.addEventListener('click', function () { choose(host); });
			list.appendChild(option);
		});
		list.hidden = matches.length === 0;
		input.setAttribute('aria-expanded', String(matches.length > 0));
		status.textContent = !query || !hosts.length ? '' : matches.length
			? matches.length + ' matching hosts. Use arrow keys to select and Enter to open.'
			: 'No matching hosts. Press Enter to search.';
	}

	input.addEventListener('input', showMatches);
	input.addEventListener('focus', showMatches);
	input.addEventListener('blur', close);
	input.addEventListener('keydown', function (event) {
		if (event.key === 'Escape') {
			event.preventDefault();
			close();
		} else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
			event.preventDefault();
			if (list.hidden) showMatches();
			if (!matches.length) return;
			active = active < 0 ? (event.key === 'ArrowDown' ? 0 : matches.length - 1)
				: (active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length;
			Array.from(list.children).forEach(function (option, index) {
				option.setAttribute('aria-selected', String(index === active));
			});
			var option = list.children[active];
			input.setAttribute('aria-activedescendant', option.id);
			option.scrollIntoView({ block: 'nearest' });
		} else if (event.key === 'Enter' && active >= 0 && !list.hidden) {
			event.preventDefault();
			choose(matches[active]);
		}
	});
	form.addEventListener('submit', close);
})();

window.setSidebarCompact = function (compact) {
	document.body.classList.toggle('compact', !!compact);
};

window.updateThemeToggle = function (theme) {
	var button = document.getElementById('theme-toggle');
	var icon = document.getElementById('theme-toggle-icon');
	if (!button) {
		return;
	}

	var isLight = theme === 'light';
	var mode = isLight ? 'chiaro' : 'scuro';
	var nextMode = isLight ? 'scuro' : 'chiaro';
	button.setAttribute('title', 'Tema attivo: ' + mode + ' (clicca per passare a ' + nextMode + ')');
	button.setAttribute('aria-label', 'Passa al tema ' + nextMode);
	if (icon) {
		icon.innerHTML = isLight ? '&#9790;' : '&#9728;';
	}
};

window.setUpdateStatus = function (message, statusType, releaseUrl) {
	var statusNode = document.getElementById('update-status');
	if (!statusNode) {
		return;
	}

	statusNode.classList.remove('is-ok', 'is-update', 'is-error');
	if (statusType) {
		statusNode.classList.add(statusType);
	}

	if (releaseUrl && /^https:\/\/github\.com\/smolisso\/nagios-modern-ui\/releases(?:\/|$)/.test(releaseUrl)) {
		var link = document.createElement('a');
		link.href = releaseUrl;
		link.target = '_blank';
		link.rel = 'noopener noreferrer';
		link.textContent = message || '';
		statusNode.textContent = '';
		statusNode.appendChild(link);
		return;
	}

	statusNode.textContent = message || '';
};

window.syncCompactGroupIcons = function () {
    document.querySelectorAll('.navlink, .navgroup-label').forEach(function (control) {
        if (!control.hasAttribute('aria-label') && control.title) control.setAttribute('aria-label', control.title);
    });
};

window.syncActiveNav = function () {
	var links = Array.prototype.slice.call(document.querySelectorAll('.navlink[href]'));
	var groupLabels = Array.prototype.slice.call(document.querySelectorAll('.navgroup-label'));

	links.forEach(function (link) {
		link.classList.remove('is-active');
	});

	groupLabels.forEach(function (label) {
		label.classList.remove('is-active');
	});

	var currentUrl = '';
	try {
		currentUrl = window.parent.frames.main.location.href || '';
	} catch (e) {
		return;
	}

	if (!currentUrl) {
		return;
	}

	var current;
	try {
		current = new URL(currentUrl, window.location.origin);
	} catch (e) {
		return;
	}

	var currentPath = current.pathname;
	var currentParams = current.searchParams;
	var hostsLink = document.querySelector('a[href*="status.cgi?hostgroup=all"][href*="style=hostdetail"]');

	if (
		(
			currentPath.indexOf('/cgi-bin/extinfo.cgi') !== -1 &&
			currentParams.get('type') === '1' &&
			currentParams.get('host')
		) ||
		(
			currentPath.indexOf('/cgi-bin/cmd.cgi') !== -1 &&
			currentParams.get('host') &&
			currentParams.get('host') !== 'all' &&
			!currentParams.get('service')
		) ||
		(
			currentPath.indexOf('/cgi-bin/status.cgi') !== -1 &&
			currentParams.get('host') &&
			currentParams.get('host') !== 'all' &&
			!currentParams.get('servicegroup') &&
			!currentParams.get('hostgroup')
		)
	) {
		if (hostsLink) {
			hostsLink.classList.add('is-active');
		}
		return;
	}

	var bestMatch = null;
	var bestScore = -1;

	links.forEach(function (link) {
		var href = link.getAttribute('href');
		if (!href || href === '#') {
			return;
		}

		var candidate;
		try {
			candidate = new URL(href, window.location.href);
		} catch (e) {
			return;
		}

		if (candidate.pathname !== current.pathname) {
			return;
		}

		var score = 10;
		var candidateParams = Array.from(candidate.searchParams.entries());
		candidateParams.forEach(function (entry) {
			if (currentParams.get(entry[0]) === entry[1]) {
				score += 2;
			}
		});

		if (candidate.search === current.search) {
			score += 20;
		}

		if (score > bestScore) {
			bestScore = score;
			bestMatch = link;
		}
	});

	if (!bestMatch) {
		return;
	}

	bestMatch.classList.add('is-active');
	var parentGroup = bestMatch.closest('.navgroup');
	if (parentGroup) {
		parentGroup.classList.remove('is-collapsed');
		var groupLabel = parentGroup.querySelector('.navgroup-label');
		if (groupLabel) {
			groupLabel.setAttribute('aria-expanded', 'true');
			if (document.body.classList.contains('compact')) {
				groupLabel.classList.add('is-active');
			}
		}
	}
};

document.addEventListener('click', function (event) {
	var toggle = event.target.closest('.navgroup-label');
	if (!toggle) {
		var link = event.target.closest('.navlink');
		if (link) {
			setTimeout(function () {
				if (typeof window.syncActiveNav === 'function') {
					window.syncActiveNav();
				}
			}, 50);
		}
		return;
	}

	var group = toggle.closest('.navgroup');
	if (!group) {
		return;
	}

	var collapsed = group.classList.toggle('is-collapsed');
	toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
	if (typeof window.syncCompactGroupIcons === 'function') {
		window.syncCompactGroupIcons();
	}
});

window.addEventListener('load', function () {
	var themeToggle = document.getElementById('theme-toggle');
	if (themeToggle) {
		themeToggle.addEventListener('click', function () {
			if (!window.NagiosTheme || typeof window.NagiosTheme.toggleTheme !== 'function') {
				return;
			}
			var theme = window.NagiosTheme.toggleTheme();
			window.updateThemeToggle(theme);
			if (window.parent && typeof window.parent.applyThemeToFrames === 'function') {
				window.parent.applyThemeToFrames(theme);
			}
		});
	}

	var checkUpdatesButton = document.getElementById('check-updates-btn');
	var installUpdateButton = document.getElementById('install-update-btn');
	var updateRelease = null;

	function updateResponse(response) {
		return response.json().then(function (payload) {
			if (!response.ok || !payload || !payload.success) {
				throw new Error(payload && payload.error ? payload.error : 'Update request failed (HTTP ' + response.status + ')');
			}
			return payload;
		});
	}

	if (checkUpdatesButton && installUpdateButton) {
		checkUpdatesButton.addEventListener('click', function () {
			checkUpdatesButton.disabled = true;
			installUpdateButton.hidden = true;
			updateRelease = null;
			window.setUpdateStatus('Checking...', null);

			fetch('modern_ui_update.php?action=check', {
				method: 'GET', credentials: 'same-origin', cache: 'no-store'
			})
				.then(updateResponse)
				.then(function (payload) {
					if (payload.update_available) {
						window.setUpdateStatus('Update available: ' + payload.latest_version, 'is-update', payload.release_url || '');
						if (payload.can_update) {
							updateRelease = payload;
							installUpdateButton.hidden = false;
						} else if (payload.update_error) {
							var detail = document.createElement('div');
							detail.textContent = payload.update_error;
							document.getElementById('update-status').appendChild(detail);
						}
						return;
					}
					window.setUpdateStatus('Up to date (' + (payload.current_version || 'n/a') + ')', 'is-ok');
				})
				.catch(function (error) {
					window.setUpdateStatus(error.message, 'is-error');
				})
				.finally(function () {
					checkUpdatesButton.disabled = false;
				});
		});

		installUpdateButton.addEventListener('click', function () {
			if (!updateRelease || !window.confirm('Update Modern UI from ' + updateRelease.current_version + ' to ' + updateRelease.latest_version + '? Local configuration files will be preserved.')) {
				return;
			}
			checkUpdatesButton.disabled = true;
			installUpdateButton.disabled = true;
			window.setUpdateStatus('Downloading and installing... Please wait.', null);
			fetch('modern_ui_update.php?action=install', {
				method: 'POST', credentials: 'same-origin', cache: 'no-store',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded',
					'X-Modern-UI-Token': updateRelease.csrf_token
				},
				body: 'version=' + encodeURIComponent(updateRelease.latest_version)
			})
				.then(updateResponse)
				.then(function (payload) {
					updateRelease = null;
					installUpdateButton.hidden = true;
					var version = document.querySelector('.modern-ui-version');
					if (version) version.textContent = 'Modern UI v ' + payload.current_version;
					window.setUpdateStatus('Updated to ' + payload.current_version + '. Reload the page to use the new version.', 'is-ok');
				})
				.catch(function (error) {
					updateRelease = null;
					installUpdateButton.hidden = true;
					window.setUpdateStatus(error.message + ' Check for updates before retrying.', 'is-error');
				})
				.finally(function () {
					checkUpdatesButton.disabled = false;
					installUpdateButton.disabled = false;
				});
		});
	}

	var initialTheme = (window.NagiosTheme && typeof window.NagiosTheme.getTheme === 'function')
		? window.NagiosTheme.getTheme()
		: 'dark';
	window.updateThemeToggle(initialTheme);

	window.addEventListener('nagios-theme-change', function (event) {
		var theme = event && event.detail ? event.detail.theme : 'dark';
		window.updateThemeToggle(theme);
		if (window.parent && typeof window.parent.applyThemeToFrames === 'function') {
			window.parent.applyThemeToFrames(theme);
		}
	});

	if (typeof window.syncCompactGroupIcons === 'function') {
		window.syncCompactGroupIcons();
	}
	if (typeof window.syncActiveNav === 'function') {
		window.syncActiveNav();
	}
});
</script>

</body>
</html>

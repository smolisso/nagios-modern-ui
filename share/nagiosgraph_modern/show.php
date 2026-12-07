<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/modern_ui_security.inc.php';
modernUiRequireAuthentication(false);

$host = isset($_GET['host']) ? trim((string) $_GET['host']) : '';
$service = isset($_GET['service']) ? trim((string) $_GET['service']) : '';
$range = isset($_GET['range']) ? trim((string) $_GET['range']) : '24h';
if (!in_array($range, ['1h', '6h', '24h', '7d', '30d', '365d'], true)) {
    $range = '24h';
}
$embedMode = isset($_GET['embed']) && $_GET['embed'] === '1';
$hostExtInfoFile = dirname(__DIR__, 2) . '/etc/objects/hostextinfo.cfg';
$hostIconBaseUrl = '/nagios/images/logos/';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function parse_hostextinfo_icons(string $path): array
{
    if (!is_readable($path)) {
        return [];
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return [];
    }

    $icons = [];
    $insideBlock = false;
    $hostNames = [];
    $iconImage = null;

    foreach ($lines as $line) {
        $trimmed = trim($line);

        if ($trimmed === '' || strpos($trimmed, '#') === 0) {
            continue;
        }

        if (strpos($trimmed, 'define hostextinfo') === 0) {
            $insideBlock = true;
            $hostNames = [];
            $iconImage = null;
            continue;
        }

        if (!$insideBlock) {
            continue;
        }

        if ($trimmed === '}') {
            if ($iconImage !== null) {
                foreach ($hostNames as $hostName) {
                    $icons[$hostName] = $iconImage;
                }
            }

            $insideBlock = false;
            $hostNames = [];
            $iconImage = null;
            continue;
        }

        if (preg_match('/^host_name\s+(.+)$/', $trimmed, $matches) === 1) {
            $hostNames = array_values(array_filter(array_map('trim', explode(',', $matches[1]))));
            continue;
        }

        if (preg_match('/^icon_image\s+(.+)$/', $trimmed, $matches) === 1) {
            $iconImage = trim($matches[1]);
        }
    }

    return $icons;
}

function host_icon_url(array $iconMap, string $baseUrl, string $hostName): ?string
{
    if (!isset($iconMap[$hostName]) || $iconMap[$hostName] === '') {
        return null;
    }

    return $baseUrl . rawurlencode($iconMap[$hostName]);
}

$hostIconMap = parse_hostextinfo_icons($hostExtInfoFile);
$hostIconUrl = $host !== '' ? host_icon_url($hostIconMap, $hostIconBaseUrl, $host) : null;
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
<meta charset="utf-8">
<meta name="ROBOTS" content="NOINDEX, NOFOLLOW">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Nagiosgraph Modern</title>
<script src="../stylesheets/theme.js"></script>
<link rel="stylesheet" href="../stylesheets/common.css?v=<?= filemtime(dirname(__DIR__) . '/stylesheets/common.css') ?>">
<link rel="icon" href="../nagios.png" type="image/png">
<style>
    :root {
        --ng-bg: var(--cgi-bg);
        --ng-panel: var(--cgi-panel);
        --ng-panel-soft: var(--cgi-panel-alt);
        --ng-border: var(--cgi-border);
        --ng-text: var(--cgi-text);
        --ng-muted: var(--cgi-muted);
        --ng-muted-2: var(--cgi-muted);
        --ng-link: var(--cgi-link);
        --ng-ok: #6bc497;
        --ng-warn: #e5ca3e;
        --ng-crit: #f88888;
        --ng-shadow: inset 0 1px 0 rgba(128,155,184,.04);
        --ng-radius-xl: 13px;
        --ng-radius-lg: 10px;
        --ng-radius-md: 7px;
        --ng-chart-grid: var(--cgi-border);
        --ng-chart-axis-text: var(--cgi-muted);
        --ng-chart-tooltip-bg: var(--cgi-panel);
    }

    html.light,
    :root[data-theme="light"] {
        --ng-ok: #16794f;
        --ng-warn: #946600;
        --ng-crit: #bf3542;
    }

    * {
        box-sizing: border-box;
    }

    body {
        margin: 0;
        min-height: 100vh;
        color: var(--ng-text);
        font: 13px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif;
        background: var(--ng-bg);
        zoom: .85;
    }

    body.embed {
        min-height: 0;
        overflow: hidden;
        background: var(--ng-bg);
        zoom: 1;
    }

    .page {
        padding: 22px 24px 32px;
    }

    body.embed .page {
        padding: 0;
    }

    .wrap {
        max-width: 1800px;
        margin: 0 auto;
    }

    body.embed .wrap {
        max-width: none;
    }

    .hero,
    .panel {
        background: var(--ng-panel);
        border: 1px solid var(--ng-border);
        border-radius: var(--ng-radius-xl);
        box-shadow: var(--ng-shadow);
    }

    .hero {
        display: grid;
        grid-template-columns: minmax(0, 1.5fr) minmax(260px, 0.7fr);
        gap: 16px;
        padding: 22px;
        margin-bottom: 16px;
        align-items: start;
    }

    .eyebrow {
        color: var(--ng-muted-2);
        font-size: 10px;
        font-weight: 650;
        letter-spacing: 0.16em;
        text-transform: uppercase;
        margin-bottom: 10px;
    }

    h1 {
        margin: 0;
        font-size: clamp(26px, 3vw, 34px);
        font-weight: 650;
        line-height: 1.25;
        letter-spacing: -1.1px;
        overflow-wrap: anywhere;
    }

    .hero p {
        margin: 12px 0 0 0;
        color: var(--ng-muted);
        font-size: 13px;
    }

    .hero-side {
        display: grid;
        gap: 10px;
    }

    .info-card {
        padding: 12px 14px;
        border-radius: var(--ng-radius-lg);
        background: var(--ng-panel-soft);
        border: 1px solid var(--ng-border);
    }

    html.light .info-card,
    :root[data-theme="light"] .info-card {
        border-color: var(--ng-border);
        background: var(--ng-panel-soft);
    }

    .info-label {
        color: var(--ng-muted);
        font-size: 12px;
        margin-bottom: 8px;
        text-transform: uppercase;
        letter-spacing: 0.14em;
    }

    .info-value {
        font-size: 15px;
        font-weight: 600;
        overflow-wrap: anywhere;
    }

    .host-value {
        display: inline-flex;
        align-items: center;
        gap: 10px;
    }

    .host-icon {
        width: 22px;
        height: 22px;
        border-radius: 5px;
        object-fit: contain;
        flex: 0 0 auto;
    }

    .layout {
        display: grid;
        grid-template-columns: minmax(0, 1.8fr) minmax(300px, 0.8fr);
        gap: 16px;
        align-items: start;
    }

    .panel {
        padding: 18px;
    }

    body.embed .panel {
        border-radius: 0;
        border: 0;
        box-shadow: none;
        padding: 10px 12px;
        background: transparent;
    }

    .panel-head {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        align-items: flex-start;
        margin-bottom: 16px;
    }

    .panel-head h2 {
        margin: 0;
        font-size: 15px;
        font-weight: 600;
        letter-spacing: -.15px;
    }

    .panel-head p {
        margin: 8px 0 0 0;
        color: var(--ng-muted);
        font-size: 13px;
    }

    .browser-bar {
        position: relative;
        z-index: 4;
        display: grid;
        grid-template-columns: minmax(180px, 1fr) minmax(180px, 1fr) minmax(220px, 1fr) auto;
        gap: 12px;
        padding: 16px 18px;
        margin-bottom: 16px;
    }

    .browser-field label {
        display: block;
        margin-bottom: 8px;
        color: var(--ng-muted);
        font-size: 12px;
        letter-spacing: 0.16em;
        text-transform: uppercase;
    }

    .browser-field select,
    .browser-field input {
        width: 100%;
        padding: 12px 14px;
        border-radius: 7px;
        border: 1px solid var(--ng-border);
        background: var(--ng-panel-soft);
        color: var(--ng-text);
        font: inherit;
    }

    html.light .browser-field select,
    :root[data-theme="light"] .browser-field select,
    html.light .browser-field input,
    :root[data-theme="light"] .browser-field input {
        border-color: var(--ng-border);
        background: var(--ng-panel-soft);
    }

    .host-search { position: relative; min-width: 0; }
    .host-suggestions {
        position: absolute;
        z-index: 10;
        top: 100%;
        left: 0;
        right: 0;
        max-height: 280px;
        overflow-y: auto;
        margin: 6px 0 0;
        padding: 6px;
        list-style: none;
        border: 1px solid var(--ng-border);
        border-radius: 7px;
        background: var(--ng-panel);
        box-shadow: var(--ng-shadow);
    }
    .host-suggestions [role="option"] {
        padding: 10px;
        border-radius: 8px;
        overflow-wrap: anywhere;
        cursor: pointer;
    }
    .host-suggestions [role="option"]:hover,
    .host-suggestions [aria-selected="true"] { background: var(--ng-panel-soft); }
    .search-status {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
    }

    .browser-action {
        display: flex;
        align-items: flex-end;
    }

    .range-tabs {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .range-tab {
        padding: 9px 12px;
        border-radius: 8px;
        border: 1px solid var(--ng-border);
        background: var(--ng-panel-soft);
        color: var(--ng-text);
        font: 550 12px/1.4 system-ui, sans-serif;
        cursor: pointer;
    }

    html.light .range-tab,
    :root[data-theme="light"] .range-tab {
        border-color: var(--ng-border);
        background: var(--ng-panel-soft);
        color: var(--ng-text);
    }

    :root .range-tab.active {
        color: var(--ng-link);
        border-color: var(--ng-link);
        background: color-mix(in srgb, var(--ng-link) 12%, var(--ng-panel));
        box-shadow: none;
    }

    .toolbar {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
    }

    .ghost-button {
        padding: 9px 12px;
        border-radius: 8px;
        border: 1px solid var(--ng-border);
        background: var(--ng-panel-soft);
        color: var(--ng-text);
        font: 550 12px/1.4 system-ui, sans-serif;
        cursor: pointer;
    }

    html.light .ghost-button,
    :root[data-theme="light"] .ghost-button {
        border-color: var(--ng-border);
        background: var(--ng-panel-soft);
        color: var(--ng-text);
    }

    .ghost-button:disabled {
        opacity: 0.45;
        cursor: default;
    }

    .chart-wrap {
        position: relative;
        border-radius: 10px;
        background: var(--ng-bg);
        border: 1px solid var(--ng-border);
        min-height: 420px;
        overflow: hidden;
    }

    html.light .chart-wrap,
    :root[data-theme="light"] .chart-wrap {
        border-color: var(--ng-border);
    }

    body.embed .chart-wrap {
        min-height: 320px;
        height: auto;
        border-radius: 10px;
    }

    #chart {
        display: block;
        width: 100%;
        height: 420px;
    }

    body.embed #chart {
        min-height: 0;
        height: 320px;
    }

    .brush-layer {
        position: absolute;
        inset: 0;
        z-index: 2;
        cursor: crosshair;
        touch-action: pan-y;
    }

    .brush-selection {
        position: absolute;
        top: 6.6667%;
        bottom: 9.5238%;
        z-index: 2;
        border: 1px solid rgba(95, 208, 159, 0.65);
        background: rgba(95, 208, 159, 0.12);
        pointer-events: none;
        display: none;
    }

    .tooltip {
        position: absolute;
        min-width: 0;
        max-width: calc(100% - 16px);
        overflow-wrap: anywhere;
        padding: 10px 12px;
        border-radius: 12px;
        border: 1px solid var(--ng-border);
        background: var(--ng-chart-tooltip-bg);
        color: var(--ng-text);
        font-size: 12px;
        line-height: 1.45;
        pointer-events: none;
        opacity: 0;
        transform: translateY(6px);
        transition: opacity 120ms ease, transform 120ms ease;
        box-shadow: 0 16px 28px rgba(0, 0, 0, 0.28);
        z-index: 3;
    }

    .tooltip.visible {
        opacity: 1;
        transform: translateY(0);
    }

    .legend {
        display: grid;
        gap: 10px;
    }

    .legend-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 14px;
        border-radius: var(--ng-radius-md);
        border: 1px solid var(--ng-border);
        background: var(--ng-panel-soft);
    }

    html.light .legend-item,
    :root[data-theme="light"] .legend-item {
        border-color: var(--ng-border);
    }

    .legend-left {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .legend-color {
        width: 12px;
        height: 12px;
        border-radius: 8px;
        flex: 0 0 auto;
    }

    .legend-name {
        overflow-wrap: anywhere;
        font-size: 13px;
        font-weight: 600;
    }

    .legend-toggle {
        margin-left: auto;
        cursor: pointer;
    }

    .legend-checkbox {
        accent-color: var(--ng-ok);
    }

    .stats {
        display: grid;
        gap: 10px;
    }

    .stat-card {
        padding: 12px 14px;
        border-radius: var(--ng-radius-md);
        border: 1px solid var(--ng-border);
        background: var(--ng-panel-soft);
    }

    html.light .stat-card,
    :root[data-theme="light"] .stat-card {
        border-color: var(--ng-border);
    }

    .stat-name {
        color: var(--ng-muted);
        font-size: 12px;
        margin-bottom: 8px;
        text-transform: uppercase;
        letter-spacing: .04em;
        overflow-wrap: anywhere;
    }

    .stat-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px 14px;
    }

    .stat-line {
        color: var(--ng-muted);
        font-size: 13px;
    }

    .stat-line strong {
        display: block;
        color: var(--ng-text);
        font-size: 16px;
        margin-top: 2px;
    }

    .empty {
        padding: 24px;
        border-radius: 10px;
        color: var(--ng-muted);
        border: 1px dashed var(--ng-border);
        background: var(--ng-panel-soft);
    }

    html.light .empty,
    :root[data-theme="light"] .empty {
        border-color: var(--ng-border);
        background: var(--ng-panel-soft);
    }

    body.embed .empty {
        margin-top: 8px;
        padding: 10px 12px;
        border-radius: 7px;
    }

    .chart-gap-note {
        margin: 10px 0 0;
        color: var(--ng-muted);
        font-size: 12px;
    }

    .error {
        color: var(--ng-crit);
    }

    @media (max-width: 1100px) {
        .hero,
        .layout,
        .browser-bar {
            grid-template-columns: 1fr;
        }
    }

    :is(button, input, select):focus-visible {
        outline: 2px solid var(--ng-link);
        outline-offset: 3px;
    }
    :is(.range-tab, .ghost-button):hover:not(:disabled) {
        border-color: var(--ng-link);
    }
    :is(.hero, .panel, .browser-field, .panel-head > div) { min-width: 0; }
    .panel-head { flex-wrap: wrap; }
    .panel-head > div:first-child { flex: 1 1 240px; }
    .toolbar { flex: 0 1 auto; }

    @media (max-width: 768px) {
        body { zoom: 1; }
    }

    @media (max-width: 720px) {
        .page {
            padding: 12px;
        }

        h1 {
            font-size: 28px;
        }

        #chart,
        .chart-wrap {
            min-height: 320px;
            height: 320px;
        }
    }
    body.embed .embed-head {
        display: flex;
        justify-content: flex-start;
        gap: 12px;
        align-items: center;
        margin-bottom: 8px;
    }

    body.embed .embed-title {
        min-width: 0;
    }

    body.embed .embed-title strong {
        display: block;
        color: var(--ng-text);
        font-size: 13px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    body.embed .embed-title span {
        display: block;
        margin-top: 2px;
        color: var(--ng-muted);
        font-size: 12px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    body.embed .range-tabs,
    body.embed .panel-head,
    body.embed .hero,
    body.embed .layout > div:last-child {
        display: none;
    }
</style>
</head>
<body class="modern-graphs<?= $embedMode ? ' embed' : '' ?>">
<div class="page">
    <div class="wrap">
        <?php if ($embedMode): ?>
            <section class="panel">
                <div class="embed-head">
                    <div class="embed-title">
                        <strong><?= h($service !== '' ? $service : 'Service Graph') ?></strong>
                        <span><?= h($host !== '' ? $host : 'n/a') ?></span>
                    </div>
                </div>
                <div class="chart-wrap">
                    <svg id="chart" viewBox="0 0 980 420" preserveAspectRatio="none" aria-hidden="true"></svg>
                    <div id="brush-layer" class="brush-layer"></div>
                    <div id="brush-selection" class="brush-selection"></div>
                    <div id="tooltip" class="tooltip"></div>
                </div>
                <p id="chart-gap-note" class="chart-gap-note" hidden>Faint dashed links bridge brief gaps between available samples.</p>
                <div id="chart-empty" class="empty" style="display:none;"></div>
            </section>
        <?php else: ?>
        <section class="panel browser-bar">
            <div class="browser-field">
                <label for="host-select">Host</label>
                <select id="host-select">
                    <option value="">Select host</option>
                </select>
            </div>
            <div class="browser-field host-search" id="host-search-field" hidden>
                <label for="host-search">Search host</label>
                <input id="host-search" type="search" disabled placeholder="Type part of a host name…"
                       autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list"
                       aria-expanded="false" aria-controls="host-suggestions" aria-describedby="host-search-status">
                <ul class="host-suggestions" id="host-suggestions" role="listbox" aria-label="Matching hosts" hidden></ul>
                <span class="search-status" id="host-search-status" role="status" aria-live="polite"></span>
            </div>
            <div class="browser-field">
                <label for="service-select">Service</label>
                <select id="service-select" disabled>
                    <option value="">Select service</option>
                </select>
            </div>
            <div class="browser-action">
                <button id="update-graph" class="ghost-button">Update Graphs</button>
            </div>
        </section>

        <section class="hero">
            <div>
                <div class="eyebrow">Monitoring / Performance</div>
                <h1 id="hero-service-title"><?= h($service !== '' ? $service : 'Service Graph') ?></h1>
                <p id="hero-host-subtitle"><?= h($host !== '' ? 'Host: ' . $host : 'Select a host and service to render the graph.') ?></p>
            </div>
            <div class="hero-side">
                <div class="info-card">
                    <div class="info-label">Selected host</div>
                    <div class="info-value host-value">
                        <img
                            id="selected-host-icon"
                            class="host-icon"
                            src="<?= h($hostIconUrl ?? '') ?>"
                            alt=""
                            style="<?= $hostIconUrl === null ? 'display:none;' : '' ?>"
                        >
                        <span id="selected-host-label"><?= h($host !== '' ? $host : 'n/a') ?></span>
                    </div>
                </div>
                <div class="info-card">
                    <div class="info-label">Selected service</div>
                    <div id="selected-service-label" class="info-value"><?= h($service !== '' ? $service : 'n/a') ?></div>
                </div>
            </div>
        </section>

        <div class="layout">
            <section class="panel">
                <div class="panel-head">
                    <div>
                        <h2>Performance graph</h2>
                        <p>Drag across the chart to zoom into a time range.</p>
                    </div>
                    <div class="toolbar">
                        <div class="range-tabs" id="range-tabs">
                            <?php foreach (['1h', '6h', '24h', '7d', '30d', '365d'] as $tab): ?>
                                <button class="range-tab<?= $tab === $range ? ' active' : '' ?>" data-range="<?= h($tab) ?>"><?= h($tab) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <button id="reset-zoom" class="ghost-button" disabled>Reset Zoom</button>
                    </div>
                </div>
                <div class="chart-wrap">
                    <svg id="chart" viewBox="0 0 980 420" preserveAspectRatio="none" aria-hidden="true"></svg>
                    <div id="brush-layer" class="brush-layer"></div>
                    <div id="brush-selection" class="brush-selection"></div>
                    <div id="tooltip" class="tooltip"></div>
                </div>
                <p id="chart-gap-note" class="chart-gap-note" hidden>Faint dashed links bridge brief gaps between available samples.</p>
                <div id="chart-empty" class="empty" style="display:none;"></div>
            </section>

            <div class="graph-sidebar" style="display:grid; gap:16px; min-width:0;">
                <section class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Series</h2>
                            <p>Toggle individual metrics on and off.</p>
                        </div>
                    </div>
                    <div id="legend" class="legend"></div>
                </section>

                <section class="panel">
                    <div class="panel-head">
                        <div>
                            <h2>Summary</h2>
                            <p>Current and aggregated values for visible series.</p>
                        </div>
                    </div>
                    <div id="stats" class="stats"></div>
                </section>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
const state = {
    host: <?= json_encode($host) ?>,
    service: <?= json_encode($service) ?>,
    range: <?= json_encode($range) ?>,
    data: null,
    hidden: new Set(),
    colors: new Map(),
    selectionKey: null,
    requestId: 0,
    servicesRequestId: 0,
};

const palette = [
    '#5fd09f',
    '#6caef7',
    '#f3c65d',
    '#ff8f98',
    '#b594ff',
    '#69d2e7',
    '#fca86d',
];

const chart = document.getElementById('chart');
const tooltip = document.getElementById('tooltip');
const legend = document.getElementById('legend');
const stats = document.getElementById('stats');
const empty = document.getElementById('chart-empty');
const gapNote = document.getElementById('chart-gap-note');
const brushLayer = document.getElementById('brush-layer');
const brushSelection = document.getElementById('brush-selection');
const resetZoomButton = document.getElementById('reset-zoom');
const hostSelect = document.getElementById('host-select');
const serviceSelect = document.getElementById('service-select');
const updateGraphButton = document.getElementById('update-graph');
const selectedHostLabel = document.getElementById('selected-host-label');
const selectedServiceLabel = document.getElementById('selected-service-label');
const selectedHostIcon = document.getElementById('selected-host-icon');
const heroServiceTitle = document.getElementById('hero-service-title');
const heroHostSubtitle = document.getElementById('hero-host-subtitle');
const hostIconMap = <?= json_encode($hostIconMap, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
const hostIconBaseUrl = <?= json_encode($hostIconBaseUrl, JSON_UNESCAPED_SLASHES) ?>;
const CHART_DIMENSIONS = {
    width: 980,
    height: 420,
    margin: { top: 28, right: 22, bottom: 40, left: 70 },
};
state.zoom = null;
state.zoomHistory = [];
state.viewport = null;
state.brush = null;
state.valueFormatter = null;

function metricLooksLikeBytes(name) {
    const value = (name || '').toLowerCase();
    return [
        'octet',
        'byte',
        'bytes',
        'space',
        'memory',
        'swap',
        'partition',
        'disk',
        'storage',
        'size'
    ].some((token) => value.includes(token));
}

function computeBounds(seriesList) {
    const values = [];

    seriesList.forEach((series) => {
        series.points.forEach((point) => {
            if (point.value !== null) {
                values.push(point.value);
            }
        });
    });

    if (!values.length) {
        return { min: 0, max: 1, span: 1 };
    }

    let min = values.reduce((a, b) => Math.min(a, b), Infinity);
    let max = values.reduce((a, b) => Math.max(a, b), -Infinity);

    if (Math.abs(max - min) < 0.0001) {
        min -= 1;
        max += 1;
    } else {
        const padding = (max - min) * 0.12;
        min -= padding;
        max += padding;
    }

    return { min, max, span: Math.max(0.0001, max - min) };
}

function createValueFormatter(seriesList, bounds) {
    const byteSeries = metricLooksLikeBytes(state.service) || seriesList.some((series) => metricLooksLikeBytes(series.metric));

    if (byteSeries) {
        const units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];

        return {
            format(value) {
                if (value === null || Number.isNaN(value)) {
                    return 'n/a';
                }

                let scaled = Math.abs(value);
                let unitIndex = 0;

                while (scaled >= 1024 && unitIndex < units.length - 1) {
                    scaled /= 1024;
                    unitIndex++;
                }

                const signed = value < 0 ? -scaled : scaled;
                let scaledSpan = bounds && bounds.span ? bounds.span : 0;
                let spanUnitIndex = 0;
                while (scaledSpan >= 1024 && spanUnitIndex < units.length - 1) {
                    scaledSpan /= 1024;
                    spanUnitIndex++;
                }

                let decimals = Math.abs(signed) >= 100 ? 1 : (Math.abs(signed) >= 10 ? 2 : 3);
                if (spanUnitIndex === unitIndex) {
                    if (scaledSpan < 0.1) {
                        decimals = Math.max(decimals, 4);
                    } else if (scaledSpan < 1) {
                        decimals = Math.max(decimals, 3);
                    }
                }
                return `${signed.toFixed(decimals)} ${units[unitIndex]}`;
            },
        };
    }

    return {
        format(value) {
            if (value === null || Number.isNaN(value)) {
                return 'n/a';
            }

            if (Math.abs(value) >= 1000) {
                return value.toFixed(1);
            }

            if (Math.abs(value) >= 100) {
                return value.toFixed(1);
            }

            if (Math.abs(value) >= 10) {
                return value.toFixed(2);
            }

            return value.toFixed(3);
        },
    };
}

function formatValue(value) {
    if (state.valueFormatter) {
        return state.valueFormatter.format(value);
    }

    if (value === null || Number.isNaN(value)) {
        return 'n/a';
    }

    if (Math.abs(value) >= 1000) {
        return value.toFixed(1);
    }

    if (Math.abs(value) >= 100) {
        return value.toFixed(1);
    }

    if (Math.abs(value) >= 10) {
        return value.toFixed(2);
    }

    return value.toFixed(3);
}

function formatTimestamp(epoch) {
    const date = new Date(epoch * 1000);
    return new Intl.DateTimeFormat('en-GB', {
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit'
    }).format(date);
}

function buildUrl() {
    const params = new URLSearchParams({
        host: state.host,
        service: state.service,
        range: state.range,
    });

    return `data.php?${params.toString()}`;
}

function updateSelectionLabels() {
    if (selectedHostLabel) {
        selectedHostLabel.textContent = state.host || 'n/a';
    }

    if (selectedServiceLabel) {
        selectedServiceLabel.textContent = state.service || 'n/a';
    }

    if (selectedHostIcon) {
        const icon = state.host && hostIconMap[state.host] ? `${hostIconBaseUrl}${encodeURIComponent(hostIconMap[state.host])}` : '';
        if (icon) {
            selectedHostIcon.src = icon;
            selectedHostIcon.style.display = '';
        } else {
            selectedHostIcon.removeAttribute('src');
            selectedHostIcon.style.display = 'none';
        }
    }
}

function updateHeroLabels() {
    if (heroServiceTitle) {
        heroServiceTitle.textContent = state.service || 'Service Graph';
    }

    if (heroHostSubtitle) {
        heroHostSubtitle.textContent = state.host ? `Host: ${state.host}` : 'Select a host and service to render the graph.';
    }
}

async function loadHosts() {
    if (!hostSelect) {
        return;
    }

    const response = await fetch('data.php?list=hosts', { credentials: 'same-origin' });
    const payload = await response.json();
    if (!response.ok || payload.error) throw new Error(payload.error || 'Unable to load hosts.');
    const hosts = payload.hosts || [];

    hostSelect.innerHTML = '<option value="">Select host</option>';
    hosts.forEach((host) => {
        const option = document.createElement('option');
        option.value = host;
        option.textContent = host;
        if (host === state.host) {
            option.selected = true;
        }
        hostSelect.appendChild(option);
    });
}

function setupHostSearch() {
    const select = hostSelect;
    const input = document.getElementById('host-search');
    if (!select || !input) return;
    const list = document.getElementById('host-suggestions');
    const status = document.getElementById('host-search-status');
    const hosts = Array.from(select.options, option => option.value).filter(Boolean);
    let matches = [];
    let active = -1;

    document.getElementById('host-search-field').hidden = false;
    input.disabled = false;

    function close() {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    }

    function showMatches() {
        const query = input.value.trim().toLowerCase();
        matches = query ? hosts.filter(host => host.toLowerCase().includes(query)) : [];
        list.replaceChildren();
        close();
        matches.forEach((host, index) => {
            const option = document.createElement('li');
            option.id = 'host-suggestion-' + index;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.textContent = host;
            option.addEventListener('pointerdown', event => event.preventDefault());
            option.addEventListener('click', () => choose(host));
            list.appendChild(option);
        });
        list.hidden = matches.length === 0;
        input.setAttribute('aria-expanded', String(matches.length > 0));
        status.textContent = !query ? '' : matches.length
            ? matches.length + ' matching hosts. Use arrow keys to select and Enter to open.'
            : 'No matching hosts.';
    }

    function choose(host) {
        select.value = host;
        input.setCustomValidity('');
        close();
        select.dispatchEvent(new Event('change'));
        input.value = host;
    }

    input.addEventListener('input', () => {
        input.setCustomValidity('');
        showMatches();
    });
    input.addEventListener('focus', showMatches);
    input.addEventListener('blur', close);
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (list.hidden) showMatches();
            if (!matches.length) return;
            active = active < 0 ? (event.key === 'ArrowDown' ? 0 : matches.length - 1)
                : (active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length;
            Array.from(list.children).forEach((option, index) => {
                option.setAttribute('aria-selected', String(index === active));
            });
            const option = list.children[active];
            input.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        } else if (event.key === 'Enter' && active >= 0 && !list.hidden) {
            event.preventDefault();
            choose(matches[active]);
        }
    });
    select.addEventListener('change', () => {
        input.value = '';
        input.setCustomValidity('');
        status.textContent = '';
        close();
    });
    function resolveSearch() {
        const query = input.value.trim().toLowerCase();
        if (!query) return true;
        const exact = hosts.find(host => host.toLowerCase() === query);
        const candidates = hosts.filter(host => host.toLowerCase().includes(query));
        if (exact || candidates.length === 1) {
            const host = exact || candidates[0];
            if (select.value !== host) {
                choose(host);
                return false;
            }
            close();
            return true;
        }
        input.setCustomValidity(candidates.length ? 'Select a host from the suggestions.' : 'No matching hosts.');
        input.reportValidity();
        return false;
    }
    input.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.defaultPrevented) {
            event.preventDefault();
            resolveSearch();
        }
    });
    updateGraphButton.addEventListener('click', event => {
        if (!resolveSearch()) event.stopImmediatePropagation();
    }, true);
}

async function loadServices(selectedHost) {
    const requestId = ++state.servicesRequestId;
    if (!serviceSelect) {
        return;
    }

    if (!selectedHost) {
        serviceSelect.innerHTML = '<option value="">Select service</option>';
        serviceSelect.disabled = true;
        return;
    }

    serviceSelect.disabled = true;
    serviceSelect.innerHTML = '<option value="">Loading services…</option>';
    const params = new URLSearchParams({ list: 'services', host: selectedHost });
    const response = await fetch(`data.php?${params.toString()}`, { credentials: 'same-origin' });
    const payload = await response.json();
    if (requestId !== state.servicesRequestId || selectedHost !== state.host) return;
    if (!response.ok || payload.error) throw new Error(payload.error || 'Unable to load services.');
    const services = payload.services || [];

    serviceSelect.innerHTML = '<option value="">Select service</option>';
    services.forEach((service) => {
        const option = document.createElement('option');
        option.value = service;
        option.textContent = service;
        if (service === state.service) {
            option.selected = true;
        }
        serviceSelect.appendChild(option);
    });
    serviceSelect.disabled = false;
}

async function loadData() {
    const requestId = ++state.requestId;
    const selectionKey = JSON.stringify([state.host, state.service]);
    if (selectionKey !== state.selectionKey) {
        state.hidden.clear();
        state.colors.clear();
        state.selectionKey = selectionKey;
    }
    state.data = null;
    state.viewport = null;
    gapNote.hidden = true;
    tooltip.classList.remove('visible');
    chart.innerHTML = '';
    if (legend) legend.replaceChildren();
    if (stats) stats.replaceChildren();
    if (!state.host || !state.service) {
        empty.style.display = 'block';
        empty.classList.remove('error');
        empty.textContent = 'Select a host and a service to render the graph.';
        chart.innerHTML = '';
        if (legend) {
            legend.innerHTML = '';
        }
        if (stats) {
            stats.innerHTML = '';
        }
        return;
    }

    empty.style.display = 'block';
    empty.classList.remove('error');
    empty.textContent = 'Loading graph…';
    try {
        const response = await fetch(buildUrl(), { credentials: 'same-origin' });
        const payload = await response.json();

        if (requestId !== state.requestId) return;
        if (!response.ok || payload.error) {
            throw new Error(payload.error || 'Unable to load graph data.');
        }

        state.data = payload;
        payload.series.forEach(seriesColor);
        render();
    } catch (error) {
        if (requestId !== state.requestId) return;
        state.data = null;
        state.viewport = null;
        empty.style.display = 'block';
        empty.classList.add('error');
        empty.textContent = error.message;
        chart.innerHTML = '';
        if (legend) legend.innerHTML = '';
        if (stats) stats.innerHTML = '';
    }
}

function visibleSeries() {
    if (!state.data) {
        return [];
    }

    return state.data.series.filter((series) => !state.hidden.has(series.metric_key));
}

function zoomedSeries() {
    return visibleSeries().map((series) => {
        const points = state.zoom
            ? series.points.filter((point) => point.timestamp >= state.zoom.start && point.timestamp <= state.zoom.end)
            : series.points.slice();

        return {
            ...series,
            points,
            stats: series_stats(points),
        };
    }).filter((series) => series.points.length > 0);
}

function series_stats(points) {
    const values = points
        .filter((point) => point.value !== null)
        .map((point) => Number(point.value));

    if (!values.length) {
        return { current: null, avg: null, min: null, max: null };
    }

    return {
        current: points.length ? points[points.length - 1].value : null,
        avg: values.reduce((sum, value) => sum + value, 0) / values.length,
        min: Math.min(...values),
        max: Math.max(...values),
    };
}

function renderLegend() {
    if (!state.data || !legend) {
        return;
    }

    legend.innerHTML = '';

    state.data.series.forEach((series, index) => {
        const row = document.createElement('label');
        row.className = 'legend-item';

        const left = document.createElement('div');
        left.className = 'legend-left';

        const color = document.createElement('span');
        color.className = 'legend-color';
        color.style.backgroundColor = seriesColor(series, index);

        const name = document.createElement('div');
        name.className = 'legend-name';
        name.textContent = series.metric;

        left.appendChild(color);
        left.appendChild(name);

        const toggle = document.createElement('span');
        toggle.className = 'legend-toggle';

        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.className = 'legend-checkbox';
        checkbox.checked = !state.hidden.has(series.metric_key);
        checkbox.addEventListener('change', () => {
            if (checkbox.checked) {
                state.hidden.delete(series.metric_key);
            } else {
                state.hidden.add(series.metric_key);
            }
            render();
        });

        toggle.appendChild(checkbox);
        row.appendChild(left);
        row.appendChild(toggle);
        legend.appendChild(row);
    });
}

function renderStats() {
    if (!state.data || !stats) {
        return;
    }

    stats.innerHTML = '';

    zoomedSeries().forEach((series, index) => {
        const card = document.createElement('div');
        card.className = 'stat-card';

        const title = document.createElement('div');
        title.className = 'stat-name';
        title.textContent = series.metric;
        title.style.color = seriesColor(series, index);

        const grid = document.createElement('div');
        grid.className = 'stat-grid';

        const fields = [
            ['Current', series.stats.current],
            ['Average', series.stats.avg],
            ['Min', series.stats.min],
            ['Max', series.stats.max],
        ];

        fields.forEach(([label, value]) => {
            const line = document.createElement('div');
            line.className = 'stat-line';
            line.innerHTML = `${label}<strong>${formatValue(value)}</strong>`;
            grid.appendChild(line);
        });

        card.appendChild(title);
        card.appendChild(grid);
        stats.appendChild(card);
    });
}

function seriesColor(series) {
    if (series.series_type === 'threshold') {
        if (series.threshold_kind === 'crit' || series.threshold_kind === 'critical') {
            return '#ff8f98';
        }

        if (series.threshold_kind === 'warn' || series.threshold_kind === 'warning') {
            return '#f3c65d';
        }
    }

    if (!state.colors.has(series.metric_key)) {
        state.colors.set(series.metric_key, palette[state.colors.size % palette.length]);
    }
    return state.colors.get(series.metric_key);
}

// Use the original sampling cadence even while zoomed into a sparse interval.
function chartSegments(series) {
    const source = state.data.series.find(item => item.metric_key === series.metric_key) || series;
    const intervals = source.points.slice(1).map((point, index) => point.timestamp - source.points[index].timestamp)
        .filter(interval => interval > 0).sort((a, b) => a - b);
    const cadence = intervals.length ? intervals[Math.floor(intervals.length / 2)] : 0;
    const gapLimit = Math.min(cadence * 3, (state.data.end - state.data.start) * 0.05);
    const segments = [];
    const bridges = [];
    let segment = [];
    let previous = null;
    let missing = false;
    for (const point of series.points) {
        if (point.value === null) {
            missing = true;
            continue;
        }
        if (previous && (missing || point.timestamp - previous.timestamp > cadence * 3)) {
            if (segment.length) segments.push(segment);
            segment = [];
            if (point.timestamp - previous.timestamp <= gapLimit) bridges.push([previous, point]);
        }
        segment.push(point);
        previous = point;
        missing = false;
    }
    if (segment.length) segments.push(segment);
    return { segments, bridges };
}

function renderChart() {
    gapNote.hidden = true;
    tooltip.classList.remove('visible');
    state.viewport = null;
    if (resetZoomButton) resetZoomButton.disabled = state.zoom === null;
    const seriesList = zoomedSeries();

    if (!seriesList.length || !seriesList.some(series => series.points.some(point => point.value !== null))) {
        empty.style.display = 'block';
        empty.classList.remove('error');
        empty.textContent = !visibleSeries().length
            ? 'No visible data series. Enable at least one series to render the graph.'
            : 'No samples are available in this time range.';
        chart.innerHTML = '';
        return;
    }

    empty.style.display = 'none';

    const width = CHART_DIMENSIONS.width;
    const height = CHART_DIMENSIONS.height;
    const margin = CHART_DIMENSIONS.margin;
    const innerWidth = width - margin.left - margin.right;
    const innerHeight = height - margin.top - margin.bottom;
    const bounds = computeBounds(seriesList);

    const minTs = state.zoom ? state.zoom.start : state.data.start;
    const maxTs = state.zoom ? state.zoom.end : state.data.end;
    const tsSpan = Math.max(1, maxTs - minTs);
    const valSpan = Math.max(0.0001, bounds.span);

    const x = (timestamp) => margin.left + ((timestamp - minTs) / tsSpan) * innerWidth;
    const y = (value) => margin.top + (1 - ((value - bounds.min) / valSpan)) * innerHeight;
    state.viewport = { minTs, maxTs, width, innerWidth, margin };
    if (resetZoomButton) {
        resetZoomButton.disabled = state.zoom === null && state.zoomHistory.length === 0;
    }

    const gridTicks = 5;
    const computedStyle = getComputedStyle(document.documentElement);
    const chartGridColor = (computedStyle.getPropertyValue('--ng-chart-grid') || 'rgba(115, 135, 161, 0.18)').trim();
    const chartAxisTextColor = (computedStyle.getPropertyValue('--ng-chart-axis-text') || '#8092ab').trim();
    let svg = '';

    for (let i = 0; i <= gridTicks; i++) {
        const ratio = i / gridTicks;
        const tickValue = bounds.max - (valSpan * ratio);
        const py = margin.top + ratio * innerHeight;

        svg += `<line x1="${margin.left}" y1="${py}" x2="${width - margin.right}" y2="${py}" stroke="${chartGridColor}" stroke-width="1" />`;
        svg += `<text x="${margin.left - 12}" y="${py + 4}" fill="${chartAxisTextColor}" font-size="12" text-anchor="end">${formatValue(tickValue)}</text>`;
    }

    const xTicks = 5;
    for (let i = 0; i <= xTicks; i++) {
        const ratio = i / xTicks;
        const tickTs = Math.round(minTs + tsSpan * ratio);
        const px = margin.left + ratio * innerWidth;

        svg += `<text x="${px}" y="${height - 14}" fill="${chartAxisTextColor}" font-size="12" text-anchor="${i === 0 ? 'start' : i === xTicks ? 'end' : 'middle'}">${formatTimestamp(tickTs)}</text>`;
    }

    seriesList.forEach((series, index) => {
        const color = seriesColor(series, index);
        const strokeWidth = series.series_type === 'threshold' ? 1.8 : 2.4;
        const strokeDash = series.series_type === 'threshold' ? '6 6' : '';
        const strokeOpacity = series.series_type === 'threshold' ? '0.9' : '1';
        const { segments, bridges } = chartSegments(series);
        const coordinates = points => points.map(point => `${x(point.timestamp)},${y(point.value)}`).join(' ');
        const linked = new Set(bridges.flat());
        bridges.forEach(points => {
            gapNote.hidden = false;
            svg += `<polyline class="gap-bridge" fill="none" stroke="${color}" stroke-width="${strokeWidth}" stroke-dasharray="3 5" stroke-opacity="0.45" points="${coordinates(points)}" />`;
        });
        segments.forEach(points => {
            if (points.length > 1) {
                svg += `<polyline fill="none" stroke="${color}" stroke-width="${strokeWidth}" stroke-linejoin="round" stroke-linecap="round" stroke-dasharray="${strokeDash}" stroke-opacity="${strokeOpacity}" points="${coordinates(points)}" />`;
            } else if (!linked.has(points[0])) {
                svg += `<circle cx="${x(points[0].timestamp)}" cy="${y(points[0].value)}" r="2.5" fill="${color}" />`;
            }
        });

        series.points.forEach((point) => {
            if (point.value === null) {
                return;
            }

            const cx = x(point.timestamp);
            const cy = y(point.value);
            const safeMetric = series.metric
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');

            const radius = series.series_type === 'threshold' ? 4 : 5;
            svg += `<circle class="hover-point" cx="${cx}" cy="${cy}" r="${radius}" fill="${color}" fill-opacity="0" stroke="transparent" data-metric="${safeMetric}" data-value="${point.value}" data-ts="${point.timestamp}" />`;
        });
    });

    chart.innerHTML = svg;

}

// The brush overlay owns pointer input, including hovering over scaled SVG points.
function showTooltip(event) {
    tooltip.classList.remove('visible');
    chart.querySelectorAll('.hover-point[fill-opacity="1"]').forEach(node => node.setAttribute('fill-opacity', '0'));
    if (state.brush) return;
    const rect = chart.getBoundingClientRect();
    let nearest = null;
    let distance = 14;
    chart.querySelectorAll('.hover-point').forEach(node => {
        const px = rect.left + Number(node.getAttribute('cx')) / CHART_DIMENSIONS.width * rect.width;
        const py = rect.top + Number(node.getAttribute('cy')) / CHART_DIMENSIONS.height * rect.height;
        const delta = Math.hypot(event.clientX - px, event.clientY - py);
        if (delta < distance) { nearest = node; distance = delta; }
    });
    if (!nearest) return;
    tooltip.replaceChildren();
    [nearest.dataset.metric, formatValue(Number(nearest.dataset.value)), formatTimestamp(Number(nearest.dataset.ts))].forEach((value, index) => {
        const row = document.createElement('div');
        const text = document.createElement(index === 0 ? 'strong' : 'span');
        text.textContent = value;
        row.appendChild(text);
        tooltip.appendChild(row);
    });
    const hostRect = chart.parentElement.getBoundingClientRect();
    const scaleX = hostRect.width / chart.parentElement.offsetWidth;
    const scaleY = hostRect.height / chart.parentElement.offsetHeight;
    const left = (event.clientX - hostRect.left) / scaleX + 12;
    const top = (event.clientY - hostRect.top) / scaleY - tooltip.offsetHeight - 12;
    tooltip.style.left = `${Math.max(8, Math.min(left, chart.parentElement.clientWidth - tooltip.offsetWidth - 8))}px`;
    tooltip.style.top = `${Math.max(8, Math.min(top, chart.parentElement.clientHeight - tooltip.offsetHeight - 8))}px`;
    tooltip.classList.add('visible');
    nearest.setAttribute('fill-opacity', '1');
}
brushLayer.addEventListener('pointermove', showTooltip);
brushLayer.addEventListener('pointerleave', () => tooltip.classList.remove('visible'));
new MutationObserver(() => { if (state.data) render(); }).observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'data-theme'] });

function render() {
    const seriesList = zoomedSeries();
    const bounds = computeBounds(seriesList);
    state.valueFormatter = createValueFormatter(seriesList, bounds);
    renderLegend();
    renderStats();
    renderChart();
}

function brushClientX(clientX) {
    const rect = brushLayer.getBoundingClientRect();
    const width = brushLayer.clientWidth;
    const x = (clientX - rect.left) / Math.max(1, rect.width) * width;
    const plotLeft = (CHART_DIMENSIONS.margin.left / CHART_DIMENSIONS.width) * width;
    const plotRight = width - ((CHART_DIMENSIONS.margin.right / CHART_DIMENSIONS.width) * width);

    return Math.max(plotLeft, Math.min(plotRight, x));
}

function brushToTimestamp(clientX) {
    return brushXToTimestamp(brushClientX(clientX));
}

function brushXToTimestamp(x) {
    if (!state.viewport) {
        return null;
    }

    const width = brushLayer.clientWidth;
    const plotLeft = (CHART_DIMENSIONS.margin.left / CHART_DIMENSIONS.width) * width;
    const plotWidth = width - plotLeft - ((CHART_DIMENSIONS.margin.right / CHART_DIMENSIONS.width) * width);
    const relative = (x - plotLeft) / Math.max(1, plotWidth);

    return Math.round(state.viewport.minTs + ((state.viewport.maxTs - state.viewport.minTs) * relative));
}

brushLayer.addEventListener('pointerdown', (event) => {
    if (event.button !== 0) return;
    tooltip.classList.remove('visible');
    if (!state.viewport) {
        return;
    }

    const startX = brushClientX(event.clientX);
    state.brush = { startX, endX: startX };
    brushSelection.style.display = 'block';
    brushSelection.style.left = `${startX}px`;
    brushSelection.style.width = '0px';
});

window.addEventListener('pointermove', (event) => {
    if (!state.brush) {
        return;
    }

    const endX = brushClientX(event.clientX);
    state.brush.endX = endX;

    const left = Math.min(state.brush.startX, endX);
    const width = Math.abs(endX - state.brush.startX);

    brushSelection.style.left = `${left}px`;
    brushSelection.style.width = `${width}px`;
});

window.addEventListener('pointerup', (event) => {
    if (!state.brush) {
        return;
    }

    const endX = brushClientX(event.clientX);
    const width = Math.abs(endX - state.brush.startX);
    brushSelection.style.display = 'none';

    if (width >= 18) {
        const leftX = Math.min(state.brush.startX, endX);
        const rightX = Math.max(state.brush.startX, endX);
        const startTs = brushXToTimestamp(leftX);
        const endTs = brushXToTimestamp(rightX);

        if (startTs !== null && endTs !== null && endTs > startTs) {
            state.zoomHistory.push(state.zoom ? { ...state.zoom } : null);
            state.zoom = { start: startTs, end: endTs };
            render();
        }
    }

    state.brush = null;
});

window.addEventListener('pointercancel', () => { state.brush = null; brushSelection.style.display = 'none'; });

if (resetZoomButton) {
    resetZoomButton.addEventListener('click', () => {
        state.zoom = null;
        state.zoomHistory = [];
        render();
    });
}

brushLayer.addEventListener('contextmenu', (event) => {
    event.preventDefault();

    if (state.zoomHistory.length > 0) {
        state.zoom = state.zoomHistory.pop();
    } else {
        state.zoom = null;
    }

    render();
});

document.querySelectorAll('.range-tab').forEach((button) => {
    button.addEventListener('click', () => {
        state.range = button.dataset.range;
        state.zoom = null;
        state.zoomHistory = [];
        state.brush = null;
        brushSelection.style.display = 'none';
        document.querySelectorAll('.range-tab').forEach((item) => item.classList.remove('active'));
        button.classList.add('active');

        const url = new URL(window.location.href);
        url.searchParams.set('range', state.range);
        window.history.replaceState({}, '', url.toString());
        loadData();
    });
});

if (hostSelect) {
    hostSelect.addEventListener('change', async () => {
        state.host = hostSelect.value;
        state.service = '';
        state.zoom = null;
        state.zoomHistory = [];
        updateSelectionLabels();
        updateHeroLabels();
        loadData();
        const selectedHost = state.host;
        try { await loadServices(selectedHost); } catch (error) {
            if (selectedHost !== state.host) return;
            empty.style.display = 'block';
            empty.classList.add('error');
            empty.textContent = error.message;
        }
        if (selectedHost !== state.host) return;
        const url = new URL(window.location.href);
        if (state.host) {
            url.searchParams.set('host', state.host);
        } else {
            url.searchParams.delete('host');
        }
        url.searchParams.delete('service');
        window.history.replaceState({}, '', url.toString());
        loadData();
    });
}

if (serviceSelect) {
    serviceSelect.addEventListener('change', () => {
        state.service = serviceSelect.value;
        updateSelectionLabels();
    });
}

if (updateGraphButton) {
    updateGraphButton.addEventListener('click', () => {
        state.host = hostSelect ? hostSelect.value : state.host;
        state.service = serviceSelect ? serviceSelect.value : state.service;
        state.zoom = null;
        state.zoomHistory = [];
        updateSelectionLabels();
        updateHeroLabels();
        const url = new URL(window.location.href);
        if (state.host) {
            url.searchParams.set('host', state.host);
        } else {
            url.searchParams.delete('host');
        }
        if (state.service) {
            url.searchParams.set('service', state.service);
        } else {
            url.searchParams.delete('service');
        }
        url.searchParams.set('range', state.range);
        window.history.replaceState({}, '', url.toString());
        loadData();
    });
}
(async function init() {
    updateSelectionLabels();
    updateHeroLabels();
    loadData();
    try {
        await loadHosts();
        setupHostSearch();
        await loadServices(state.host);
    } catch (error) {
        if (!state.data) {
            empty.style.display = 'block';
            empty.classList.add('error');
            empty.textContent = error.message;
        }
    }
}());
</script>
</body>
</html>

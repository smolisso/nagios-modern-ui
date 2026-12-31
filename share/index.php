<?php

require_once __DIR__ . '/modern_ui_security.inc.php';
modernUiRequireAuthentication(false);
require_once(dirname(__FILE__).'/config.inc.php');
$settings = require __DIR__ . '/modern-ui-config.php';
if (function_exists('modernUiBrowserConfig')) {
    $modernUiConfig = modernUiBrowserConfig($settings);
    $remoteEnabled = ($settings['ssh']['enabled'] ?? false) === true || ($settings['rdp']['enabled'] ?? false) === true;
} else {
    // The 0.14.x authentication helper predates the browser settings filter.
    $modernUiConfig = array_intersect_key($settings, array_flip(['timezone', 'language', 'live_refresh_seconds']));
    $remoteEnabled = false;
}
unset($settings);

// Allow specifying main window URL for permalinks, etc.
$url = 'main.php';

$this_year = '2026';
$theme = $cfg['theme'] ?? 'dark';
if ($theme != 'dark' && $theme != 'light') {
	$theme = 'dark';
}
?>
<!DOCTYPE html>

<html class="<?= $theme ?>">
<head>
	<meta name="ROBOTS" content="NOINDEX, NOFOLLOW">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
	<title>Nagios: <?php echo $_SERVER['SERVER_NAME']; ?></title>
	<link rel="shortcut icon" href="images/favicon.ico" type="image/ico">

	<script LANGUAGE="javascript">
		var n = Math.round(Math.random() * 10000000000);
		document.cookie = "NagFormId=" + n.toString(16);
	</script>
	<script src="nagiosgraph_modern/popup.js"></script>
	<script src="stylesheets/theme.js?v=<?= filemtime(__DIR__ . '/stylesheets/theme.js') ?>"></script>
	<script defer src="stylesheets/shell-navigation.js?v=<?= filemtime(__DIR__ . '/stylesheets/shell-navigation.js') ?>"></script>
	<?php if ($remoteEnabled): ?>
	<link rel="stylesheet" href="stylesheets/sysadmin.css?v=<?= filemtime(__DIR__ . '/stylesheets/sysadmin.css') ?>">
	<script defer src="stylesheets/sysadmin.js?v=<?= filemtime(__DIR__ . '/stylesheets/sysadmin.js') ?>"></script>
	<?php endif; ?>
	<script>window.NagiosModernUIConfig = <?= json_encode($modernUiConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
	<script src="stylesheets/modern-ui-time.js?v=<?= filemtime(__DIR__ . '/stylesheets/modern-ui-time.js') ?>"></script>
	<script src="stylesheets/host-copy.js?v=<?= filemtime(__DIR__ . '/stylesheets/host-copy.js') ?>"></script>
	<script src="stylesheets/host-detail.js?v=<?= max(filemtime(__DIR__ . '/stylesheets/host-detail.js'), filemtime(__DIR__ . '/stylesheets/host-detail.css')) ?>"></script>
	<script src="stylesheets/event-log.js?v=<?= max(filemtime(__DIR__ . '/stylesheets/event-log.js'), filemtime(__DIR__ . '/stylesheets/event-log.css')) ?>"></script>
	<script src="stylesheets/process-info.js?v=<?= max(filemtime(__DIR__ . '/stylesheets/process-info.js'), filemtime(__DIR__ . '/stylesheets/process-info.css')) ?>"></script>
	<script src="stylesheets/performance-info.js?v=<?= max(filemtime(__DIR__ . '/stylesheets/performance-info.js'), filemtime(__DIR__ . '/stylesheets/performance-info.css')) ?>"></script>
	<script src="stylesheets/command-dialog.js?v=<?= max(filemtime(__DIR__ . '/stylesheets/command-dialog.js'), filemtime(__DIR__ . '/stylesheets/command-dialog.css'), filemtime(__DIR__ . '/stylesheets/cmd.css')) ?>"></script>
	<script src="stylesheets/status-sort.js?v=<?= filemtime(__DIR__ . '/stylesheets/status-sort.js') ?>"></script>
	<script src="stylesheets/trends.js?v=<?= max(filemtime(__DIR__ . '/stylesheets/trends.js'), filemtime(__DIR__ . '/stylesheets/trends.css')) ?>"></script>

	<style>
		:root {
			--border: #2b3543;
			--sidebar-width-compact: 52px;
			--sidebar-width-expanded: 236px;
			--toggle-bg: #222b39;
			--toggle-hover-bg: #263244;
			--toggle-color: #c8cdd5;
			--page-bg: #15181d;
			--sidebar-bg: #1b222c;
			--footer-height: 34px;
			--shell-height: 100vh;
			--shell-footer-height: calc(var(--footer-height) + env(safe-area-inset-bottom, 0px));
		}

		.light,
		:root[data-theme="light"] {
			--border: #c9d7e7;
			--toggle-bg: #f4f7fb;
			--toggle-hover-bg: #e3ebf5;
			--toggle-color: #2a3c52;
			--page-bg: #f3f7fc;
			--sidebar-bg: #ffffff;
		}

		* { box-sizing: border-box; }

		@supports (height: 100dvh) { :root { --shell-height: 100dvh; } }

		body {
			margin: 0;
			padding: 0;
			overflow: hidden;
			background-color: var(--page-bg);
		}

		#root {
			margin: 0;
		}

		iframe[name="side"] {
			position: fixed;
			top: 0;
			left: 0;
			height: calc(var(--shell-height) - var(--shell-footer-height));
			width: var(--sidebar-width-compact);
			border: none;
			border-right: 1px solid var(--border);
			z-index: 100;
			transition: width 0.22s ease;
			background-color: var(--sidebar-bg);
		}

		iframe[name="main"] {
			position: fixed;
			top: 0;
			left: var(--sidebar-width-compact);
			height: calc(var(--shell-height) - var(--shell-footer-height));
			width: calc(100% - var(--sidebar-width-compact));
			border: none;
			transition: left 0.22s ease, width 0.22s ease;
		}

		.modern-ui-footer {
			position: fixed;
			inset: auto 0 auto;
			top: calc(var(--shell-height) - var(--shell-footer-height));
			height: var(--shell-footer-height);
			z-index: 101;
			display: flex;
			align-items: center;
			justify-content: space-between;
			gap: 12px;
			padding: 0 22px env(safe-area-inset-bottom, 0px);
			background: #0d1115;
			border-top: 1px solid #303a42;
			box-shadow: 0 -5px 20px #00000014;
			color: #92a2b0;
			font: 10px system-ui, sans-serif;
		}
		.modern-ui-footer-engine {
			display: flex;
			align-items: center;
			gap: 9px;
			letter-spacing: 1.7px;
			font-weight: 600;
			white-space: nowrap;
		}
		.modern-ui-footer-light {
			width: 5px;
			height: 5px;
			border-radius: 50%;
			background: #6bc497;
			box-shadow: 0 0 7px #6bc49766;
		}
		.modern-ui-footer-signature { display: flex; align-items: center; gap: 14px; white-space: nowrap; }
		.modern-ui-footer-product { letter-spacing: 2px; font-size: 9px; color: #8c9ba9; }
		.modern-ui-footer-separator { height: 12px; width: 1px; background: #37424a; }
		.modern-ui-footer-author { font-size: 12px; font-weight: 600; letter-spacing: .5px; color: #d5e4df; }
		.modern-ui-footer-author span { color: #72bea0; }
		#modern-ui-footer-progress {
			position: absolute;
			top: -1px;
			left: 0;
			right: 0;
			height: 2px;
			transform: scaleX(0);
			transform-origin: left;
			background: linear-gradient(90deg, #419f7d, #74d8af);
			box-shadow: 0 0 7px #66c99944;
			transition: transform 1s linear;
		}
		.light .modern-ui-footer { background: #edf2f5; border-top-color: #c8d3dc; color: #4c6579; box-shadow: 0 -5px 20px #243c4e08; }
		.light .modern-ui-footer-product { color: #557086; }
		.light .modern-ui-footer-author { color: #294c41; }
		.light .modern-ui-footer-author span { color: #2d8967; }
		.light .modern-ui-footer-separator { background: #c0ced7; }
		@media (max-width: 650px) {
			.modern-ui-footer { padding: 0 12px env(safe-area-inset-bottom, 0px); }
			.modern-ui-footer-engine { font-size: 8px; letter-spacing: 1px; gap: 6px; }
			.modern-ui-footer-signature { gap: 9px; }
			.modern-ui-footer-product { font-size: 8px; letter-spacing: 1px; }
			.modern-ui-footer-author { font-size: 11px; }
		}
		@media (prefers-reduced-motion: reduce) {
			#modern-ui-footer-progress { transition: none; }
		}

		body.desktop-sidebar-expanded iframe[name="side"] {
			width: var(--sidebar-width-expanded);
		}

		body.desktop-sidebar-expanded iframe[name="main"] {
			left: var(--sidebar-width-expanded);
			width: calc(100% - var(--sidebar-width-expanded));
		}

		#sidebar-toggle {
			display: none;
			align-items: center;
			justify-content: center;
			position: fixed;
			top: 14px;
			left: 14px;
			z-index: 1001;
			width: 46px;
			height: 46px;
			background: var(--toggle-bg);
			color: var(--toggle-color);
			border: none;
			border-radius: 12px;
			font-size: 20px;
			cursor: pointer;
			box-shadow: 0 2px 6px rgba(0, 0, 0, 0.4);
			transition: background 0.2s ease, transform 0.2s ease;
			line-height: 1;
		}

		/* Touch browsers can retain :hover after a tap. */
		@media (hover: hover) and (pointer: fine) {
			#sidebar-toggle:hover {
				background: var(--toggle-hover-bg);
				transform: translateY(-1px);
			}
		}

		#sidebar-overlay {
			display: none;
			position: fixed;
			inset: 0;
			background: rgba(0, 0, 0, 0.55);
			z-index: 999;
			cursor: pointer;
		}

		@media (max-width: 768px) {
			body.desktop-sidebar-expanded iframe[name="side"] {
				width: var(--sidebar-width-expanded);
			}

			iframe[name="side"] {
				width: var(--sidebar-width-expanded);
				transform: translateX(calc(-1 * var(--sidebar-width-expanded)));
				z-index: 1000;
				box-shadow: 3px 0 12px rgba(0, 0, 0, 0.6);
				transition: transform 0.24s ease;
			}

			iframe[name="side"].sidebar-open {
				transform: translateX(0);
			}

			iframe[name="main"] {
				left: 0;
				width: 100%;
			}

			#sidebar-overlay.sidebar-open {
				display: block;
			}

			#sidebar-toggle {
				display: inline-flex;
			}
		}
	</style>
</head>

<body id="root">
	<button id="sidebar-toggle" onclick="toggleSidebar()" aria-label="Toggle navigazione">&#9776;</button>
	<div id="sidebar-overlay" onclick="toggleSidebar()"></div>
	<iframe src="side.php" name="side"></iframe>
	<iframe src="about:blank" data-default-src="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>" name="main"></iframe>
	<footer class="modern-ui-footer" aria-label="Nagios Modern UI">
		<div id="modern-ui-footer-progress" aria-hidden="true" hidden></div>
		<div class="modern-ui-footer-engine"><span class="modern-ui-footer-light" aria-hidden="true"></span>NAGIOS CORE</div>
		<div id="sysadmin-indicator" hidden>
			<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 3.5 5.5V12c0 4 4 8 8.5 10 4.5-2 8.5-6 8.5-10V5.5z"/><path d="m8 12 3 3 5-6"/></svg>
			<strong>Sysadmin mode</strong><span id="sysadmin-name"></span>
			<button type="button" id="sysadmin-exit">Exit</button>
		</div>
		<div class="modern-ui-footer-signature"><span class="modern-ui-footer-product">NAGIOS MODERN UI</span><span class="modern-ui-footer-separator" aria-hidden="true"></span><span class="modern-ui-footer-author">smo<span>linux</span></span></div>
	</footer>
	<dialog id="sysadmin-dialog" aria-labelledby="sysadmin-title" aria-describedby="sysadmin-description">
		<form method="dialog">
			<h2 id="sysadmin-title">Sysadmin mode</h2>
			<p id="sysadmin-description">Use your personal account to unlock SSH and RDP on permitted hosts.</p>
			<label for="sysadmin-user">Username</label>
			<input id="sysadmin-user" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="64" required autofocus>
			<label for="sysadmin-pass">Password</label>
			<input id="sysadmin-pass" name="password" type="password" autocomplete="current-password" maxlength="1024" required>
			<p id="sysadmin-error" role="alert" hidden></p>
			<div><button type="button" id="sysadmin-cancel">Cancel</button><button type="submit">Unlock</button></div>
		</form>
	</dialog>

	<script>
		// Larghezza di riferimento delle pagine CGI di Nagios (layout fisso anni 2000)
		var NATIVE_WIDTH = 1024;

		function setMainLoading(isLoading) {
			document.body.classList.toggle('main-loading', !!isLoading);
			if (isLoading) document.getElementById('modern-ui-footer-progress').hidden = true;
		}

		// Mobile browser controls and keyboards change the visible viewport
		// independently of 100vh. Keep both frames and the footer in that area.
		function updateShellViewport() {
			var viewport = window.visualViewport;
			if (viewport && Math.abs(viewport.scale - 1) > 0.02) return;
			var height = window.innerHeight;
			if (viewport && viewport.height > 0) height = Math.min(height, viewport.height + viewport.offsetTop);
			if (height > 0) document.documentElement.style.setProperty('--shell-height', Math.round(height) + 'px');
		}
		updateShellViewport();
		window.addEventListener('resize', updateShellViewport);
		window.addEventListener('pageshow', updateShellViewport);
		if (window.visualViewport) {
			window.visualViewport.addEventListener('resize', updateShellViewport);
			window.visualViewport.addEventListener('scroll', updateShellViewport);
		}

		// Applica zoom al contenuto dell'iframe main per adattarlo alla finestra
		function applyScale() {
			var main = document.querySelector('iframe[name="main"]');
			try {
				var doc = main.contentDocument || main.contentWindow.document;
				// CGI owns the stylesheet URL; refresh its cache key when our CSS changes.
				doc.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (link) {
					var href = new URL(link.href);
					var revisions = {
						'status.css': '<?= filemtime(__DIR__ . '/stylesheets/status.css') ?>',
						'cmd.css': '<?= filemtime(__DIR__ . '/stylesheets/cmd.css') ?>',
						'common.css': '<?= filemtime(__DIR__ . '/stylesheets/common.css') ?>'
					};
					var stylesheet = href.pathname.match(/\/stylesheets\/(status\.css|common\.css|cmd\.css)$/);
					if (!stylesheet) return;
					var revision = revisions[stylesheet[1]];
					if (href.searchParams.get('modern-ui') === revision) return;
					href.searchParams.set('modern-ui', revision);
					link.href = href.href;
				});
				// Choose the dashboard layout from the shell, before subtracting
				// the sidebar width from the embedded page's viewport.
				var layout = window.matchMedia('(max-width: 768px)').matches ? 'mobile' : 'desktop';
				doc.documentElement.setAttribute('data-shell-layout', layout);
				var w = main.offsetWidth;
				var old = doc.getElementById('__rscale');
				if (old) old.remove();
				// Live Overview, graphs, group views and enhanced Host/Service Information own their responsive
				// layout; legacy CGI scaling would shrink their mobile controls.
				var responsivePage = doc.body && (doc.body.hasAttribute('data-log-entry') || doc.body.classList.contains('modern-event-log') || doc.body.classList.contains('live-overview') || doc.body.classList.contains('modern-host-detail') || doc.body.classList.contains('modern-graphs') || doc.body.classList.contains('modern-trends') || doc.body.classList.contains('modern-hostgroups') || doc.body.classList.contains('modern-servicegroups'));
				if (!responsivePage && w > 0 && w < NATIVE_WIDTH) {
					var s = doc.createElement('style');
					s.id = '__rscale';
					s.textContent = 'html { zoom: ' + (w / NATIVE_WIDTH).toFixed(4) + '; }';
					(doc.head || doc.documentElement).appendChild(s);
				}
			} catch(e) {
				// iframe cross-origin o non ancora caricato: ignora
			}
		}

		// Applica lo scale dopo che la transizione CSS (0.3s) è terminata
		function applyScaleDelayed() {
			setTimeout(applyScale, 320);
		}

		function applyThemeToFrame(frame, theme, mode) {
			try {
				if (!frame || !frame.contentWindow || !frame.contentWindow.document) {
					return;
				}

				var root = frame.contentWindow.document.documentElement;
				if (!root) {
					return;
				}
				root.setAttribute('data-modern-ui-footer', '');

				var api = frame.contentWindow.NagiosTheme;
				if (mode && api && api.getMode && frame.name === 'main') {
					api.applyTheme(mode);
					return;
				}
				if (root.getAttribute('data-theme') === theme && root.classList.contains(theme)) return;
				root.classList.remove('dark', 'light');
				root.classList.add(theme);
				root.setAttribute('data-theme', theme);
			} catch (e) {
				// Cross-origin or iframe timing issue.
			}
		}

		window.applyThemeToFrames = function (theme, mode) {
			var api = window.NagiosTheme;
			// Keep the shell in sync even when the sidebar cannot persist its choice.
			if (mode && api && api.getMode) api.applyTheme(mode);
			var selectedTheme = theme || (api && api.getTheme()) || 'dark';
			var selectedMode = mode || (api && api.getMode && api.getMode());
			if (document.documentElement.getAttribute('data-theme') !== selectedTheme) {
				document.documentElement.classList.remove('dark', 'light');
				document.documentElement.classList.add(selectedTheme);
				document.documentElement.setAttribute('data-theme', selectedTheme);
			}

			applyThemeToFrame(document.querySelector('iframe[name="side"]'), selectedTheme);
			applyThemeToFrame(document.querySelector('iframe[name="main"]'), selectedTheme, selectedMode);
		};

		function setSidebarCompact(compact) {
			var side = document.querySelector('iframe[name="side"]');
			try {
				if (side.contentWindow && typeof side.contentWindow.setSidebarCompact === 'function') {
					side.contentWindow.setSidebarCompact(compact);
				}
			} catch (e) {
				// ignore same-origin timing errors during initial load
			}
		}

		function setDesktopSidebarExpanded(expanded) {
			if (window.innerWidth <= 768) {
				return;
			}

			document.body.classList.toggle('desktop-sidebar-expanded', expanded);
			setSidebarCompact(!expanded);
			applyScaleDelayed();
		}

		function toggleSidebar() {
			var sidebar = document.querySelector('iframe[name="side"]');
			var overlay = document.getElementById('sidebar-overlay');

			if (window.innerWidth <= 768) {
				sidebar.classList.toggle('sidebar-open');
				overlay.classList.toggle('sidebar-open');
			} else {
				setDesktopSidebarExpanded(!document.body.classList.contains('desktop-sidebar-expanded'));
			}
		}

		window.addEventListener('resize', function () {
			var sidebar = document.querySelector('iframe[name="side"]');
			var overlay = document.getElementById('sidebar-overlay');

			if (window.innerWidth > 768) {
				sidebar.classList.remove('sidebar-open');
				overlay.classList.remove('sidebar-open');
				setDesktopSidebarExpanded(true);
			} else {
				document.body.classList.remove('desktop-sidebar-expanded');
				setSidebarCompact(false);
			}
			applyScale();
		});

		var mainFrame = document.querySelector('iframe[name="main"]');
		var preparedFrames = new WeakSet();
		var guardedTours = new WeakSet();

		// Core creates the Page Tour in a jQuery ready callback that can also
		// populate pagination. Skip just its YouTube player, not the callback.
		function suppressPageTour(doc) {
			var view = doc && doc.defaultView;
			if (!view || guardedTours.has(doc) || typeof view.vBoxId !== 'string' || typeof view.vidbox !== 'function') return;
			guardedTours.add(doc);
			view.vidbox = new Proxy(view.vidbox, {
				construct: function (target, args, newTarget) {
					var options = args[0];
					if (options && options.vidid === view.vBoxId &&
						/^https?:\/\/(?:www\.)?youtube(?:-nocookie)?\.com\/embed\//i.test(options.vidurl)) {
						return {};
					}
					return Reflect.construct(target, args, newTarget);
				}
			});
		}

		function prepareMainFrame() {
			var doc = mainFrame.contentDocument;
			setMainLoading(false);
			if (!doc || preparedFrames.has(doc)) return;
			preparedFrames.add(doc);
			doc.defaultView.addEventListener('pagehide', function () {
				// Reset only the footer. The browser can paint the next page
				// while scripts, stylesheets or images are still loading.
				setMainLoading(true);
				window.setTimeout(watchStatusDocument, 0);
			});
			doc.defaultView.addEventListener('pageshow', function (event) {
				if (event.persisted) setMainLoading(false);
			});
			window.applyThemeToFrames();
			[
				'addNagiosHostCopyButtons', 'enhanceNagiosHostDetail', 'enhanceNagiosTrends',
				'enhanceNagiosStatusSorting', 'enhanceNagiosCommands', 'enhanceNagiosPerformanceInfo',
				'enhanceNagiosProcessInfo', 'enhanceNagiosEventLog'
			].forEach(function (name) {
				if (typeof window[name] !== 'function') return;
				try { window[name](mainFrame); }
				catch (error) { console.warn('Nagios Modern UI: ' + name, error); }
			});
			applyScale();
			if (window.hideModernGraphPopup) {
				window.hideModernGraphPopup();
			}
			try {
				var side = document.querySelector('iframe[name="side"]');
				if (side.contentWindow && typeof side.contentWindow.syncActiveNav === 'function') {
					side.contentWindow.syncActiveNav();
				}
			} catch (e) {
				// ignore iframe timing issues
			}
		}

		// A menu navigation replaces the document inside the existing frame.
		// Attach to the new document as soon as the old one has left. A parsed
		// status table can be enhanced without waiting for the frame load event.
		function watchStatusDocument() {
			var doc = mainFrame.contentDocument;
			if (!doc || preparedFrames.has(doc) || !/\/status\.cgi$/.test(doc.location.pathname)) return;
			function parsed() {
				if (doc !== mainFrame.contentDocument || !doc.body) return;
				suppressPageTour(doc);
				prepareMainFrame();
			}
			if (doc.readyState === 'loading') {
				doc.addEventListener('readystatechange', parsed, { once: true });
			} else {
				parsed();
			}
		}

		// Also cover initial navigation and documents that became ready
		// before the shell could attach a listener.
		document.addEventListener('DOMFrameContentLoaded', function (event) {
			if (event.target !== mainFrame) return;
			var doc = mainFrame.contentDocument;
			suppressPageTour(doc);
			if (doc && doc.body && /\/(?:status\.cgi|live\.php)$/.test(doc.location.pathname)) {
				prepareMainFrame();
			}
		}, true);
		mainFrame.addEventListener('load', function () {
			suppressPageTour(mainFrame.contentDocument);
			prepareMainFrame();
		});

		document.querySelector('iframe[name="side"]').addEventListener('load', function () {
			window.applyThemeToFrames();
			if (window.innerWidth > 768) {
				setDesktopSidebarExpanded(true);
			}
		});

		window.addEventListener('nagios-theme-change', function (event) {
			var theme = event && event.detail ? event.detail.theme : null;
			window.applyThemeToFrames(theme);
		});

		prepareMainFrame();

		if (window.innerWidth > 768) {
			setDesktopSidebarExpanded(true);
		}
	</script>
</body>

</html>

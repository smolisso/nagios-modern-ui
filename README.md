![GitHub stars](https://img.shields.io/github/stars/smolisso/nagios-modern-ui)
![License](https://img.shields.io/github/license/smolisso/nagios-modern-ui?v=1)
![Version](https://img.shields.io/badge/version-0.15.2-blue)

# Nagios Core Modern UI
A modern Nagios Core frontend refresh built with CSS, PHP and light JavaScript.

This project keeps the original Nagios CGI backend intact while adding standalone modern pages, a redesigned sidebar shell, a custom live dashboard and a modern graph layer backed by the same Nagiosgraph RRD files.

## Upgrading to 0.15.2

Version 0.15.2 keeps service status badges centered when a problem is acknowledged or a service is in scheduled downtime. If you already have Sysadmin Tools 1.0.0, you can keep your current installation.

Use **Check updates → Update now** and reload the page.
The browser downloads only `share.zip` and preserves your local configuration.
SSH and Remote Desktop are optional and disabled by default.

| Release asset | Contents | Installation |
| --- | --- | --- |
| [share.zip](https://github.com/smolisso/nagios-modern-ui/releases/download/0.15.2/share.zip) | Web interface, including the browser clients | Browser updater or manual overlay |
| [sysadmin-tools.zip](https://github.com/smolisso/nagios-modern-ui/releases/download/0.15.2/sysadmin-tools.zip) | Sysadmin Tools 1.0.0, just `scripts/sysadmin-users.php` | Manual, outside the web root, for remote access only |

## Prerequisites for remote access

**Monitoring only? Skip this section.** For remote access, install the packages
on the Nagios server. The first command in each block is shared. Run the SSH
and RDP commands only for the protocols you plan to enable. The browser clients
(xterm.js and noVNC) are bundled in `share.zip`.

### Remote access on Debian

```sh
sudo apt install php-cli php-sqlite3 util-linux coreutils unzip
# SSH
sudo apt install openssh-client
# RDP
sudo apt install freerdp3-x11 tigervnc-standalone-server xauth
```

If your repositories offer `freerdp2-x11` instead of `freerdp3-x11`, substitute
it in the RDP command. Use `apt-cache policy freerdp3-x11 freerdp2-x11` to
check availability. The generic `php-sqlite3` package follows Debian's default
PHP version. If you run multiple PHP versions, check both CLI and web PHP.

### Remote access on RHEL and compatible distributions (YUM or DNF)

```sh
sudo yum install php-cli php-pdo php-process util-linux coreutils unzip
# SSH
sudo yum install openssh-clients
# RDP
sudo yum install freerdp tigervnc-server-minimal xorg-x11-xauth
```

Use `dnf` in place of `yum` on systems that provide DNF. Package availability
depends on the enabled repositories. Some distributions, including newer Fedora
releases, provide `Xvnc` in `tigervnc-x11-server`. Use `dnf provides '*/Xvnc'`
or `yum provides '*/Xvnc'` to find the appropriate package.

### Remote access on Arch Linux (pacman)

```sh
sudo pacman -S --needed php php-sqlite util-linux coreutils unzip
# SSH
sudo pacman -S --needed openssh
# RDP
sudo pacman -S --needed freerdp tigervnc xorg-xauth
```

Check `/etc/php/php.ini` and enable `extension=pdo_sqlite` if it is commented
out. Use `php --ini` to locate the configuration used by the CLI.

### Verify PHP and remote access

Both CLI and web PHP need PDO SQLite and Argon2id. The account tool also
requires POSIX. Remote sessions require `proc_open` and Unix sockets.
SSH needs PTY support and RDP needs PHP OpenSSL. In the setup guides,
replace `www-data` with the account running web PHP on your server.
Set `NAGIOS_PHP_USER` to that account when creating the first Sysadmin user
if it differs from `www-data`.

Restart the service that runs web PHP after installing or enabling SQLite.
For Apache with mod_php on Debian, run
`sudo apache2ctl configtest && sudo systemctl restart apache2`. On systems
using `httpd` with mod_php, run `sudo httpd -t && sudo systemctl restart httpd`.
For PHP-FPM, restart the active FPM service. Find its exact name with
`systemctl list-units --type=service 'php*fpm*.service'`.

After installing Sysadmin Tools, creating an account and enabling a protocol
over HTTPS, sign in to Nagios and open `sysadmin.php?check=1` under your
Nagios URL. Verify `"pdo_sqlite": true` and `"failed": []`. This checks the
web PHP environment, which can differ from the one used by `php -m`.

## Optional remote access

Start with the [Sysadmin installation guide](docs/SYSADMIN.md). Keep your existing
Nagios sign-in. Under **General → Sysadmin mode**, a personal SQLite account
unlocks the configured protocols on eligible hosts. The amber footer shows
the operator and offers **Exit**. Access locks after 30 minutes without input
or 8 hours from sign-in by default.

Open **Host Information** and choose the terminal or desktop icon. Each
connection starts from the Nagios server and opens in a new browser tab.
Both protocols require HTTPS and explicit permissions. No persistent bridge
service is needed.

- [Browser SSH](docs/SSH.md) uses OpenSSH with interactive login or a dedicated
  key on the server. Keep private keys and trust files outside the web root.
- [Browser Remote Desktop](docs/RDP.md) uses FreeRDP and TigerVNC. Enter Windows
  credentials on each connection. The guide covers certificate verification,
  text clipboard controls and known limitations.

## Access protection

Modern PHP pages and JSON endpoints require a server-authenticated identity before
reading monitoring data. Deploy `modern_ui_security.inc.php` together with the PHP
pages. The gate reads the existing Nagios `config.inc.php` and its configured
`cgi.cfg`; missing or unreadable configuration returns HTTP 503. It preserves
`use_authentication=0`, `default_user_name`, and `use_ssl_authentication=1` with
the server-provided `SSL_CLIENT_S_DN_CN`. Forwarded identity headers are not used.
Keep the existing Apache/Nginx authentication configuration in place, including
protection of static monitoring data such as `live_trend_snapshot.json`.

The shared gate checks authentication only. Most modern pages retain their
existing object visibility and do not implement CGI contact/contactgroup filtering
for individual hosts/services. Those views are not suitable for separating users
with different object permissions. Logs & Alerts additionally enforces native
system-log or object-history entitlements as described below. Commands still go
through native Nagios CGI authorization; the browser updater retains its own
admin and CSRF checks.

Distributed helper includes and default PHP configuration files return HTTP 404
on direct requests, while normal PHP inclusion continues to work. Preserved local
configuration files are not overwritten and may need equivalent server-side
protection. `live_trend_snapshot.php` accepts CLI execution only; its cron command
and output remain unchanged.

Run `php scripts/check-security.php` for disposable HTTP authentication, include
protection, updater rejection, and cron regression fixtures. Optionally set
`NAGIOS_TEST_UTILS` to an upstream Nagios `includes/utils.inc.php` for compatibility
checks with the native helper, and `NAGIOS_TEST_BASELINE` to a previous `share/`
directory for exact page-response comparisons. These tests do not validate a
deployed web server or actual RRD fetching; graph checks cover host/service lists.

## Features

- Compact classic CGI layout with consistent typography, panels, tables and spacing across all 14 stylesheets
- Dark blue UI refresh across the standard Nagios Core pages
- Choose **Light**, **Dark** or **System** in the sidebar. The selected mode stays highlighted in compact view.
- The monitor icon in Hosts, Services, Service Problems and Live Overview’s Active Incidents opens all services for that host, including healthy ones
- Host and service status dashboards with linked donut charts, a local clock and a refresh-aware LIVE indicator
- Compact global availability trend with 24-hour, 7-day and 30-day selectors, using the same snapshot as Live Overview
- Digital clock, plus a native-refresh countdown beneath LIVE
- **Refresh now** beside the countdown reloads the current view, preserving URL filters and restarting the automatic refresh interval (Live Overview and native Status views, including Problems)
- Gradient-colored digital seconds matching the availability trend and a static neural-network background fading from the lower-right corner
- Theme-aware transparent interface icons and animated flapping arrows in SVG and legacy GIF formats
- Responsive `index.php` shell and a modernized `side.php`
- Compact/expanded sidebar navigation with active page highlighting
- `live.php` modern live overview sourced directly from `status.dat`, with 11 movable and individually hideable widgets; host links and incident cards open native Host Information (`extinfo.cgi?type=1`) enhanced by the Modern UI shell
- Active incidents and native Host/Service Problems default to unhandled incidents, with an Include handled / Exclude handled toggle; service handling includes acknowledged hosts and host maintenance
- `problems.php` modern problems view with severity-first triage and host autocomplete in the search filter
- `nagiosgraph_modern/` modern graph frontend for existing Nagiosgraph RRD data, with host autocomplete in `show.php`
- Copy icons for the host name and address on classic Host Information pages inside Modern UI, with a temporary green checkmark after copying
- Open the host website in a new tab using the icon beside its address: uses the host's custom `_associated_url` when configured, otherwise `https://<host-address>` (including IPv6)
- In Services and Service Problems, use **Expand all details** or **Collapse all details** next to **Limit Results** to show or hide Status Information for the current page. The browser remembers this setting across refreshes. Individual row toggles leave the saved setting unchanged.
- Expand Status Information beside a host or service name in native Status lists. Quick actions open the native confirmation form for checks, downtime and acknowledgement. An acknowledged problem offers **Remove problem acknowledgment** instead. Host and service acknowledgements are independent. After submission, use **Refresh view** to update the filtered list.
- Modern Host Information layout inside the shell, with host identity/state, live snapshot metrics, grouped native actions, diagnostics and comments; **Schedule a check of all services on this host** stays prominently visible
- Matching Service Information layout (`extinfo.cgi?type=2`) with the service state and complete check output, parent-host navigation, check metrics, native service actions and comments; acknowledgement is highlighted only when provided by Nagios
- Native Host Groups and Service Groups Overview, Summary and Grid share the operational cockpit, host/service rings, refresh countdown, clock and availability; group health bars and clickable Grid service chips preserve Nagios filters, state breakdowns and action links
- Host/Service Trends in the shell use shared panels, native report controls and a keyboard-accessible state timeline with native zoom links; the original CGI graph remains available and serves as fallback when map data is unavailable
- Host logo support via `hostextinfo.cfg`
- Historical availability snapshots via `live_trend_snapshot.php`
- Hover graph preview for graphed services through `popup.js`
- Light-theme coverage extended to modern pages and classic CGI pages (`status`, `avail`, `trends`, `history`, `summary`, `histogram`, `notifications`, `showlog`, `extinfo`, `config`, `cmd`)

## Included Modern Pages

- `live.php`
- `problems.php`
- `nagiosgraph_modern/show.php`

These pages are standalone and reversible. They do not modify Nagios CGI binaries.

## Responsive Shell

Starting from the responsive shell work and expanded further in `0.5.0`, the project includes:

- a custom `index.php`
- a modern `side.php`
- JavaScript for active-nav syncing, theme persistence/sync and graph popup preview

Desktop and mobile are both supported:

- Desktop: collapsible left sidebar with compact and expanded modes
- Mobile: overlay sidebar with backdrop
- Narrow layouts: iframe scaling for old fixed-width Nagios CGI pages

## Screenshots

| Live Overview | Live Overview — light |
|---|---|
| ![Live Overview](screenshots/live.png) | ![Live Overview — light](screenshots/live_light.png) |

| Host Information | Nagiosgraph |
|---|---|
| ![Host Information](screenshots/extinfo.png) | ![Nagiosgraph](screenshots/graph.png) |

| Sysadmin mode — SSH | Sysadmin mode — Remote Desktop (RDP) |
|---|---|
| ![Host Information and a browser SSH terminal](screenshots/sysadmin_mode_ssh.png) | ![Host Information and a Windows Remote Desktop session](screenshots/sysadmin_mode_rdp.png) |

| Host status | Host status — light |
|---|---|
| ![Host status](screenshots/hostdetail.png) | ![Host status — light](screenshots/hostdetail_light.png) |

| Host Groups Overview | Host Groups Summary |
|---|---|
| ![Host Groups Overview](screenshots/hostgroup-detail.png) | ![Host Groups Summary](screenshots/hostgroup-summary.png) |

| Host Groups Grid | Service problems |
|---|---|
| ![Host Groups Grid](screenshots/grid.png) | ![Service problems](screenshots/service-problems.png) |

| Status overview | Service status |
|---|---|
| ![Status overview](screenshots/status-all.png) | ![Service status](screenshots/status-service-all.png) |

| Logs & Alerts | Logs & Alerts — light |
|---|---|
| ![Logs & Alerts](screenshots/logs_and_alerts.png) | ![Logs & Alerts — light](screenshots/logs_and_alerts_light.png) |

| Analytics |
|---|
| ![Logs & Alerts — Analytics](screenshots/logs_and_alerts_analytics.png) |

[Browse all screenshots](screenshots/)

## Installation

Replace the relevant files in your Nagios Core installation.

**Page Tour and YouTube.** In Firefox the Modern UI shell intercepts the
standard Nagios Page Tour before its deferred video player starts. The
status pages keep their pagination with the tour enabled or disabled.

**For installations that must prevent all Page Tour requests to YouTube**,
disable the tour in Nagios Core itself. This also covers direct CGI links,
other browsers and Core versions that start the player before the shell
can intervene. On Nagios Core 4.4.0 or later, set
[`enable_page_tour`](https://assets.nagios.com/downloads/nagioscore/docs/nagioscore/4/en/configcgi.html)
in the active `cgi.cfg` (usually `/usr/local/nagios/etc/cgi.cfg` on source
installations). Edit the existing setting or add it once if absent.

```ini
enable_page_tour=0
```

The browser updater leaves `cgi.cfg` untouched.

Core shell and modern pages:

```text
[nagios_root_path]/share/index.php
[nagios_root_path]/share/side.php
[nagios_root_path]/share/live.php
[nagios_root_path]/share/event_log.php
[nagios_root_path]/share/modern_ui_logs.php
[nagios_root_path]/share/modern_ui_logs.inc.php
[nagios_root_path]/share/live_trend_snapshot.php
[nagios_root_path]/share/problems.php
[nagios_root_path]/share/modern_ui_status.php
[nagios_root_path]/share/modern_ui_host_url.php
[nagios_root_path]/share/modern_ui_host_url.inc.php
[nagios_root_path]/share/modern_ui_security.inc.php
[nagios_root_path]/share/modern_ui_graphs.inc.php
[nagios_root_path]/share/modern_ui_live_widgets.inc.php
[nagios_root_path]/share/nagios.png
[nagios_root_path]/share/stylesheets/theme.js
[nagios_root_path]/share/stylesheets/host-copy.js
[nagios_root_path]/share/stylesheets/host-detail.js
[nagios_root_path]/share/stylesheets/host-detail.css
[nagios_root_path]/share/stylesheets/status-sort.js
[nagios_root_path]/share/stylesheets/live-widgets.js
[nagios_root_path]/share/stylesheets/live-overview.css
```

Nagiosgraph Modern:

```text
[nagios_root_path]/share/nagiosgraph_modern/config.example.php
[nagios_root_path]/share/nagiosgraph_modern/data.php
[nagios_root_path]/share/nagiosgraph_modern/popup.js
[nagios_root_path]/share/nagiosgraph_modern/show.php
```

Stylesheets:

```text
[nagios_root_path]/share/stylesheets/common.css
[nagios_root_path]/share/stylesheets/avail.css
[nagios_root_path]/share/stylesheets/cmd.css
[nagios_root_path]/share/stylesheets/config.css
[nagios_root_path]/share/stylesheets/extinfo.css
[nagios_root_path]/share/stylesheets/histogram.css
[nagios_root_path]/share/stylesheets/history.css
[nagios_root_path]/share/stylesheets/notifications.css
[nagios_root_path]/share/stylesheets/outages.css
[nagios_root_path]/share/stylesheets/showlog.css
[nagios_root_path]/share/stylesheets/status.css
[nagios_root_path]/share/stylesheets/summary.css
[nagios_root_path]/share/stylesheets/tac.css
[nagios_root_path]/share/stylesheets/trends.css
```

Icons and logos:

```text
[nagios_root_path]/share/images/comment.svg
[nagios_root_path]/share/images/action.svg
[nagios_root_path]/share/images/downtime.svg
[nagios_root_path]/share/images/status2.svg
[nagios_root_path]/share/images/flapping.svg
[nagios_root_path]/share/images/*-dark.svg
[nagios_root_path]/share/images/*.gif
[nagios_root_path]/share/images/logos/*
```

The five interface icons use uniform strokes. Comment, downtime, flapping and
information icons have transparent backgrounds. The graph action icon is also
transparent in the light theme and keeps its background in the dark theme. Modern
PHP pages use SVG; matching GIF exports retain the original filenames and pixel
dimensions for classic Nagios CGI pages. Install both formats, including the
`*-dark` variants. The shared stylesheet selects dark icons automatically with
the dark theme and keeps the original icons for the light theme. Information icons
use the same dark, reinforced symbol in both themes; transparent status icons also
use dark strokes on yellow WARNING cells. To regenerate the
GIF exports (light and `*-dark` variants) from their SVG sources, run `bash scripts/render-icons.sh` with
`rsvg-convert` (librsvg), `magick` (ImageMagick) and Python 3 installed.
The flapping arrows move in opposite directions in both SVG and GIF variants;
the GIF frames are generated from the SVG animation samples (1.2-second loop).

## Live Overview Historical Trend

If you want the historical availability trend in `live.php`, add this cron job:

```cron
*/5 * * * * root /usr/bin/php /usr/local/nagios/share/live_trend_snapshot.php >/dev/null 2>&1
```

This populates the JSON snapshot data used by the compact availability trend in the clock widget.

Live Overview includes the shared Status cockpit, active incidents grouped by host, oldest incidents, an operational summary with a prominent total and colored cards for affected hosts/services, service severity and flapping, impacted hosts, a host health map, problem ownership and an incident age histogram. Use **Widgets** to choose visible panels and **Edit layout** to move them by dragging the handles, selecting a source and destination, or using arrow keys and Enter (Escape cancels). **Reset layout** restores the defaults. Layout preferences are stored in this browser for this installation path. Automatic refresh pauses while the layout editor or widget picker is open and resumes when both are closed. **Refresh now** remains available during editing and reloads the page immediately.

The external-link icon beside the Host Information address opens a new tab. To override the default HTTPS address, add the custom `_associated_url` variable to the existing host definition, for example:

```cfg
# Inside the existing PBS-TIRANA host definition:
_associated_url https://192.168.181.10:8007/

# Inside the existing Snipe-IT host definition:
_associated_url https://snipeit.collextion.cloud
```

Validate and reload the Nagios configuration after changing it. A read-only authenticated endpoint reads this host's `_associated_url` from `object_cache_file` configured in `nagios.cfg` (falling back to `../var/objects.cache`), after checking host visibility using the same contact, contact-group and escalation permission helper used by Logs. This effective cache includes template inheritance, so the UI does not need to parse individual `.cfg` files. Use a complete, literal HTTP(S) URL without embedded credentials; macros in this custom URL are not expanded. Missing, invalid or unavailable values retain the HTTPS address fallback. The host's existing `action_url` remains dedicated to graphs or other native actions. Custom Nagios fields require a leading underscore; plain `associated_url` is not a standard host directive.

The default layout places the cockpit first, then active incidents beside impacted hosts, the host health map beside the operational summary, and oldest problems beside ownership and incident age. Saved custom layouts are preserved; use **Reset layout** to apply the new default. The host map adapts its column count to the widget width, keeping its square tiles compact when resized or moved. Live Overview uses its responsive layout without the shell scaling applied to legacy CGI pages.

Summary numbers link to classic Service/Host Problems and severity filters in `status.cgi`. The affected-host count also includes UP hosts with service problems, while classic Host Problems lists DOWN and UNREACHABLE hosts. Health-map detail links open the classic service status view for the selected host. The service flapping counter includes services currently OK and is independent of the active-problem total; its link filters the actual Nagios flapping flag across all service states, and its tooltip identifies up to five counted services. The health map shows the worst host or service state for each host. Handled problems are acknowledged or in scheduled downtime, counted once even when both apply. The age histogram includes all active host and service problems; missing or future state-change timestamps are reported as unknown age.

## Addressable framed navigation

The shared shell keeps its sidebar and theme while mirroring the current page
in a URL such as `/nagios/#/live.php` or
`/nagios/#/cgi-bin/status.cgi?host=all`. Copying/bookmarking this address or
reloading it restores the destination inside the shell. No web-server rewrite
rules are required. The router accepts same-origin pages under the installation
path and rejects recursive shell/sidebar destinations and external URL schemes.
Frame heights and the footer follow the visible viewport, including mobile
browser controls/keyboards and bottom safe-area insets, so page-end controls stay
above the footer. Pinch zoom does not force the layout into the smaller zoomed
viewport.

Normal links and GET forms use the shell history, avoiding duplicate iframe
steps; native POST forms and command-dialog handlers retain their existing flow.
In-page History API changes also synchronize the outer address.

Logs & Alerts additionally offers **Back / Forward** controls beside the view
tabs. These navigate the last 40 applied filter, Events/Analytics and result-page
states within the current open document, restoring cached results and completed
analytics without adding browser-history entries. Applying a new filter after
Back starts a new branch. Reloading retains the URL filters and selected tab,
while resetting this temporary local history. Browser Back/Forward continue to
navigate between site pages.

## Logs & Alerts

**Logs & Alerts** is the single navigation entry for event search and alert
reporting. It opens `event_log.php`, avoiding the legacy CGI's initial full-file
render. Two views share the same date, host/service and text filters:

- **Events** searches log records, with an **Alerts only** shortcut, problem or
  recovery/exact-state filters, event categories, and advanced HARD/SOFT,
  hour-of-day and weekday filters.
- **Analytics** scans the entire selected interval in bounded continuation
  batches. It shows matching events, alert records, problem/recovery alerts and
  notifications separately, daily totals, alert states, top 10 hosts/services,
  an hourly histogram, weekdays and HARD/SOFT distribution. Click a chart bar
  to open the corresponding filtered events. Repeated alerts/retries count as
  records, not distinct incidents. Stopped/failed analysis is explicitly partial;
  only a completed scan claims complete totals for available logs.

The former Alerts menu (History, Summary, Histogram) is consolidated here.
Existing `history.cgi`, `summary.cgi` and `histogram.cgi` links opened inside the
shared shell route to Events or Analytics with host/service context retained.
Append `#native` to keep a native report. Native CGI files are not removed.

Host/service suggestions appear only after typing, match names without case
sensitivity, and show at most 10 results in a compact scrollable list. Arrow keys,
Enter and Escape support keyboard selection. Selecting a suggestion applies the
filter; exact historical names can still be entered manually. Service suggestions
depend on the host. Dates use the interface timezone shown
beneath the filters; hourly/weekday charts and drilldowns use that same timezone.
Event states support checkbox multi-selection (for example Critical + Warning),
with All states, Problems and Recoveries shortcuts. A record matches any selected
state, combined with the other filters. Single-state badges/chart drilldowns and
older state-filter links remain supported.

Applied filters and the selected view survive pagination and reload through the
URL fragment. Historical names can be entered manually, subject to permissions.

Searches cover the current configured `log_file` and uncompressed
`nagios-MM-DD-YYYY-HH.log` files under `log_archive_path`, over intervals of up to
31 days. The read-only `modern_ui_logs.php` endpoint streams files backwards in
bounded blocks instead of loading entire archives into browser memory. Event
counts are per page; **More logs to search** does not claim an exhaustive total.
Sparse searches continue across scan batches and can be stopped/resumed.
Concurrent rotation invalidates affected cursors and asks for a fresh search.
Compressed archives are not searched. Analysis completeness refers to available
logs, not a guarantee of archival retention or logging configuration coverage.

Full event-log access retains native `showlog.cgi` system-information permission:
`authorized_for_system_information` or an authorized contact group. Users without
this permission can access alert/downtime/flapping history only for their current
authorized hosts/services, using native all-host/all-service grants, contact and
contact-group membership, inherited host access and escalation contacts from
`object_cache_file`. The same restriction applies to suggestions, searches and
analytics. System events, commands and notification records remain unavailable
to object-only users. Existing authentication/SSL/default-user rules apply.
PHP needs read access to configured logs and object data; no file permissions are
changed. Missing permission data fails closed for object-only access. Unreadable
log sources and denied access produce errors, never a successful empty result.
Unknown event formats remain searchable as raw text for system-log users without
guessing host/service identities.

Expand an event to see its complete message, source and raw log line. Clicking
a host name filters events for that host and clears the service filter; clicking
a service name filters by both its host and service. Other applied filters remain
active and the results reload in the same page. State badges (CRITICAL, WARNING,
UNKNOWN, OK and host states) likewise apply the matching state filter. **Native log view**, available
to full-log users, retains the original CGI and its archive navigation. No log or
monitoring state is modified. Developer regressions:
`php scripts/check-event-log.php` and `php scripts/check-security.php`.

## Status cockpit

Classic host and service detail pages show a cockpit with host/service status
instruments, the existing availability history and digital clock, and an
operations panel containing the native LIVE indicator and refresh countdown.
Instrument totals and state links come from the original CGI tables, retaining
their filters and user visibility. Native navigation, warnings, sorting and
pagination remain available. Active CGI filters and their state links are preserved;
the Display Filters panel is hidden. The native notifications-disabled notice is removed
from all CGI pages displayed through Modern UI, including pages without a cockpit.
Other warnings remain visible.

The notifications, active checks, passive checks and event-handler indicators
read the `programstatus` block through the read-only `modern_ui_status.php`
endpoint once per page load. It uses `cgi.cfg` and its `main_config_file` to locate
the configured `status_file`, falling back to `../var/status.dat` when no status
path is specified. The web server must be able to read these files. The endpoint
requires an authenticated web user unless CGI authentication is explicitly
disabled, and returns only the six program switches needed by the panel.

Active/passive checks show **MIXED** when host and service switches differ;
hover over the indicator for both states. Unavailable or missing states remain
neutral (`—`) and cannot be clicked. Click an available indicator to open the
original Nagios command confirmation in a dialog. Active/passive checks first
let you choose host or service checks. Opening the dialog sends no command;
**Commit** in the native form submits it through `cmd.cgi`, retaining Nagios
permissions, CSRF protection and any configured command comment fields. Read-only
or unauthorized users receive the native Nagios denial.

After Nagios acknowledges submission, the cockpit rereads program status up to
15 times, waiting one second between responses, and updates the indicators only
when the new state is observed.
An acknowledgment means the command was queued, not that the new state is already
active. If confirmation is delayed, the interface reports that explicitly and
does not automatically resubmit. The CGI's existing refresh continues to control
page updates; the cockpit adds no reload timer.

The shell has a full-width footer with the Modern UI signature. Its thin green
line follows the same refresh countdown as the cockpit, without another timer or
automatic reload. Pages without that countdown retain the static footer. Both
frames reserve space above it, so it never covers the last rows or sidebar items.
The footer follows the selected dark/light theme and reduced-motion preference.

## Building a release package

Run `python3 scripts/build-release.py` from the checkout, then
`php scripts/check-release.php` in a PHP environment with the Zip extension.
The generated ZIPs stay local until you attach them to a GitHub release.
Publish both assets on the same release. The tools ZIP must
contain only `scripts/sysadmin-users.php`. The web ZIP must contain `share/index.php`, `share/stylesheets/...`, and the other
files under a single `share/` prefix. A ZIP containing `index.php` at its root
is rejected by the browser updater. The builder checks source/archive parity;
the PHP check runs the real extractor and overlay installer in a temporary
directory, verifies local configuration preservation, and rejects unsafe paths
and symlinks. Local `config.php` files are excluded from the package.

## Browser updates

Click **Check updates** in the sidebar. When a newer release is available, users
listed directly in `authorized_for_system_commands` in Nagios `cgi.cfg` (or an
authenticated user when that setting is `*`) can click **Update now** and confirm.
Users marked as read-only in `authorized_for_read_only` cannot install updates.
The server downloads the official release's `share.zip`, checks its SHA-256 digest,
and copies its files into the existing Nagios `share` directory.

Existing `modern-ui-config.php` and files named `config.php` are preserved. Missing
configuration files are installed from the package. Files absent from the release
are retained; changes made directly to distributed interface files are overwritten.
The updater does not rename or replace the entire `share` directory.

When upgrading an older installation, remove the retired `share/host_detail.php`,
`share/hostgroups.php` and `share/hostgroups_summary.php` files during deployment;
these files are no longer distributed or linked by the interface.

Browser installation requires PHP cURL and Zip, working PHP sessions, outbound
HTTPS access to GitHub, a writable temporary directory, and write access for the
web server user to `share` and the destination subdirectories. The interface
reports missing prerequisites or copy errors. It never runs `sudo` or changes
server permissions. Authorization through contact groups alone is not supported
by the updater; list the intended administrator usernames directly.

Each file is replaced with a complete copy, and the version file is updated last.
This is a file overlay, without a whole-installation rollback: if copying is
interrupted, check for updates and retry, or install `share.zip` manually. Keep a
backup of local customizations. Reload the page after a successful update.

Install the version introducing this feature manually once; subsequent releases
can then be installed from the browser.

## Modern UI Configuration

Edit `share/modern-ui-config.php` (installed as
`/usr/local/nagios/share/modern-ui-config.php`). Keep the direct-access guard at
the top. Only these display preferences are sent to the browser:

```php
    'timezone' => '',
    'language' => '',
    'live_refresh_seconds' => 30,
```

The browser updater preserves your local file. **Update the PHP pages before
adding SSH or RDP settings** because older pages sent the entire array to JavaScript.
For remote access, copy the required `ssh` or `rdp` section and optionally
`sysadmin` from the [template](share/modern-ui-config.php) into the local
array. Follow the [setup guide](docs/SYSADMIN.md) before enabling either protocol.

| Timezone | Language | Result |
| --- | --- | --- |
| Empty | Empty | Browser timezone and browser language |
| Set | Empty | Configured timezone and its associated language |
| Empty | Set | Browser timezone and configured language |
| Set | Set | Configured timezone and configured language |

For example, `timezone => 'Europe/Rome'` and `language => 'it'` display Rome time
and Italian dates even on a US device. Use a valid IANA timezone and a language
tag such as `it`, `en-GB`, `de`, `fr`, or `es`.

When only a timezone is configured, `Europe/Rome` selects Italian,
`Europe/Vienna` and `Europe/Berlin` German, `Europe/Paris` French, and
`Europe/Madrid` Spanish. Other configured timezones use English.
Invalid timezone overrides fall back to the browser timezone, then UTC.
Invalid or unsupported language overrides use the automatic language rule;
English is the final language fallback.

These settings apply to the digital dashboard clock and all dates in
`live.php` (last file update, state changes, trend axis, range and tooltips).
Language affects dates only; interface labels are unchanged. Times keep the
24-hour format. PHP renders UTC/English fallback dates if JavaScript is unavailable.

`live_refresh_seconds` must be a positive integer; invalid values use 30 seconds.
Keep this configuration when updating the installation. The release version
remains separately managed in `share/modern_ui_version.txt`.

## Nagiosgraph Modern Integration

`nagiosgraph_modern` reads existing performance data. It does not collect performance data or create RRD files. For Nagiosgraph, `insert.pl` creates and updates the files using its map rules; see the [Nagiosgraph installation guide](https://github.com/JasonRivers/nagiosgraph/blob/master/INSTALL).

By default, the graph backend searches the standard Nagiosgraph RRD directories, including `/usr/local/nagiosgraph/var/rrd`. It expects files named `<host>/<service>___<metric>.rrd`. To select a different path or use PNP4Nagios, copy `share/nagiosgraph_modern/config.example.php` to `share/nagiosgraph_modern/config.php` and edit it. For example:

```php
<?php
return [
    'backend' => 'pnp4nagios',
    'rrd_root' => '/usr/local/pnp4nagios/var/perfdata',
    'rrdtool' => '',
    'status_file' => '/usr/local/nagios/var/status.dat',
];
```

Select `nagiosgraph` for Nagiosgraph data, or `pnp4nagios` for PNP's `RRDPATH`. A nonempty `rrd_root` must be a readable directory; an invalid configured path does not fall back to another directory. `rrdtool` may be left empty for automatic detection. The web server user needs read and directory traversal permissions for the data. PNP support also requires the PHP SimpleXML extension and the XML files next to the RRDs. It reads PNP's `SINGLE` and `MULTIPLE` storage layouts and uses the XML datasource labels; its custom graph templates and warning/critical ranges are not reproduced. The PNP host list comes from XML metadata and is not filtered by `status.dat`. Only service graphs are integrated here; PNP host performance data is not integrated as a Nagios host graph.

The package includes only `config.example.php`, so the separately created `config.php` is retained when the release files are copied over an installation. Keep a backup of this local configuration. The PNP reader has been tested with synthetic data and still needs validation against real installations.

If you want graphed services to use the new graph page and hover preview, update your `graphed-service` template:

```cfg
define service {
       name graphed-service
       action_url /nagios/nagiosgraph_modern/show.php?host=$HOSTNAME$&service=$SERVICEDESC$' target='main' onClick='parent.hideModernGraphPopup()' onMouseOver='parent.showModernGraphPopup(this,event)' onMouseMove='parent.moveModernGraphPopup(event,this)' onMouseOut='parent.hideModernGraphPopup()' rel='/nagios/nagiosgraph_modern/show.php?host=$HOSTNAME$&service=$SERVICEDESC$&range=24h&embed=1
       register 0
       notification_interval 1440
}
```

Make sure `index.php` loads:

```html
<script src="nagiosgraph_modern/popup.js"></script>
```

## Notes

- Tested on Nagios Core `4.5.x`
- Modifies CSS, images, PHP and JavaScript
- **System** follows the device theme (`prefers-color-scheme`) and updates without a reload. It is the default when there is no saved preference. **Light** and **Dark** stay fixed even when the device theme changes. The browser remembers your selection in `localStorage` and syncs it across tabs. Select **System** to clear a saved override.
- Includes optional Nagios configuration changes for `action_url`
- Includes optional cron configuration for live trend history
- Fully reversible by restoring the original files

## Credits

Original UI: Nagios Core  
Modernization and standalone pages: community-driven

### Contributors

- Stefano Molisso — project author and maintainer
- Claude Sonnet / Claude Code (Anthropic) — AI-assisted development
- Codex (OpenAI) — AI-assisted development, classic CGI layout refinement and release preparation

PRs welcome.

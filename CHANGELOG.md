# Changelog

All notable changes to this project will be documented in this file.

---

## [0.15.2] - 2026-12-31

### Fixed
- Keep CRITICAL, WARNING and UNKNOWN badges centered in the Status column for acknowledged service problems and services in scheduled downtime.

### Upgrade
- Update `share.zip` through the browser or manually. Sysadmin Tools 1.0.0 is unchanged.

---

## [0.15.1] - 2026-12-31

### Fixed
- Speed up Hosts and Services in Firefox by identifying the page layout once instead of repeatedly checking the entire table as rows load.
- Apply the modern layout as soon as the status table is ready and keep the sidebar selection in sync during navigation.
- Prevent Live Overview from reloading in a loop when the system clock changes. Use the same clock for Last refresh and Local time.
- Skip the standard Page Tour video when Firefox loads status pages inside Modern UI. Keep pagination visible when the tour is disabled.
- Keep the sidebar available on installations that lack the Sysadmin Tools version check.

### Documentation
- Show SSH and Remote Desktop sessions in the README gallery. The full [screenshots directory](screenshots/) still includes Performance Information and Process Information.

### Upgrade
- Update `share.zip` through the browser or manually. Sysadmin Tools 1.0.0 is unchanged.

---

## [0.15.0] - 2026-12-31

### Added
- Open SSH terminals and Windows Remote Desktop sessions from Host Information. Both are opt-in and run through the Nagios server.
- Unlock remote access with a personal SQLite account under **General → Sysadmin mode**. The amber footer identifies the operator and provides an exit button. Configurable defaults lock access after 30 idle minutes or 8 hours total.
- Restrict remote connections by Nagios identity, host visibility, host flags, IP or CIDR lists and HTTPS origin. Support trusted TLS proxies and first-use verification of SSH host keys and RDP certificates.
- Support interactive SSH login or a server-side key, per-connection Windows credentials and optional RDP text clipboard transfers.
- Distribute Sysadmin Tools 1.0.0 separately in `sysadmin-tools.zip`. Manage personal accounts from the CLI and see a sidebar notice when the tool is missing or outdated.

### Changed
- Align expanded Status Information with service names and give details a neutral background in Status and Live Overview.
- Expose only display preferences from `modern-ui-config.php` to browser code.

### Upgrade
- The browser updater still uses only `share.zip` and preserves local settings. Update the UI first. For optional remote access, follow the [installation guide](docs/SYSADMIN.md).

---

## [0.14.7] - 2026-12-29

### Changed
- Choose **Light**, **Dark** or **System** with a compact three-button selector in the sidebar. The selected mode stays highlighted when the sidebar is collapsed.
- Keep Light and Dark fixed even when they match the current device theme. System follows device changes automatically. Existing saved preferences are preserved.
- Remove the Modern badges next to Live Overview and Nagiosgraph.

---

## [0.14.6] - 2026-12-29

### Added
- Expand or collapse Status Information for all services on the current page with one button next to **Limit Results** in Services and Service Problems.
- Remember the last bulk selection in the browser across automatic refreshes. Individual rows can still be opened or closed independently.

### Changed
- Update the Service Problems screenshot to show expanded details.

---

## [0.14.5] - 2026-12-29

### Added
- Open all services for a host, including healthy ones, from the monitor icon in Active Incidents on Live Overview.

### Changed
- Increase host logos from 17 to 26 px to match the Status pages. Place the problem count below the host name to make room for the shortcut.
- Update the light and dark Live Overview screenshots.

---

## [0.14.4] - 2026-12-29

### Added
- Open all services for a host from the monitor icon in Services and Service Problems, even when filters hide healthy services.

### Changed
- Place larger host logos next to host names. Keep the monitor shortcut aligned separately from status indicators in Hosts.
- Refresh five screenshots of host and service views.

### Fixed
- Prevent red backgrounds on status icons in light mode for DOWN hosts.
- Keep **Refresh view** as the only return action after successful commands in the shared dialog, including host and service downtime. This preserves the current filters.

---

## [0.14.3] - 2026-12-29

### Changed
- Follow the device’s light or dark theme by default and update immediately when it changes. The sidebar switch still lets you override the device setting. Select the current device theme again to resume automatic updates.

Thanks to @Llenas09 for contributing this feature in [PR #6](https://github.com/smolisso/nagios-modern-ui/pull/6).

---

## [0.14.2] - 2026-12-29

### Changed
- Give host and service status links compact SVG icons styled to match Quick Actions, preserving their destinations and tooltips.
- Replace the service details list icon in Hosts with a monitor and pulse, separated from the host logo by 10 px.
- Refresh seven screenshots of Hosts, Services and Live Overview.

### Fixed
- Improve contrast for acknowledgment and comment icons on warning rows in dark mode while retaining distinct colors in light mode.

---

## [0.14.1] - 2026-12-29

### Changed
- Show **Remove problem acknowledgment** for acknowledged hosts and services in Status quick actions. A host acknowledgement leaves the service action independent.
- Compact the quick action buttons and column, align the handled-problems toggle to the right and refresh five Status screenshots.

### Fixed
- Hide the native Done link after successful Status quick actions so users can refresh the filtered list without navigating back through CGI history.

---

## [0.14.0] - 2026-12-28

### Added
- Expand Status Information beneath each service or host in native Status detail lists, with the control beside the name and service details confined to the service area
- Add icon-only quick actions for re-scheduling checks, scheduling downtime and checking all services of a host; offer acknowledgement only for active problems and keep the native Nagios confirmation form
- Include an interactive mockup of the service problem actions

### Fixed
- Keep host names and their native icons aligned in Host Status after adding the expansion control

---

## [0.13.3] - 2026-12-22

### Fixed
- Keep the severity filters clear of Limit Results in Services > All Problems, including on narrow screens

### Changed
- Group All services, Critical, Warning and Unknown into a compact selector with native Nagios severity counts
- Align Local time to the right and show Nagios Core uptime, the latest host or service check and checks per minute alongside it
- Show the last refresh time and browser page load duration below the Next refresh progress bar

---

## [0.13.2] - 2026-12-21

### Fixed
- Show only the refresh icon inside the Next refresh card on Live Overview and Status pages; keep the labeled Refresh now action in the page header

---

## [0.13.1] - 2026-12-21

### Changed
- Show a Refresh now button at the right of the Next refresh card on Live Overview and native Status views, while keeping the header refresh action
- Use the same blue header refresh button on Live Overview as on Status views

---

## [0.13.0] - 2026-12-20

### Changed
- Give Live Overview, native Host/Service Status and Host/Service Group views a shared flat dashboard with colored summary tiles, compact network controls, status rings, refresh timing and availability history
- Keep network controls visibly clickable with green enabled and amber disabled states, and preserve readable white text on summary tiles in the light theme
- Increase the sidebar version, update-button and update-message text sizes
- Refresh ten dashboard, status and group screenshots for the new layout

---

## [0.12.10] - 2026-12-18

### Added
- Add a Refresh now button to the shared Live Overview and native Status countdown, including Host/Service Problems; reload the current URL and restart the automatic refresh interval
- Add an external-link icon beside the host address in Host Information, opening the HTTPS host address in a new tab by default
- Support a separate, case-insensitive `_associated_url` custom host variable for website URLs with custom ports or DNS names, read from the effective Nagios object cache through an authenticated endpoint with host permission checks; preserve existing graph `action_url` links

---

## [0.12.9] - 2026-12-12

### Fixed
- Fill the available Active incidents panel width even with short service names, while preserving aligned columns, single-line alarms and horizontal scrolling for longer content

---

## [0.12.8] - 2026-12-11

### Changed
- Show matching service-problem counts beside host names in native service Problems lists, using the filtered rows on the current page
- Align Live Overview Active incidents with the native Problems lists: separate host boxes with host-state accents, compact severity badges with SVG icons, matching row tints and single-line host/service rows with horizontally scrollable Last check, Duration and Attempt columns, and expandable Status Information details

---

## [0.12.7] - 2026-12-11

### Changed
- Add a green leading bar to UP host identity boxes in service lists, keeping their background neutral and preserving the red bar for DOWN hosts

---

## [0.12.6] - 2026-12-11

### Fixed
- Keep host identity cells in separate neutral boxes in service lists, reserve host red tint and red leading bar for native DOWN states, and always start service severity tints and leading accents at the service column; preserve empty host gaps on continuation rows

---

## [0.12.5] - 2026-12-11

### Fixed
- Align all Logs & Alerts state badges on a dedicated second line below the event kind and HARD/SOFT metadata, consistently across desktop and mobile

---

## [0.12.4] - 2026-12-11

### Changed
- Align native status pagination surfaces, links and the active page with the shared matte palette
- Apply the same state-row design to native host details, including UP, DOWN, UNREACHABLE and PENDING
- Restyle OK, CRITICAL, WARNING and UNKNOWN service-detail rows with subtle severity tints, a leading accent and compact SVG state badges in dark and light themes; preserve native links, handling icons and shared host cells

---

## [0.12.3] - 2026-12-11

### Added
- Add toggleable CRITICAL, WARNING and UNKNOWN severity buttons beside the Services > All problems title, using native server-side filtering while preserving handling, sorting and page-size settings

---

## [0.12.2] - 2026-12-10

### Fixed
- Size the shell frames and footer to the visible mobile viewport and bottom safe area instead of a fixed 100vh, keeping page-end controls reachable when browser controls or the keyboard change the available height

### Changed
- Allow multiple event states in Logs & Alerts, including combined analytics, canonical paginated queries and URL/local-history restoration; retain legacy single states and problem/recovery shortcuts

---

## [0.12.1] - 2026-12-10

### Changed
- Align all neutral service-detail columns with the shared matte palette, including check time, duration, attempt and status information; retain severity colors

---

## [0.12.0] - 2026-12-10

### Added
- Unify Event Log and Alerts History/Summary/Histogram in **Logs & Alerts**, with Events and Analytics views, shared filters and modern dark/light layouts
- Search current and archived uncompressed logs by date/time, host, service, text, event category, exact state and HARD/SOFT state type; support historical object names, timezone-aware hourly/weekday filters and bounded server-side pagination
- Analyze the full selected interval with separate alert/recovery/notification counts, daily totals, top hosts/services and hourly/weekday distributions; chart drilldowns open matching events, and interrupted analyses remain explicitly partial
- Add five screenshots covering Logs & Alerts, Analytics, light theme, Performance Information and Process Information

### Changed
- Replace the old Alerts submenu with a single Logs & Alerts entry; existing report links inside the shell retain host/service context and route to the unified views
- Add compact type-to-suggest host/service filters, clickable object names and severity badges, and subtle state-colored event rows
- Add local Back/Forward controls for log filters, views and cached result pages; preserve filters/view in shareable URLs while keeping local navigation out of browser history
- Synchronize framed pages with bookmarkable shell URLs, restore destinations on reload and support browser Back/Forward without duplicate iframe steps; retain native POSTs and command dialogs
- Rebuild Performance Information with check coverage, execution/latency summaries, full metric tables and buffer capacity indicators
- Redesign Process Information with version/PID/uptime summaries, monitoring feature states, grouped native command links and complete process details
- Keep Logs & Alerts responsive inside the shell instead of applying legacy fixed-width CGI scaling

### Access and validation
- Retain native system-information permission for full logs; object-only users see authorized alert/downtime/flapping history using host/service grants, contacts, contact groups and escalations, including in suggestions and analytics
- Add log parser, archive pagination, aggregation, permission and cursor regression checks; unreadable sources, rotation and denied access remain explicit errors

---

## [0.11.3] - 2026-12-09

### Changed
- Open native host/service/group command confirmations in an accessible modal without leaving the current view; retain native forms, CSRF fields, validation, reset and submission responses, pause CGI refresh during editing, and offer refresh after confirmed submission
- Make command dialogs narrower and content-sized, hide the embedded information box while retaining the command heading, and collapse native descriptions/instructions under an accessible details control while preserving the original form nodes
- Restyle cmd.cgi with the shared matte palette, flatter form cards and responsive controls in both themes, including existing Live Overview command dialogs

### Fixed
- Open the command-page fallback in the current main frame so the shell and selected theme remain active
- Load modal CSS after cancelling native CGI refresh so a cold cache cannot leave the popup unstyled; ignore the command iframe's initial blank load and clear temporary access warnings when the native form loads
- Unify native table headers and SVG sorting controls across Host and Service status/problem lists, filtered group details and Scheduling Queue; preserve native sort URLs and keyboard access in both themes

---

## [0.11.2] - 2026-12-08

### Changed
- Refresh the supplied Host Information, Host Group Summary, Live Overview, Problems and Status screenshots
- Modernize native Host/Service Trends in the shell with shared matte panels, report settings, state-duration summaries and an accessible timeline backed by native image-map intervals and zoom links; retain the original graph and readable fallback for unsupported maps
- Use consistent local SVG sidebar icons with distinct group views and host/service problem symbols; fix the duplicate Problems icon and compact control alignment, and provide full accessible submenu labels
- Apply the shared operational cockpit, group health bars, responsive cards and native Grid service chips to Service Groups Overview, Summary and Grid, preserving CGI filters, links and authorization

### Fixed
- Correct the 0.11.2 package layout to include the share/ prefix required by the browser updater; add a release builder and real extraction/overlay checks to prevent publishing an incompatible archive again (packaging correction, 2026-12-09)
- Keep the Include handled / Exclude handled button the same compact size in Host and Service Problems, overriding generic CGI button typography
- Avoid forced table layout while reading the native refresh interval, update clock/countdown text without replacing DOM nodes, and defer offscreen group-card rendering
- Show the shared cockpit on group pages even when no groups are defined, no results match or Nagios denies access; preserve native diagnostic messages
- Match Host Down totals and chart segments to Service Critical red in both themes, including Host Groups totals and linked counter text

---

## [0.11.1] - 2026-12-08

### Changed
- Simplify Problems navigation to one All problems entry for services and hosts; open unhandled results by default and add an Include handled toggle backed by native Nagios filters before pagination
- Show only unhandled problems in Live Overview Active incidents by default, with a persistent Include handled / Exclude handled toggle, filtered host/problem counts and explicit empty states
- Place a more visible Include handled / Exclude handled button beside native Host/Service Problems titles and keep its action label synchronized on Live Overview
- Translate the availability trend caption to Overall
- Refresh Live Overview dark/light and Service Problems screenshots
- Treat service incidents under acknowledged hosts or hosts in scheduled maintenance as handled, preserving the complete snapshot for totals, health map and ownership

---

## [0.11.0] - 2026-12-08

### Fixed
- Keep graph line, legend and summary colors stable when series are toggled or a time range changes
- Average available RRD samples without discarding partially populated buckets, link brief gaps with faint dashed segments and leave prolonged outages open; reject non-finite values, retain small measurement precision and qualify auxiliary column names with their metric
- Restore graph tooltips through the zoom overlay, safely render metric text and position tooltips within scaled charts
- Reset graph zoom on range/host/service changes, ignore superseded data and service-list responses, and handle embedded loading errors without stale chart state
- Keep graph time-axis edge labels inside the chart and constrain Nagiosgraph file discovery to the requested host directory

### Changed
- Clarify Problems navigation with separate Services/Hosts categories, All problems and Unhandled links, descriptive labels and a quiet activity icon; remove Network Outages from the sidebar
- Retire standalone Host Groups PHP pages and keep only Overview, Summary and Grid in the sidebar without Classic badges
- Redesign all native Host Groups views (Overview, Summary and Grid) with the shared operational cockpit, host/service rings, refresh timer, clock and availability; add group service-health bars, accurate visible counts, quiet state badges and clickable Grid service chips while preserving native filters and links
- Match sidebar surfaces, borders, hover and active navigation colors to the shared matte palette in both themes
- Align Nagiosgraph with Live Overview and native Host/Service Information using shared theme colors, flat panels, compact controls, typography and responsive scale
- Redesign native Host Information inside the Modern UI shell with host identity/state, snapshot metrics, diagnostics, grouped actions and preserved native comments
- Extend the same layout to native Service Information with semantic service states, complete check output, parent-host navigation, service check metrics and preserved service commands/comments
- Match Host Information to Live Overview colors, flat panels, borders, typography and responsive scale while preserving its layout and native actions
- Keep Schedule a check of all services on this host prominently visible and remove Locate host on map from the enhanced page
- Remove the standalone host service detail page and its sidebar entry; route host links and cards in Live Overview and Problems to native Host Information

### Upgrade notes
- Remove retired `share/host_detail.php`, `share/hostgroups.php` and `share/hostgroups_summary.php` from existing installations; the ZIP updater preserves files absent from the archive
- Native Host/Service and Host Groups enhancements apply inside the Modern UI shell; direct CGI access remains available

---

## [0.10.7] - 2026-12-07

### Security
- Require Nagios authentication before modern PHP pages and JSON endpoints read monitoring data, preserving configured authentication-disabled, default-user and SSL identity settings
- Reject requests when the Nagios authentication configuration is unavailable and ignore forwarded identity headers
- Block direct requests to distributed helper includes and default PHP configuration files while retaining normal PHP inclusion
- Restrict the historical snapshot writer to PHP CLI execution, preserving its cron command and output

### Validation
- Add disposable HTTP regression fixtures for authentication, direct-access protection, updater authorization and CSRF rejection, graph listings and CLI snapshot generation
- Verify identical authorized page responses against the previous version; retain the existing object visibility and native CGI command flows without layout changes
- Document the authentication-only scope, server protection of static data, and preservation of local configuration files

---

## [0.10.6] - 2026-12-03

### Added
- Host health map detail box on hover, keyboard focus or tap, showing the host state and the names and states of all non-OK or pending services from the complete snapshot
- Persistent host inspection after a click, dismissible with Escape or a click outside the map

### Fixed
- Positioned the host detail box close to its tile with CSS zoom taken into account, keeping it within the viewport
- Expanded host-map hit areas to cover the gaps between tiles and resolved pointer selection from cell coordinates for reliable clicks under CSS zoom

---

## [0.10.5] - 2026-11-30

### Fixed
- Kept the movable Live Overview network-status widget vertically stacked at tablet and foldable widths, preventing its controls and refresh countdown from overflowing beneath adjacent widgets

---

## [0.10.4] - 2026-11-30

### Changed
- Grouped Live Overview active incidents by host, showing each host once and keeping all its problems together in severity order
- Removed the unhandled badge from active incident cards
- Tightened spacing between incident host groups and increased padding inside severity cards
- Removed Problems Overview from the sidebar and pointed health-map host links to classic host service details
- Replaced acknowledgement and hard/soft counters in the operational summary with a prominent total and six theme-aware metric cards for affected hosts/services, Warning, Critical, Unknown and service flapping
- Counted all flapping services, including those currently OK, and muted zero-value summary cards
- Linked Live summary numbers to classic Service/Host Problems and severity/flapping filters in `status.cgi`, replacing links to Problems Overview, and added a diagnostic tooltip naming services actually marked as flapping
- Updated the default widget order: cockpit, incidents/impacted hosts, host map/summary, oldest problems/ownership/incident age
- Made the host map reflow compact square tiles across the full widget width, including after resizing or moving it
- Reduced the height of both the host map and operational summary with tighter summary cards

### Fixed
- Fixed tiny Live Overview dials and overflowing text on mobile WebKit by skipping legacy CGI scaling for the responsive Live page and normalizing mobile text sizing
- Kept the mobile Live Overview heading clear of the floating sidebar toggle

---

## [0.10.3] - 2026-11-28

### Added
- Customizable Live Overview with 11 widgets, drag/tap/keyboard reordering, visibility controls and browser-local layout persistence
- Host health map with host inspection, problem ownership indicator and incident age histogram using the complete Nagios snapshot

### Changed
- Shared the Status cockpit, clock, command controls and ring appearance with Live Overview
- Paused Live Overview refresh while editing widgets and removed the duplicate availability chart

### Fixed
- Kept cockpit ring and legend colors reactive to CSS variables, including delayed stylesheet loads and shell cache refreshes
- Restored ring reflections and rotating ticks for mouse input on devices whose primary pointer is touch
- Matched Status and Live ring colors in both themes and restored the Live footer refresh progress
- Restricted modern service graph icons and previews to services with an effective action URL in the object cache

---

## [0.10.2] - 2026-11-27

### Added
- Pointer-following metallic light reflections on the Host Status and Service Status rings
- Slow rotation of the outer dial ticks during mouse hover, pausing in place when the pointer leaves

### Changed
- Increased status legend labels and values by 20% for better readability
- Kept hover effects inactive for touch input and disabled tick rotation when reduced motion is preferred

---

## [0.10.1] - 2026-11-25

### Fixed
- Preserved cockpit indicator colors in host detail views, overriding generic CGI button styles

---

## [0.10.0] - 2026-11-25

### Added
- Cockpit layout for classic host/service details, with coordinated host and service instruments and a compact operations panel
- Program indicators for notifications, active/passive host and service checks, and event handlers, with explicit mixed and unavailable states
- Clickable cockpit indicators opening native `cmd.cgi` confirmation, separate host/service actions, and state verification after command submission
- Full-width, theme-aware footer with the Modern UI signature and a green line synchronized with the existing refresh countdown

### Changed
- Reused native CGI totals, links, warnings, refresh countdown, filters and sort controls in the cockpit
- Retained availability ranges, timezone/language settings and the digital clock across responsive dark and light layouts
- Removed the analog clock and mode toggle; the dashboard now always displays digital time
- Hid the native Page Tour widget across all pages
- Compacted cockpit panels and availability bars, aligned the operations panel with the instruments, right-aligned the clock with a larger left-side heading, and hid the Display Filters panel
- Removed the native notifications-disabled notice across all CGI pages displayed through Modern UI, preserving other process warnings

---

## [0.9.8] - 2026-11-25

### Added
- Browser installation of newer Modern UI releases from the sidebar, using the official `share.zip` package and SHA-256 verification
- Session-protected administrator update requests, destination checks and a lock against concurrent updates

### Changed
- Release files are copied over the existing `share` directory, preserving existing `modern-ui-config.php`, files named `config.php`, and files absent from the package
- Documented browser update requirements, file replacement behavior and recovery after an interrupted copy
- Updated version metadata and rebuilt `share.zip` for `0.9.8`

---

## [0.9.7] - 2026-11-23

### Added
- Optional graph configuration for the backend, RRD directory, rrdtool and Nagios status file
- Initial PNP4Nagios graph backend for SINGLE and MULTIPLE RRD layouts, using datasource labels from PNP XML files

### Changed
- Documented graph data sources, configuration, requirements and PNP limitations; tested with synthetic data, with real-installation validation still pending
- Updated version metadata and rebuilt `share.zip` for `0.9.7`

---

## [0.9.6] - 2026-11-22

### Added
- Shared `modern-ui-config.php` configuration for timezone, date language and Live Overview refresh interval
- Optional timezone and language overrides, with browser settings used by default and timezone-based language selection when only a timezone is configured

### Changed
- Applied the selected timezone consistently to digital and analog dashboard clocks and all Live Overview timestamps, including state changes and trend labels and tooltips
- Localized dashboard availability range labels, including `7gg`/`30gg` in Italian and `7d`/`30d` in English
- Removed the separate `$liveTimezone` setting; Live Overview retains UTC fallback timestamps when JavaScript is unavailable
- Updated configuration documentation and version metadata; rebuilt `share.zip` for `0.9.6`

---

## [0.9.5] - 2026-11-19

### Added
- Gradient-colored digital clock seconds matching the availability trend bars
- Static neural-network SVG background with 187 nodes and 506 connections, fading from the lower-right corner and scaling with the viewport

### Changed
- Refresh status JavaScript and embedded CGI stylesheet cache keys automatically when the source files change
- Updated version metadata and rebuilt `share.zip` for `0.9.5`

---

## [0.9.4] - 2026-11-18

### Fixed
- Removed uneven hover patches around service names and action icons by making nested CGI table surfaces transparent

### Changed
- Made hover feedback more visible across host and service detail cells in both dark and light themes, with a balanced intensity that preserves status colors
- Updated version metadata and the status script cache version; rebuilt `share.zip` for `0.9.4`

---

## [0.9.3] - 2026-11-17

### Fixed
- Removed native action-icon tooltips overlapping graph previews
- Matched Unknown service totals, dashboard charts and legends to the purple status-table color
- Enlarged graph previews and aligned embedded chart dimensions to keep bottom axis labels visible

### Changed
- Updated version metadata and the status script cache version; rebuilt `share.zip` for `0.9.3`

---

## [0.9.2] - 2026-11-16

### Added
- Icon-only digital/analog clock toggle with a saved preference, fixed button position and theme-aware hour, minute and second hands
- Native-refresh countdown and progress bar below LIVE, with English labels and automatic hiding when refresh is disabled

### Changed
- Enlarged clock typography and refined the compact clock layout, placing the time zone beneath LOCAL TIME
- Made the LIVE halo more visible and unified dark-theme OK/UP colors across totals, donut charts, legends and status badges
- Optimized mobile dashboards with side-by-side state charts and clocks, larger charts with legends on the right, and hidden availability history
- Updated version metadata and the status script cache version; rebuilt `share.zip` for `0.9.2`

### Fixed
- The main shell now selects mobile or desktop dashboard layout before the sidebar width is subtracted from the iframe viewport
- Desktop layouts retain all three totals cards without overlaps on narrow embedded pages
- Added distinct dark-theme outlines to host-detail timing and output cells

---

## [0.9.1] - 2026-11-16

### Added
- Compact global availability history beside the status-page clock, sourced from the same snapshot as Live Overview
- Accessible 24h, 7gg and 30gg range selectors with session persistence, sample tooltips, adaptive scale and explicit unavailable-data handling

### Changed
- Aligned dashboard columns with the upper totals cards and moved each panel directly below its corresponding summary on desktop
- Right-aligned the clock, emphasized time digits and displayed full Italian day and month names
- Expanded the compact trend area while retaining responsive stacking on smaller screens
- Updated version metadata and status script cache version; rebuilt `share.zip` for `0.9.1`

### Fixed
- Centered host state labels inside the Host Information badges without changing their dimensions or colors

---

## [0.9.0] - 2026-11-16

### Added
- Host and service status dashboards with donut charts sourced from the native totals, linked state legends and a local clock showing seconds, date and time zone
- Refresh-aware LIVE badges with a slow green halo and reduced-motion support
- Theme-specific SVG and GIF interface icons, with opposing animated flapping arrows generated from the same SVG animation samples

### Changed
- Moved status titles and LIVE badges to the upper left, replaced the visible Display Filters summary with dashboard panels and preserved active filters and native links
- Made interface icon backgrounds transparent, retaining the graph icon background only in the dark theme
- Improved the information icon with a clearer symbol and identical dark strokes in both themes
- Used the stronger light-theme CRITICAL and WARNING badge colors in service totals, charts and legends
- Updated installation documentation, icon rendering tools and the status script cache version; rebuilt `share.zip` for `0.9.0`

### Fixed
- Single-host status layouts no longer reserve empty CGI columns or push the clock below the dashboard on desktop
- Transparent status icons retain dark strokes on yellow WARNING cells in the dark theme

---

## [0.8.2] - 2026-11-13

### Changed
- Enlarged host type and operating system logos from 17px to 22px in status tables, preserving their proportions and keeping adjacent action and state icons unchanged
- Bumped the Modern UI version and README badge to `0.8.2` and rebuilt `share.zip`

---

## [0.8.1] - 2026-11-12

### Added
- Clean SVG sorting controls with active-direction highlighting, accessible labels and keyboard focus, retaining the native CGI links and filters
- A continuous, theme-aware vertical divider between Attempt and Status Information that follows column resizing

### Changed
- Reduced the gap between service filters and results
- Made timing and attempt columns slightly smaller while emphasizing service names
- Moved the native sorting summary above the table, opposite Limit Results
- Retained the original row colors across all columns, including Status Information
- Bumped the Modern UI version and README badge to `0.8.1` and rebuilt `share.zip`

---

## [0.8.0] - 2026-11-12

### Added
- Consistent SVG icons for graphs, comments, downtime, flapping and information, with matching GIF exports at the original sizes for classic CGI compatibility
- A rendering script to regenerate the GIF icons from the SVG sources

### Changed
- Refined the shared light-theme state palette with subtle row backgrounds and distinct WARNING, CRITICAL and UNKNOWN badges
- Modern PHP pages use the SVG graph icon; classic CGI icon paths remain compatible
- Inset command-result messages to match the Host Information content width while retaining left-aligned text and responsive sizing
- Updated icon installation instructions and rebuilt `share.zip` for `0.8.0`

### Fixed
- Readable text and distinct pale-yellow styling for WARNING services during scheduled downtime
- Softer purple rows and badges with readable text for UNKNOWN services during scheduled downtime, in both themes
- Nested state links and summary text contrast in the light theme
- Removed the unwanted light-theme page-title border on classic status pages

---

## [0.7.7] - 2026-11-11

### Added
- Sidebar Quick Search matches complete or partial configured IP addresses as well as host names, including IPv6
- Configured addresses below host names in suggestions, with a host-name-or-IP input hint

### Changed
- Read addresses from `objects.cache` for hosts present in `status.dat`; preserve name suggestions when the object cache is unavailable
- Selecting an address match opens the corresponding host, while retaining optional free-text CGI searches
- Bumped the Modern UI version and README badge to `0.7.7` and rebuilt `share.zip`

---

## [0.7.6] - 2026-11-11

### Added
- Compact copy icons beside the actual host name and configured address on classic Host Information pages opened inside Modern UI
- Temporary green checkmark after a successful copy, with clipboard fallback and accessible button labels

### Changed
- Kept copy feedback inside the icon, without adding visible messages or changing the identity card layout
- Load copy-control styles alongside the script to avoid stale CGI stylesheet caches
- Bumped the Modern UI version and README badge to `0.7.6` and rebuilt `share.zip`

---

## [0.7.5] - 2026-11-10

### Added
- Host autocomplete in the sidebar Quick Search, with case-insensitive partial-name matching and mouse or keyboard selection
- Scrollable suggestions with wrapping host names and colors for both themes

### Changed
- Preserved free-text CGI searches and results in the central panel; suggestions remain optional and search stays available when `status.dat` is unreadable
- Bumped the Modern UI version and README badge to `0.7.5` and rebuilt `share.zip`

---

## [0.7.4] - 2026-11-04

### Fixed
- Restored readable dark text and service links on light-red CRITICAL service rows during scheduled downtime
- Matched the CRITICAL status badge to the light-red downtime row in both themes, while preserving the active CRITICAL styling

### Changed
- Bumped the Modern UI version and README badge to `0.7.4` and rebuilt `share.zip`

---

## [0.7.3] - 2026-11-03

### Changed
- Enlarged only the classic command form card by 18%, including its fields, checkboxes and Commit/Reset buttons, while retaining the shared page scale and information header
- Added more spacing before Command Options and Command Description in both themes
- Bumped the Modern UI version and README badge to `0.7.3` and rebuilt `share.zip`

---

## [0.7.2] - 2026-11-01

### Fixed
- Applied the compact service-detail layout to classic host details, including Hosts, Host Problems and Unhandled filters, even when no hosts match
- Unified host-detail header panels, status counters, navigation, filters and table spacing in both themes, with column alignment adapted to the five-column host table

### Changed
- Bumped the Modern UI version and README badge to `0.7.2`
- Rebuilt `share.zip` with the corrected classic host-detail layout

---

## [0.7.1] - 2026-11-01

### Added
- `host_detail.php`: prominent address card below the host name, sourced from `objects.cache`, with IPv4, IPv6 and configured DNS-name support

### Changed
- Modernized classic host/service extended information with navigation buttons, a compact identity card, a larger logo, a dedicated address bar and aligned state/command panels
- Redesigned classic hostgroup Summary and Overview with responsive group cards, readable state counts and accessible action targets
- Refreshed screenshots for the updated interfaces
- Bumped the Modern UI version and README badge to `0.7.1`
- Rebuilt `share.zip` with the current files

### Fixed
- Removed unwanted light-theme borders around classic extended-information headings without changing dark mode
- Fixed unreadable host names caused by nested row backgrounds in hostgroup Overview

---

## [0.7.0] - 2026-11-01

### Added
- Host autocomplete with partial-name matching and keyboard navigation in `host_detail.php`, `problems.php` and `nagiosgraph_modern/show.php`
- Explicit contributor credits for Claude Code and OpenAI Codex in the README

### Changed
- Refined the classic service status view with compact header panels, filters, consistent table typography and an 85% page scale
- Extended the compact visual style to all classic CGI stylesheets, including reports, logs, notifications, configuration, commands, extended information and tactical overview
- Centralized shared classic CGI colors, typography and spacing in `common.css`, with page-specific adaptations and light-theme support
- Darkened the classic CRITICAL red slightly while preserving the original WARNING yellow
- Increased separation between the status header and service results
- Improved dark-theme contrast for neutral host/service cells and enlarged service action icons and click targets
- Bumped the Modern UI version and README badge to `0.7.0`
- Rebuilt `share.zip` with the current release files; local preview files are not included

---

## [0.6.8] - 2026-11-01

### Fixed
- `share/index.php`: fixed the mobile sidebar toggle turning dark after a tap in the light theme
- Limited the toggle hover effect to devices with a fine pointer and hover support, with theme-aware hover colors

### Changed
- Bumped the Modern UI version and README badge to `0.6.8`
- Rebuilt `share.zip` with the updated release files

---

## [0.6.5] - 2026-04-20

### Changed
- `share/side.php`: moved `Check updates` directly under `Modern UI v ...`
- `share/side.php`: refined width/alignment of `Check updates` button so it no longer stretches across sidebar
- `share/side.php`: adjusted vertical spacing below Nagios logo and lowered version/update controls for cleaner top section balance
- `share/modern_ui_version.txt`: bumped version to `0.6.5`

### Notes
- UI polish release focused on top-sidebar hierarchy and spacing consistency

---

## [0.6.4] - 2026-04-18

### Changed
- `share/live.php`: hero and KPI refinement pass (compact KPI cards, aligned runtime meta cards with trend area, new icon polish, and resized Active incidents cards to match `problems.php`)
- `share/side.php`: blinking Live Overview menu icon behavior retained and synchronized with latest live page styling pass
- `share/modern_ui_version.txt`: bumped version to `0.6.4`

### Notes
- Visual/UI polish release focused on dashboard density and consistency between `live.php` and `problems.php` card sizing

---

## [0.6.3] - 2026-04-17

### Changed
- `share/stylesheets/config.css`: fixed light-theme rendering for the `Notifications are disabled` badge in `config.cgi`, now consistent with other CGI pages (dark red text + matching badge style)
- `share/modern_ui_version.txt`: bumped version to `0.6.3`

### Notes
- Patch release used also to validate the new sidebar `Check updates` flow against a newer published tag

---

## [0.6.2] - 2026-04-17

### Added
- `share/modern_ui_version.txt`: single source of truth for Modern UI version display
- `share/modern_ui_update.php`: backend endpoint for update checks against GitHub latest release
- `share/side.php`: `Check updates` action with inline status feedback (`up to date` / `update available` / error)

### Changed
- `share/side.php`: added visible `Modern UI v ...` label below logo, sourced from version file
- `share/side.php`: redesigned theme switch area (`Theme` panel + dynamic single icon: sun/moon by active theme)
- `share/side.php`: improved sidebar active-state highlight consistency in light theme (main menu and submenus)
- `share/side.php`: refined sidebar overflow behavior so vertical scroll appears only when needed
- `share/side.php`: spacing/alignment polish for theme toggle and top controls

### Notes
- Feature release focused on sidebar UX and maintainability (`versioned UI` + `update check` flow)

---

## [0.6.1] - 2026-04-17

### Changed
- `share/index.php`: improved anti-flicker theme handling while navigating between pages (prevents transient dark/light flash in frame transitions)
- `share/side.php`: fixed light-theme rendering edge case on Firefox for the lower sidebar area
- `share/stylesheets/outages.css`: completed light-theme restyle for `outages.cgi`
- `share/stylesheets/common.css` + `share/stylesheets/status.css`: normalized `Notifications are disabled` badge style and text color across classic CGI pages
- `share/stylesheets/common.css`: adjusted Page Tour widget position to avoid overlap with the signature badge

### Notes
- Maintenance release focused on visual consistency and navigation polish after `0.6.0`

---

## [0.6.0] - 2026-04-16

### Added
- Global theme switch (`dark` / `light`) with persistent user preference via `localStorage`
- New `share/stylesheets/theme.js` used across shell and modern pages

### Changed
- `share/index.php` updated to synchronize selected theme across `side` and `main` frames
- `share/side.php` updated with theme toggle button and improved light-mode behavior
- `share/live.php`, `share/problems.php`, `share/host_detail.php`, `share/hostgroups.php`, `share/hostgroups_summary.php`, `share/nagiosgraph_modern/show.php` updated for full light-theme compatibility
- Graph shortcut icon in modern pages is now always visible (not only on hover)
- Classic CGI styles updated for light mode across:
  - `status.cgi` views
  - `avail.cgi`
  - `trends.cgi`
  - `history.cgi`
  - `summary.cgi`
  - `histogram.cgi`
  - `notifications.cgi`
  - `showlog.cgi`
  - `extinfo.cgi` (types `0/1/3/4/6/7`)
  - `config.cgi`
  - `cmd.cgi`
- Main shared stylesheet (`share/stylesheets/common.css`) extended with broader classic light-theme token overrides

### Notes
- Dark theme remains the default fallback
- Light/dark selection is preserved across browser restarts (standard mode) and resets in private/incognito sessions

---

## [0.5.2] - 2026-04-02

### Changed
- `share/live.php` trend axis labels now switch format by zoom range:
  - `1h`, `6h`, `12h`, `24h` keep hour-based labels (`H:i`)
  - `7d`, `14d`, `30d` now show day-based labels (`d M`)
- Trend range labels and bar timestamps in `share/live.php` now use day-oriented formatting for long ranges (`7d`, `14d`, `30d`)

### Notes
- Fixes the live overview bug where long-range zoom levels still displayed only hours on the timeline

---

## [0.5.1] - 2026-03-31

### Changed
- `hostgroups.php` and `hostgroups_summary.php` now prefer `objects.cache` for Nagios object discovery
- Fallback object parsing now reads only files actually included by `nagios.cfg` via `cfg_file` and `cfg_dir`
- Prevented stale `.cfg` files left in `objects/` from appearing in the modern host group pages when they are not loaded by Nagios

### Notes
- Tested against the new object discovery logic with `objects.cache` present and fallback enabled
- `status.dat` remains the live status source, while object membership stays aligned with the effective Nagios configuration

---

## [0.5.0] - 2026-03-29

### Added
- New `problems.php` standalone problems overview sourced from `status.dat`
- New `host_detail.php` standalone host detail page for host service status drill-down
- New `hostgroups.php` modern host group overview
- New `hostgroups_summary.php` modern host group summary page
- Sidebar link integration for the new modern pages
- Active page highlighting in the sidebar shell

### Changed
- `README.md` updated for version `0.5.0` and current project scope
- `index.php` and `side.php` redesigned again to support:
  - compact and expanded sidebar modes
  - active navigation state
  - modernized Nagios shell behavior
- `live.php` refined with:
  - more compact metadata and KPI blocks
  - stronger severity highlighting on incident cards
  - card-wide navigation to host detail
  - graph shortcut visibility on service incidents
- `hostgroups.php` and `hostgroups_summary.php` updated to resolve host group membership more accurately from Nagios object definitions and template inheritance
- `hostgroups.php` and `hostgroups_summary.php` adjusted for more stable hero layout behavior across sidebar states
- `problems.php` refined to focus more strongly on active incidents and severity-first triage
- `nagiosgraph_modern/` refined with host selection flow, better host icon handling and deeper integration into the navigation shell

### Notes
- Tested on Nagios Core 4.5.x
- Reuses `status.dat`, `hostextinfo.cfg` and Nagios object definitions as data sources
- Reuses existing Nagiosgraph RRD data without modifying Nagios CGI binaries

---

## [0.4.0] - 2026-03-25

### Added
- New `live.php` standalone dashboard replacing the classic tactical overview with a modern operational layout
- KPI rows for host and service states, active incidents, oldest service problems, and most impacted hosts
- Historical availability trend powered by `live_trend_snapshot.php` and periodic JSON snapshots
- `nagiosgraph_modern/` standalone graph frontend with:
  - host and service selectors
  - modern graph rendering from existing Nagiosgraph RRD files
  - human-readable units for disk, memory and traffic metrics
  - drag-to-zoom plus stepwise zoom-out
  - hover preview popup via `popup.js`
- Host logo support in dashboard and graph pages using `hostextinfo.cfg`
- New sidebar entry for `Nagiosgraph Modern`

### Changed
- `README.md` updated for version `0.4.0`, deployment steps, cron setup and graph integration instructions
- `index.php` extended to support the responsive shell and modern graph popup loader
- `side.php` updated to link the Live Overview and Nagiosgraph Modern pages
- Project scope now includes CSS, PHP and JavaScript changes, not just styling tweaks

### Notes
- Tested on Nagios Core 4.5.x
- Includes optional Nagios configuration changes for `graphed-service` `action_url`
- Includes optional cron configuration for historical availability snapshots
- Reuses existing Nagiosgraph RRD data without modifying Nagios CGI binaries

---

## [0.3.1] - 2026-03-24

### Added
- Curated set of service and host **logos** in PNG format, stored in `images/logos/`
- Logos optimized for dark mode with transparent backgrounds where applicable
- Consistent sizing: 256px width, proportional height scaling
- Coverage includes: Operating Systems (Debian, CentOS, Ubuntu), Infrastructure (Proxmox, ESXi), Networking (Fortinet, OPNsense), Applications (Mattermost, Zammad, Nextcloud, and others)
- Updated `README.md` to document logo set and asset conventions

### Notes
- Tested on Nagios Core 4.5.x
- Image assets only — no CSS or PHP changes
- All logos packaged in `share.zip` for easy distribution

---


## [0.3.0] - 2026-03-15

### Added
- New **Dark Blue** color palette — deep navy tones (`#0f1117`, `#141b26`, `#1a2133`, `#1e2d42`) replacing the previous neutral dark gray theme
- **Rounded corners** on tables, status cards, info boxes and badges (`border-radius` applied consistently across all views)
- New `side.php` — fully rewritten sidebar navigation in PHP, replaces the old static HTML sidebar; includes sections: General, Current Status, Reports, System, with Quick Search form
- Theme-aware sidebar: reads `$cfg['theme']` and applies `dark` or `light` class to `<html>` element
- Refined **status badge colors** for all states: OK/UP (green `#6BC497`), WARNING (amber `#e5ca3e`), CRITICAL/DOWN (red `#a84040`), UNKNOWN/UNREACHABLE (muted purple `#9e82a0`) — with matching high-contrast text colors

### Changed
- Complete dark theme overhaul across **all CSS files**: `status.css`, `tac.css`, `common.css`, `extinfo.css`, `notifications.css`, `avail.css`, `summary.css`, `outages.css`, `showlog.css`, `history.css`, `histogram.css`, `trends.css`, `cmd.css`, `config.css`
- Table rows alternating colors updated to dark blue palette (`#141b26` / `#1a2133`)
- Table headers and borders updated to match dark blue theme (`#1e2d42`)
- Log entry rows (`logEntriesOdd`/`Even`) now use dark blue tones
- `index.php` updated to reference new `side.php` sidebar

### Notes
- Tested on Nagios Core 4.5.x
- Modifies CSS files, `index.php`, and introduces new `side.php`

---

## [0.2.0] - 2026-03-01

### Added
- Fully responsive layout — works on desktop, tablet and mobile
- Hamburger button (☰) always visible, collapses/expands the sidebar with a smooth CSS transition
- Mobile overlay mode — on screens ≤ 768px the sidebar slides in as an overlay with a semi-transparent backdrop
- Auto-scaling for main iframe content on narrow screens to compensate for Nagios CGI fixed native width (~1024px)

### Changed
- `index.php` modified to replace the original fixed-width frameset with a fluid CSS layout
- Project is no longer CSS/images only — PHP changes are now included

### Notes
- Tested on Nagios Core 4.5.x
- Modifies CSS, image files and `index.php`

---

## [0.1.0] - 2026-02-18

### Added
- Modern dark neutral background
- Updated OK / WARNING / CRITICAL color palette
- Improved green service badges
- Better contrast for status counters
- System UI font stack
- Improved readability for "Unhandled" indicators
- Cleaned up status summary layout
- New modern SVG icon set:
  - comments
  - actions
  - status2
  - flapping

### Changed
- Refined service badge colors for better contrast
- Improved miniStatus readability
- Improved host status summary styling

### Notes
- Tested on Nagios Core 4.5.x
- CSS and image changes only
- No backend modifications

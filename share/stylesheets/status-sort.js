(function () {
  'use strict';

  var dividerTables = new WeakSet();
  var refreshCountdowns = new WeakMap();

  // Keep the DOM structure stable on every clock/countdown tick. Replacing
  // children invalidates structural CSS selectors across large native tables.
  function setStatusText(node, value) {
    if (!node.firstChild) node.appendChild(node.ownerDocument.createTextNode(value));
    else if (node.firstChild.nodeValue !== value) node.firstChild.nodeValue = value;
  }

  function updateFooterRefresh(doc, progress) {
    var shell = document;
    // Standalone pages run their timer inside main; the footer belongs to the shell.
    if (!shell.getElementById('modern-ui-footer-progress')) {
      try { shell = doc.defaultView.parent.document; }
      catch (error) { return; } // An independently embedded page may have a different origin.
    }
    var footer = shell.getElementById('modern-ui-footer-progress');
    var main = shell.querySelector('iframe[name="main"]');
    if (!footer || !main || main.contentDocument !== doc) return;
    footer.hidden = progress == null || shell.body.classList.contains('main-loading');
    footer.style.transform = 'scaleX(' + (progress == null ? 0 : progress) + ')';
  }

  function addRefreshCountdown(doc, title, seconds, manageRefresh) {
    var previous = refreshCountdowns.get(doc);
    if (previous && previous.seconds === seconds) return;
    if (previous) {
      doc.defaultView.clearInterval(previous.timer);
      previous.node.remove();
      refreshCountdowns.delete(doc);
    }
    if (!(seconds > 0)) {
      updateFooterRefresh(doc, null);
      return;
    }
    var countdown = doc.createElement('div');
    countdown.className = 'status-refresh-countdown';
    countdown.title = 'Auto refresh every ' + seconds + ' seconds';
    var caption = doc.createElement('div');
    caption.className = 'status-refresh-caption';
    var label = doc.createElement('span');
    label.textContent = 'Next refresh';
    var remaining = doc.createElement('span');
    remaining.className = 'status-refresh-remaining';
    caption.appendChild(label);
    caption.appendChild(remaining);
    var track = doc.createElement('div');
    track.className = 'status-refresh-track';
    track.setAttribute('aria-hidden', 'true');
    var fill = doc.createElement('div');
    fill.className = 'status-refresh-fill';
    track.appendChild(fill);
    countdown.appendChild(caption);
    countdown.appendChild(track);
    var refreshButton = doc.createElement('button');
    refreshButton.type = 'button';
    refreshButton.className = 'status-refresh-button';
    refreshButton.textContent = '↻ Refresh now';
    refreshButton.title = 'Reload this view and restart the refresh countdown';
    function reload() {
      if (refreshButton.disabled || view.document !== doc) return;
      refreshButton.disabled = true;
      view.clearInterval(timer);
      view.location.reload();
    }
    refreshButton.addEventListener('click', reload);
    countdown.appendChild(refreshButton);
    (doc.querySelector('.status-cockpit-refresh') || title).appendChild(countdown);
    var view = doc.defaultView;
    // Measure elapsed time on one clock. Comparing timeOrigin with Date.now()
    // can expire a fresh Live page immediately after a wall-clock change.
    // CGI owns its HTTP refresh, measured from the start of navigation.
    var deadline = (manageRefresh ? view.performance.now() : 0) + seconds * 1000;
    var paused = false;
    if (manageRefresh) doc.addEventListener('nagios:refresh-pause', function (event) {
      paused = event.detail === true;
      countdown.classList.toggle('is-paused', paused);
      if (!paused) deadline = view.performance.now() + seconds * 1000;
      updateCountdown();
    });
    function updateCountdown() {
      if (paused) {
        setStatusText(remaining, 'Paused while editing');
        fill.style.transform = 'scaleX(0)';
        updateFooterRefresh(doc, null);
        return;
      }
      var milliseconds = Math.max(0, deadline - view.performance.now());
      var value = Math.ceil(milliseconds / 1000);
      setStatusText(remaining, value > 0
        ? String(Math.floor(value / 60)).padStart(2, '0') + ':' + String(value % 60).padStart(2, '0')
        : 'Refreshing soon');
      var progress = Math.min(1, milliseconds / (seconds * 1000));
      fill.style.transform = 'scaleX(' + progress + ')';
      updateFooterRefresh(doc, progress);
      if (manageRefresh && milliseconds === 0) reload();
    }
    var timer = view.setInterval(updateCountdown, 1000);
    refreshCountdowns.set(doc, { node: countdown, seconds: seconds, timer: timer });
    updateCountdown();
  }

  function addLiveIndicator(doc) {
    var title = doc.body.classList.contains('modern-groups') ? doc.querySelector('.hg-native-title') : Array.from(doc.querySelectorAll('.pageTitle .statusTitle')).find(function (node) {
      return /^(?:Service|Host) Status Details For\b/.test(node.textContent.trim());
    });
    if (!title) return;

    var seconds = 0;
    var refresh = Array.from(doc.querySelectorAll('meta[http-equiv]')).find(function (node) {
      return node.getAttribute('http-equiv').toLowerCase() === 'refresh';
    });
    if (refresh) {
      var match = /^\s*(\d+(?:\.\d+)?)\s*(?:;|$)/.exec(refresh.getAttribute('content') || '');
      seconds = match ? Number(match[1]) : 0;
    } else {
      // Classic CGI sends an HTTP Refresh header and prints its interval here.
      var info = doc.querySelector('td.infoBox');
      // Preserve CGI <br> separators without innerText's synchronous layout.
      var infoText = info && info.cloneNode(true);
      if (infoText) infoText.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
      var interval = infoText && /Updated every\s+(\d+)\s+seconds\b/i.exec(infoText.textContent);
      seconds = interval ? Number(interval[1]) : 0;
    }

    var badge = doc.querySelector('.status-cockpit .status-live-badge') || title.querySelector('.status-live-badge');
    if (!(seconds > 0)) {
      if (badge) badge.remove();
      addRefreshCountdown(doc, title, 0);
      return;
    }
    if (!badge) {
      badge = doc.createElement('span');
      badge.className = 'status-live-badge';
      var dot = doc.createElement('span');
      dot.className = 'status-live-dot';
      dot.setAttribute('aria-hidden', 'true');
      badge.appendChild(dot);
      badge.appendChild(doc.createTextNode('LIVE'));
      badge.tabIndex = 0;
      title.appendChild(badge);
    }
    var description = 'Auto refresh every ' + seconds + ' seconds';
    badge.title = description;
    badge.setAttribute('aria-label', 'Live status. ' + description);
    addRefreshCountdown(doc, title, seconds);
  }

  function addStatusDashboard(doc, source) {
    if (doc.body.classList.contains('status-dashboard')) return;
    var groupView = doc.body.classList.contains('modern-groups');
    var title = source ? source.title : doc.querySelector(groupView ? '.hg-native-title' : '.pageTitle .statusTitle');
    if (!title || (!source && !groupView && !/^(?:Service|Host) Status Details For\b/.test(title.textContent.trim()))) return;
    var header = source ? null : doc.querySelector('body > table.headertable');
    var infoCell = header && header.querySelector(':scope > tbody > tr > td:first-child');
    if (!source && (!header || !infoCell)) return;
    var view = doc.defaultView;
    var baseURL = source ? new URL('./', doc.location.href) : new URL('../', doc.location.href);
    if (source) addRefreshCountdown(doc, title, source.refreshSeconds, source.manageRefresh);
    function element(tag, className, text) {
      var node = doc.createElement(tag);
      node.className = className;
      if (text !== undefined) node.textContent = text;
      return node;
    }
    var charts = [];
    var chartMetrics = {};
    function createChart(isHost) {
      var data = source && (isHost ? source.host : source.service);
      var totals = !source && header.querySelector('table.' + (isHost ? 'hostTotals' : 'serviceTotals'));
      if (!data && !totals) return;
      var cells = totals ? Array.from(totals.querySelectorAll(':scope > tbody > tr:nth-child(2) > td')) : [];
      var headers = totals ? totals.querySelectorAll(':scope > tbody > tr:first-child > th') : [];
      var counts = data ? data.counts : cells.map(function (cell) {
        var value = cell.textContent.trim();
        return /^\d+$/.test(value) ? Number(value) : NaN;
      });
      if (counts.length !== (isHost ? 4 : 5) || counts.some(function (count) { return !Number.isInteger(count) || count < 0; })) return;
      var labels = isHost ? ['Up', 'Down', 'Unreachable', 'Pending'] : ['OK', 'Warning', 'Unknown', 'Critical', 'Pending'];
      var colors = isHost ? ['ok', 'down', 'unreachable', 'pending'] : ['ok', 'warning', 'unknown', 'critical', 'pending'];
      var total = counts.reduce(function (sum, count) { return sum + count; }, 0);
      chartMetrics[isHost ? 'host' : 'service'] = {
        counts: counts,
        total: total,
        links: labels.map(function (label, index) {
          var original = headers[index] && headers[index].querySelector('a');
          return data ? data.links[index] : original && original.getAttribute('href');
        })
      };
      var problems = counts.slice(1, -1).reduce(function (sum, count) { return sum + count; }, 0);
      var chart = element('section', 'status-dashboard-card status-dashboard-chart');
      chart.setAttribute('aria-label', isHost ? 'Host status distribution' : 'Service status distribution');
      var heading = element('div', 'status-cockpit-instrument-heading');
      heading.appendChild(element('div', 'status-dashboard-label', isHost ? 'Host status' : 'Service status'));
      var flag = element('span', 'status-cockpit-chart-flag', !total ? 'NO DATA' :
        problems ? problems.toLocaleString('en-US') + ' PROBLEMS' : counts[counts.length - 1] ? 'PENDING' : isHost ? 'ALL UP' : 'ALL OK');
      if (!total) flag.classList.add('is-unavailable');
      if (problems || counts[counts.length - 1]) flag.classList.add('is-attention');
      heading.appendChild(flag);
      chart.appendChild(heading);
      var chartBody = element('div', 'status-dashboard-chart-body');
      var dial = element('div', 'status-cockpit-dial');
      var donut = element('div', 'status-dashboard-donut');
      donut.setAttribute('role', 'img');
      donut.setAttribute('aria-label', labels.map(function (label, index) {
        return label + ': ' + counts[index];
      }).join(', ') + '. Total: ' + total);
      var center = element('div', 'status-dashboard-donut-center');
      center.setAttribute('aria-hidden', 'true');
      center.appendChild(element('strong', '', total.toLocaleString('en-US')));
      center.appendChild(element('span', '', isHost ? 'hosts' : 'services'));
      center.appendChild(element('small', 'status-cockpit-ratio', total ?
        (counts[0] / total * 100).toFixed(isHost ? 1 : 2).replace(/\.0$/, '') + '% ' + (isHost ? 'UP' : 'OK') : '—'));
      donut.appendChild(center);
      dial.appendChild(donut);
      chartBody.appendChild(dial);
      var legend = element('div', 'status-dashboard-legend');
      var swatches = [];
      labels.forEach(function (label, index) {
        var original = headers[index] && headers[index].querySelector('a');
        var href = data ? data.links[index] : original && original.getAttribute('href');
        var item = element(href ? 'a' : 'div', 'status-dashboard-legend-item');
        if (href) item.setAttribute('href', href);
        var swatch = element('span', 'status-dashboard-swatch');
        swatch.setAttribute('aria-hidden', 'true');
        swatches.push(swatch);
        item.appendChild(swatch);
        item.appendChild(element('span', '', label));
        item.appendChild(element('strong', '', counts[index].toLocaleString('en-US')));
        item.title = total ? (counts[index] / total * 100).toFixed(2) + '%' : '0%';
        legend.appendChild(item);
      });
      chartBody.appendChild(legend);
      chart.appendChild(chartBody);
      // Keep CSS variable references alive: the shell can reload stylesheets
      // after mounting the CGI cockpit, and themes can change at any time.
      var position = 0;
      var stops = [];
      counts.forEach(function (count, index) {
        var color = 'var(--status-chart-' + (count ? colors[index] : 'empty') + ')';
        swatches[index].style.backgroundColor = color;
        if (!count || !total) return;
        var end = position + count / total * 100;
        stops.push(color + ' ' + position + '% ' + end + '%');
        position = end;
      });
      donut.style.background = total ? 'conic-gradient(' + stops.join(',') + ')' : 'var(--detail-neutral)';
      charts.push(chart);
    }
    createChart(true);
    createChart(false);
    if (!charts.length) return;

    var cockpit = element('div', 'status-cockpit');
    if (chartMetrics.host && chartMetrics.service) {
      var flatHeading;
      var flatHeadingActions;
      if (!source && !groupView) {
        flatHeading = element('div', 'status-flat-heading');
        flatHeadingActions = element('div', 'status-flat-heading-actions');
        var updatedSource = infoCell.querySelector('td.infoBox');
        if (updatedSource) {
          var updatedText = updatedSource.cloneNode(true);
          updatedText.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
          var updatedMatch = /Last Updated:\s*([^\n]+)/i.exec(updatedText.textContent);
          if (updatedMatch) {
            var updatedTime = /\b\d{1,2}:\d{2}:\d{2}\b/.exec(updatedMatch[1]);
            flatHeadingActions.appendChild(element('span', 'status-flat-updated', 'Updated ' +
              (updatedTime ? updatedTime[0] : updatedMatch[1].trim())));
          }
        }
        flatHeading.appendChild(flatHeadingActions);
        cockpit.appendChild(flatHeading);
      }
      var metrics = element('div', 'status-flat-metrics');
      metrics.setAttribute('aria-label', 'Current host and service totals');
      [
        { kind: 'hosts', value: chartMetrics.host.counts[0], label: 'Hosts up',
          note: chartMetrics.host.total ? (chartMetrics.host.counts[0] / chartMetrics.host.total * 100).toFixed(0) + '% available' : 'No data',
          href: chartMetrics.host.links[0] },
        { kind: 'services', value: chartMetrics.service.counts[0], label: 'Services OK',
          note: chartMetrics.service.total.toLocaleString('en-US') + ' total', href: chartMetrics.service.links[0] },
        { kind: 'warning', value: chartMetrics.service.counts[1], label: 'Warning', href: chartMetrics.service.links[1] },
        { kind: 'critical', value: chartMetrics.service.counts[3], label: 'Critical', href: chartMetrics.service.links[3] }
      ].forEach(function (metric) {
        var tile = element(metric.href ? 'a' : 'div', 'status-flat-metric status-flat-metric-' + metric.kind);
        if (metric.href) tile.setAttribute('href', metric.href);
        tile.appendChild(element('span', 'status-flat-metric-value', source && source.available === false ? '—' : metric.value.toLocaleString('en-US')));
        tile.appendChild(element('span', 'status-flat-metric-label', metric.label));
        if (metric.note || source && source.available === false) tile.appendChild(element('small', 'status-flat-metric-note', source && source.available === false ? 'No data' : metric.note));
        var icon = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('class', 'status-flat-metric-icon');
        icon.setAttribute('viewBox', '0 0 64 64');
        icon.setAttribute('aria-hidden', 'true');
        var shapes = {
          hosts: ['rect:9,10,46,12,3', 'rect:9,26,46,12,3', 'rect:9,42,46,12,3', 'circle:46,16,1', 'circle:46,32,1', 'circle:46,48,1'],
          services: ['polyline:5,34 18,34 25,16 35,48 43,29 49,34 59,34'],
          warning: ['path:M32 7 59 55 H5 Z', 'path:M32 24 V39', 'circle:32,47,1'],
          critical: ['path:M22 6 H42 L58 22 V42 L42 58 H22 L6 42 V22 Z', 'path:M24 24 L40 40 M40 24 L24 40']
        };
        shapes[metric.kind].forEach(function (shape) {
          var parts = shape.split(':');
          var node = doc.createElementNS('http://www.w3.org/2000/svg', parts[0]);
          if (parts[0] === 'rect') ['x', 'y', 'width', 'height', 'rx'].forEach(function (name, index) { node.setAttribute(name, parts[1].split(',')[index]); });
          else if (parts[0] === 'circle') ['cx', 'cy', 'r'].forEach(function (name, index) { node.setAttribute(name, parts[1].split(',')[index]); });
          else node.setAttribute(parts[0] === 'path' ? 'd' : 'points', parts[1]);
          icon.appendChild(node);
        });
        tile.appendChild(icon);
        metrics.appendChild(tile);
      });
      cockpit.appendChild(metrics);
    }
    var operations = element('section', 'status-dashboard-card status-cockpit-ops');
    operations.setAttribute('aria-label', 'Current network status');
    var operationsHeading = element('div', 'status-cockpit-ops-heading');
    var nativeHeading = infoCell && infoCell.querySelector('.infoBoxTitle');
    operationsHeading.appendChild(nativeHeading || element('div', 'infoBoxTitle', 'Current Network Status'));
    var liveBadge = title.querySelector('.status-live-badge');
    if (liveBadge) operationsHeading.appendChild(liveBadge);
    operations.appendChild(operationsHeading);
    var annunciators = element('div', 'status-cockpit-annunciators');
    var programFlags = {};
    var commandDialog = null;
    var indicators = [
      { label: 'NOTIFICATIONS', keys: ['enable_notifications'], actions: [
        { label: 'Notifications', key: 'enable_notifications', enable: 12, disable: 11 }
      ] },
      { label: 'ACTIVE CHECKS', keys: ['active_host_checks_enabled', 'active_service_checks_enabled'], actions: [
        { label: 'Active host checks', key: 'active_host_checks_enabled', enable: 88, disable: 89 },
        { label: 'Active service checks', key: 'active_service_checks_enabled', enable: 35, disable: 36 }
      ] },
      { label: 'PASSIVE CHECKS', keys: ['passive_host_checks_enabled', 'passive_service_checks_enabled'], actions: [
        { label: 'Passive host checks', key: 'passive_host_checks_enabled', enable: 90, disable: 91 },
        { label: 'Passive service checks', key: 'passive_service_checks_enabled', enable: 37, disable: 38 }
      ] },
      { label: 'EVENT HANDLERS', keys: ['enable_event_handlers'], actions: [
        { label: 'Event handlers', key: 'enable_event_handlers', enable: 41, disable: 42 }
      ] }
    ];
    indicators.forEach(function (indicator) {
      indicator.node = element('button', 'status-cockpit-lamp');
      indicator.node.type = 'button';
      indicator.node.disabled = true;
      indicator.node.setAttribute('aria-haspopup', 'dialog');
      var indicatorIcon = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
      indicatorIcon.setAttribute('class', 'status-flat-indicator-icon');
      indicatorIcon.setAttribute('viewBox', '0 0 24 24');
      indicatorIcon.setAttribute('aria-hidden', 'true');
      var indicatorPath = doc.createElementNS('http://www.w3.org/2000/svg', 'path');
      indicatorPath.setAttribute('d', indicator.label === 'NOTIFICATIONS' ?
        'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4' :
        'M4 12l5 5L20 6');
      indicatorIcon.appendChild(indicatorPath);
      indicator.node.appendChild(indicatorIcon);
      indicator.node.appendChild(element('span', '',
        indicator.label.toLowerCase().replace(/\b\w/g, function (letter) { return letter.toUpperCase(); })));
      indicator.value = element('strong', '', '—');
      indicator.node.appendChild(indicator.value);
      indicator.node.title = 'Program status unavailable';
      indicator.node.addEventListener('click', function () { openCommandDialog(indicator); });
      annunciators.appendChild(indicator.node);
    });
    operations.appendChild(annunciators);
    var commandFeedback = element('div', 'status-cockpit-command-feedback');
    commandFeedback.setAttribute('role', 'status');
    commandFeedback.hidden = true;
    operations.appendChild(commandFeedback);
    var refreshPanel = element('div', 'status-cockpit-refresh');
    var countdown = title.querySelector('.status-refresh-countdown');
    if (countdown) refreshPanel.appendChild(countdown);
    if (!source && !groupView && flatHeading) {
      var nativeTitleText = title.textContent.trim();
      if (nativeTitleText) {
        flatHeading.insertBefore(element('h1', 'status-flat-title', nativeTitleText), flatHeadingActions);
        title.textContent = '';
      }
      var refreshNow = countdown && countdown.querySelector('.status-refresh-button');
      if (refreshNow) {
        var headingRefresh = refreshNow.cloneNode(true);
        headingRefresh.addEventListener('click', function () {
          headingRefresh.disabled = true;
          refreshNow.click();
        });
        flatHeadingActions.appendChild(headingRefresh);
      }
    }
    var panelRefresh = countdown && countdown.querySelector('.status-refresh-button');
    if (panelRefresh) {
      panelRefresh.textContent = '↻';
      panelRefresh.setAttribute('aria-label', 'Refresh now');
      panelRefresh.classList.add('is-icon-only');
    }
    var nativeInfo = element('div', 'status-cockpit-native-info');
    if (source) nativeInfo.appendChild(source.info);
    else while (infoCell.firstChild) nativeInfo.appendChild(infoCell.firstChild);
    if (!source) {
      var nativeInfoDetails = element('details', 'status-flat-native-info');
      nativeInfoDetails.appendChild(element('summary', '', 'Nagios information and links'));
      nativeInfoDetails.appendChild(nativeInfo);
    } else if (source && cockpit.querySelector('.status-flat-metrics')) {
      var sourceInfoDetails = element('details', 'status-flat-native-info');
      sourceInfoDetails.appendChild(element('summary', '', 'Nagios information and links'));
      sourceInfoDetails.appendChild(nativeInfo);
      operations.appendChild(sourceInfoDetails);
    } else operations.appendChild(nativeInfo);
    if (header) header.querySelectorAll(':scope > tbody > tr > td').forEach(function (cell) {
      if (cell.querySelector('table.hostTotals, table.serviceTotals')) {
        cell.classList.add('status-cockpit-total-cell');
      } else {
        // Some CGI versions append an empty fourth cell; keep any extra content.
        while (cell.firstChild) nativeInfo.appendChild(cell.firstChild);
        cell.classList.add('status-cockpit-empty-info');
      }
    });
    cockpit.appendChild(operations);
    cockpit.appendChild(refreshPanel);
    var instruments = element('div', 'status-cockpit-instruments');
    var gauges = element('div', 'status-cockpit-gauges');
    gauges.classList.toggle('status-cockpit-single-gauge', charts.length === 1);
    charts.forEach(function (chart) { gauges.appendChild(chart); });
    cockpit.appendChild(instruments);

    function readProgramStatus() {
      return view.fetch(new URL('modern_ui_status.php', baseURL).href, {
        cache: 'no-store', credentials: 'same-origin'
      }).then(function (response) {
        if (!response.ok) throw new Error('Program status unavailable');
        return response.json();
      }).then(function (payload) {
        if (!payload.success || !payload.flags) throw new Error('Program status unavailable');
        programFlags = payload.flags;
        indicators.forEach(function (indicator) {
          var states = indicator.keys.map(function (key) { return programFlags[key]; });
          var available = states.every(function (state) { return typeof state === 'boolean'; });
          var enabled = available && states.every(function (state) { return state; });
          var disabled = available && states.every(function (state) { return !state; });
          indicator.node.disabled = !available;
          indicator.value.textContent = !available ? '—' : enabled ? 'ENABLED' : disabled ? 'DISABLED' : 'MIXED';
          if (available) indicator.value.textContent =
            indicator.value.textContent.toLowerCase().replace(/^\w/, function (letter) { return letter.toUpperCase(); });
          indicator.node.classList.toggle('is-enabled', enabled);
          indicator.node.classList.toggle('is-disabled', available && !enabled);
          indicator.node.title = !available ? 'Program status unavailable' : indicator.keys.length === 1 ?
            indicator.label + ': ' + indicator.value.textContent + '. Click to manage.' :
            'Host checks: ' + (states[0] ? 'enabled' : 'disabled') + '; service checks: ' +
              (states[1] ? 'enabled' : 'disabled') + '. Click to manage.';
          indicator.node.setAttribute('aria-label', indicator.node.title);
        });
        setProgramMetrics(payload);
        return programFlags;
      });
    }

    function showCommandFeedback(message) {
      commandFeedback.textContent = message;
      commandFeedback.hidden = false;
    }

    function confirmProgramState(action, expected, status, dialog) {
      var attempts = 0;
      function checkState() {
        readProgramStatus().then(function (flags) {
          if (flags[action.key] === expected) {
            var message = action.label + ' ' + (expected ? 'enabled' : 'disabled') + '. State confirmed by Nagios.';
            showCommandFeedback(message);
            status.textContent = message;
            if (dialog.open) dialog.close();
            return;
          }
          retry();
        }).catch(retry);
      }
      function retry() {
        attempts++;
        if (attempts >= 15) {
          var message = 'Command submitted. State not confirmed yet; the next page refresh will update it.';
          showCommandFeedback(message);
          status.textContent = message;
          return;
        }
        view.setTimeout(checkState, 1000);
      }
      checkState();
    }

    function openCommandDialog(indicator) {
      if (commandDialog && commandDialog.open) return;
      var dialog = element('dialog', 'status-cockpit-command-dialog');
      commandDialog = dialog;
      var heading = element('div', 'status-cockpit-command-heading');
      var title = element('h2', '', indicator.label);
      title.id = 'status-cockpit-command-title';
      dialog.setAttribute('aria-labelledby', title.id);
      heading.appendChild(title);
      var close = element('button', 'status-cockpit-command-close', 'Close');
      close.type = 'button';
      close.addEventListener('click', function () { dialog.close(); });
      heading.appendChild(close);
      dialog.appendChild(heading);
      var status = element('p', 'status-cockpit-command-status', 'Choose which checks to manage.');
      status.setAttribute('role', 'status');
      dialog.appendChild(status);
      var choices = element('div', 'status-cockpit-command-choices');
      dialog.appendChild(choices);
      var frame = null;
      var stopSizing = function () {};

      function loadCommand(action) {
        var current = programFlags[action.key];
        if (typeof current !== 'boolean') return;
        var expected = !current;
        var command = expected ? action.enable : action.disable;
        var url = new URL('cgi-bin/cmd.cgi', baseURL);
        url.searchParams.set('cmd_typ', command);
        title.textContent = (expected ? 'Enable ' : 'Disable ') + action.label.toLowerCase();
        status.textContent = 'Review the native Nagios command and click Commit to confirm.';
        choices.hidden = true;
        frame = element('iframe', 'status-cockpit-command-frame');
        frame.title = title.textContent + ' — Nagios confirmation';
        var submitted = false;
        var acknowledged = false;
        frame.addEventListener('load', function () {
          try {
            var commandDoc = frame.contentDocument;
            if (!commandDoc || !commandDoc.body || !/\/cmd\.cgi$/.test(new URL(commandDoc.location.href).pathname)) {
              status.textContent = 'The command page is unavailable or requires sign-in. No command has been confirmed.';
              return;
            }
            var theme = doc.documentElement.getAttribute('data-theme') ||
              (doc.documentElement.classList.contains('light') ? 'light' : 'dark');
            commandDoc.documentElement.setAttribute('data-theme', theme);
            commandDoc.documentElement.classList.add(theme);
            removeNativeNotificationNotice(commandDoc);
            if (window.modernizeNagiosCommand) window.modernizeNagiosCommand(commandDoc, true);
            commandDoc.addEventListener('keydown', function (event) {
              if (event.key === 'Escape' && !event.defaultPrevented) { event.preventDefault(); dialog.close(); }
            });
            var compact = commandDoc.createElement('style');
            compact.textContent = 'body.cmd{zoom:1!important;margin:0!important;padding:12px!important}' +
              'body.cmd>.headertable{display:none!important}' +
              'body.cmd .cmdType{padding-bottom:8px!important;font-size:15px!important}' +
              'body.cmd table.optBox{zoom:1!important}' +
              'body.cmd .infoMessage{margin:12px!important}';
            commandDoc.head.appendChild(compact);
            frame.style.height = '240px';
            frame.style.height = Math.min(Math.max(240, commandDoc.documentElement.scrollHeight + 2),
              Math.max(240, view.innerHeight * .6)) + 'px';
            stopSizing();
            if (window.fitNagiosCommandFrame) stopSizing = window.fitNagiosCommandFrame(frame, view);
            var form = commandDoc.querySelector('form input[name="cmd_typ"][value="' + command + '"]');
            form = form && form.closest('form');
            if (form && !form.dataset.cockpitBound) {
              form.dataset.cockpitBound = 'true';
              form.addEventListener('submit', function (event) {
                // The browser posts the original CGI form, including its native CSRF token.
                if (submitted) { event.preventDefault(); return; }
                submitted = true;
                status.textContent = 'Submitting command to Nagios…';
              });
            }
            var result = commandDoc.querySelector('.infoMessage');
            if (submitted && !acknowledged && result &&
                /Your command request was successfully submitted to Nagios for processing\./.test(result.textContent)) {
              acknowledged = true;
              status.textContent = 'Command submitted. Waiting for Nagios to confirm the new state…';
              showCommandFeedback(status.textContent);
              confirmProgramState(action, expected, status, dialog);
            } else if (submitted && !form && !acknowledged) {
              status.textContent = 'Nagios did not confirm the command. Review the response below.';
            }
          } catch (error) {
            status.textContent = 'Cannot read the command page. Review it below or use the standard Nagios command interface.';
          }
        });
        // GET opens the confirmation form only; no process command is sent here.
        frame.src = url.href;
        dialog.appendChild(frame);
      }

      indicator.actions.forEach(function (action) {
        var enabled = programFlags[action.key];
        var choice = element('button', 'status-cockpit-command-choice');
        choice.type = 'button';
        choice.disabled = typeof enabled !== 'boolean';
        choice.appendChild(element('span', '', action.label));
        choice.appendChild(element('strong', '', (enabled ? 'Disable' : 'Enable') + ' →'));
        choice.addEventListener('click', function () { loadCommand(action); });
        choices.appendChild(choice);
      });
      dialog.addEventListener('close', function () {
        stopSizing();
        if (frame) frame.remove();
        dialog.remove();
        doc.dispatchEvent(new view.CustomEvent('nagios:refresh-pause', { detail: false }));
        if (commandDialog === dialog) {
          commandDialog = null;
          indicator.node.focus();
        }
      }, { once: true });
      doc.body.appendChild(dialog);
      dialog.showModal();
      doc.dispatchEvent(new view.CustomEvent('nagios:refresh-pause', { detail: true }));
      if (indicator.actions.length === 1) loadCommand(indicator.actions[0]);
    }

    var clock = element('section', 'status-dashboard-card status-dashboard-clock');
    clock.setAttribute('aria-label', 'Dashboard clock');
    var clockDetails = element('div', 'status-dashboard-clock-details');
    var clockToolbar = element('div', 'status-dashboard-clock-toolbar');
    var clockHeading = element('div', 'status-dashboard-clock-heading');
    clockHeading.appendChild(element('div', 'status-dashboard-label', 'Local time'));
    clockToolbar.appendChild(clockHeading);
    var localTime = element('div', 'status-dashboard-local-time');
    localTime.appendChild(clockToolbar);
    var time = element('time', 'status-dashboard-time');
    var timeHoursMinutes = doc.createTextNode('');
    var timeSeconds = element('span', 'status-dashboard-seconds');
    time.appendChild(timeHoursMinutes);
    time.appendChild(timeSeconds);
    var date = element('div', 'status-dashboard-date');
    var clockSettings = window.NagiosModernUITime.resolve();
    var clockTimezone = clockSettings.timeZone;
    var clockLocale = clockSettings.language;
    date.lang = clockLocale;
    var zone = element('div', 'status-dashboard-zone', clockTimezone);
    var clockDisplay = element('div', 'status-dashboard-clock-display');
    clockDisplay.appendChild(time);
    localTime.appendChild(clockDisplay);
    localTime.appendChild(date);
    var metricsList = element('dl', 'status-dashboard-program-metrics');
    function metric(label, description) {
      var term = element('dt', '', label);
      var value = element('dd', '', '—');
      term.title = value.title = description;
      metricsList.append(term, value);
      return value;
    }
    var uptime = metric('System uptime', 'Time since Nagios Core started');
    var lastCheck = metric('Last check', 'Most recent host or service check in the status snapshot');
    var checkRate = metric('Checks per minute', 'Active and passive host and service checks in the last minute');
    clockDetails.append(metricsList, localTime);

    // Advance snapshot ages using the server clock, independent of browser clock skew.
    var snapshotTime, programStart, checkedAt;
    function setProgramMetrics(payload) {
      var serverTime = payload.server_time;
      function validTime(value) {
        return Number.isSafeInteger(serverTime) && Number.isSafeInteger(value) && value > 0 && value <= serverTime;
      }
      snapshotTime = view.performance.now();
      programStart = validTime(payload.program_start) ? serverTime - payload.program_start : null;
      checkedAt = validTime(payload.last_check) ? serverTime - payload.last_check : null;
      var rate = payload.checks_per_minute;
      setStatusText(checkRate, Number.isSafeInteger(rate) && rate >= 0 ? rate.toLocaleString(clockLocale) : '—');
      updateProgramTimes();
    }
    function updateProgramTimes() {
      if (snapshotTime === undefined) return;
      var elapsed = Math.floor((view.performance.now() - snapshotTime) / 1000);
      var minutes = Math.floor((programStart + elapsed) / 60);
      setStatusText(uptime, programStart === null ? '—' :
        Math.floor(minutes / 1440) + 'd ' + Math.floor(minutes / 60) % 24 + 'h ' + minutes % 60 + 'm');
      var age = checkedAt + elapsed;
      var amount = age < 60 ? age : Math.floor(age / (age < 3600 ? 60 : age < 86400 ? 3600 : 86400));
      var unit = age < 60 ? 'second' : age < 3600 ? 'minute' : age < 86400 ? 'hour' : 'day';
      setStatusText(lastCheck, checkedAt === null ? '—' : amount + ' ' + unit + (amount === 1 ? '' : 's') + ' ago');
    }
    readProgramStatus().catch(function () { /* Unavailable indicators remain disabled. */ });

    clockHeading.appendChild(zone);
    var trend = element('div', 'status-dashboard-mini-trend');
    var trendHeading = element('div', 'status-dashboard-trend-heading');
    trendHeading.appendChild(element('div', 'status-dashboard-label', 'Availability'));
    var history = [];
    var selectedRange = '24h';
    var ranges = { '24h': 86400, '7gg': 604800, '30gg': 2592000 };
    var daySuffixes = { it: 'gg', en: 'd', de: 'T', fr: 'j', es: 'd' };
    var daySuffix = daySuffixes[clockLocale.toLowerCase().split('-')[0]] || 'd';
    try { selectedRange = view.sessionStorage.getItem('nagios.status.trendRange') || '24h'; } catch (error) {}
    if (!ranges[selectedRange]) selectedRange = '24h';
    var rangeControls = element('div', 'status-dashboard-trend-ranges');
    rangeControls.setAttribute('role', 'group');
    rangeControls.setAttribute('aria-label', 'Periodo disponibilità complessiva');
    Object.keys(ranges).forEach(function (range) {
      var button = element('button', '', range.replace('gg', daySuffix));
      button.setAttribute('data-range', range);
      button.type = 'button';
      button.disabled = true;
      button.setAttribute('aria-pressed', String(range === selectedRange));
      button.addEventListener('click', function () {
        selectedRange = range;
        try { view.sessionStorage.setItem('nagios.status.trendRange', range); } catch (error) {}
        renderTrend();
      });
      rangeControls.appendChild(button);
    });
    var trendValue = element('strong', 'status-dashboard-trend-value', '—');
    var trendBars = element('div', 'status-dashboard-trend-bars');
    trendBars.setAttribute('aria-label', 'Disponibilità complessiva');
    var trendNote = element('div', 'status-dashboard-trend-note', 'Caricamento…');
    trendHeading.appendChild(rangeControls);
    trend.appendChild(trendHeading);
    trend.appendChild(trendValue);
    trend.appendChild(trendBars);
    trend.appendChild(trendNote);
    clock.appendChild(trend);
    clock.appendChild(clockDetails);
    function renderTrend() {
      rangeControls.querySelectorAll('button').forEach(function (button) {
        button.setAttribute('aria-pressed', String(button.getAttribute('data-range') === selectedRange));
      });
      trendBars.replaceChildren();
      trendValue.textContent = '—';
      trendValue.removeAttribute('title');
      var now = Date.now() / 1000;
      var samples = history.filter(function (sample) { return sample.timestamp >= now - ranges[selectedRange]; });
      trendBars.hidden = !samples.length;
      if (!samples.length) {
        trendNote.textContent = 'Dati non disponibili nel periodo';
        return;
      }
      trendBars.title = 'Storico disponibile: ' + new Date(samples[0].timestamp * 1000).toLocaleString('it-IT') +
        ' – ' + new Date(samples[samples.length - 1].timestamp * 1000).toLocaleString('it-IT');
      var latest = samples[samples.length - 1];
      trendValue.textContent = latest.availability_pct.toFixed(1) + '%';
      trendValue.title = 'Ultimo campione: ' + new Date(latest.timestamp * 1000).toLocaleString('it-IT');
      var buckets = [];
      var size = Math.ceil(samples.length / 32);
      for (var i = 0; i < samples.length; i += size) {
        var chunk = samples.slice(i, i + size);
        buckets.push({ timestamp: chunk[chunk.length - 1].timestamp,
          value: chunk.reduce(function (sum, sample) { return sum + sample.availability_pct; }, 0) / chunk.length });
      }
      var values = buckets.map(function (sample) { return sample.value; });
      var min = Math.min.apply(null, values), max = Math.max.apply(null, values);
      var padding = max - min < .001 ? .5 : Math.max(.2, (max - min) * .15);
      var lower = Math.max(0, min - padding), upper = Math.min(100, max + padding);
      if (upper - lower < 1) {
        var middle = (upper + lower) / 2;
        lower = Math.max(0, middle - .5); upper = Math.min(100, middle + .5);
      }
      buckets.forEach(function (sample) {
        var bar = element('span', 'status-dashboard-trend-bar');
        bar.style.height = Math.max(2, (sample.value - lower) / Math.max(.1, upper - lower) * 100) + '%';
        bar.title = new Date(sample.timestamp * 1000).toLocaleString('it-IT') + ' · ' + sample.value.toFixed(1) + '%';
        trendBars.appendChild(bar);
      });
      trendNote.textContent = 'Overall · ' + lower.toFixed(1) + '–' + upper.toFixed(1) + '%';
    }
    // Read the same snapshot used by live.php, once per page load.
    view.fetch(new URL('live_trend_snapshot.json', baseURL).href, {
      cache: 'no-store', credentials: 'same-origin'
    }).then(function (response) {
      if (!response.ok) throw new Error('Snapshot unavailable');
      return response.json();
    }).then(function (snapshot) {
      var now = Date.now() / 1000;
      history = Array.isArray(snapshot.samples) ? snapshot.samples.filter(function (sample) {
        return Number.isFinite(sample.timestamp) && sample.timestamp >= now - ranges['30gg'] &&
          sample.timestamp <= now && Number.isFinite(sample.availability_pct) &&
          sample.availability_pct >= 0 && sample.availability_pct <= 100;
      }) : [];
      history.sort(function (a, b) { return a.timestamp - b.timestamp; });
      rangeControls.querySelectorAll('button').forEach(function (button) { button.disabled = false; });
      renderTrend();
    }).catch(function () {
      trendNote.textContent = 'Dati non disponibili';
      trendBars.hidden = true;
    });
    var dateFormatter = new Intl.DateTimeFormat(clockLocale, {
      timeZone: clockTimezone, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
    });
    var timeFormatter = new Intl.DateTimeFormat('en-GB', {
      timeZone: clockTimezone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23'
    });
    if (countdown) {
      var refreshMetrics = element('dl', 'status-refresh-metrics');
      // Record when the dashboard was rendered, on the same clock as Local time.
      var lastRefresh = element('dd', '', timeFormatter.format(new Date()));
      var loadTime = element('dd', '', '—');
      refreshMetrics.append(element('dt', '', 'Last refresh'), lastRefresh,
        element('dt', '', 'Page load time'), loadTime);
      countdown.appendChild(refreshMetrics);

      // The navigation entry is complete only after the load handlers have returned.
      function showLoadTime() {
        var navigation = view.performance.getEntriesByType && view.performance.getEntriesByType('navigation')[0];
        if (navigation && navigation.loadEventEnd > 0) {
          setStatusText(loadTime, (navigation.loadEventEnd / 1000).toFixed(3) + ' s');
        }
      }
      if (doc.readyState === 'complete') view.setTimeout(showLoadTime, 0);
      else view.addEventListener('load', function () { view.setTimeout(showLoadTime, 0); }, { once: true });
    }
    function updateClock() {
      updateProgramTimes();
      var now = new Date();
      time.dateTime = now.toISOString();
      var clockParts = {};
      timeFormatter.formatToParts(now).forEach(function (part) {
        clockParts[part.type] = part.value;
      });
      var timeText = clockParts.hour + ':' + clockParts.minute + ':' + clockParts.second;
      timeHoursMinutes.nodeValue = timeText.slice(0, -2);
      setStatusText(timeSeconds, timeText.slice(-2));
      var dateParts = {};
      dateFormatter.formatToParts(now).forEach(function (part) {
        dateParts[part.type] = part.value;
      });
      function capitalize(value) { return value.charAt(0).toUpperCase() + value.slice(1); }
      setStatusText(date, capitalize(dateParts.weekday) + ', ' + dateParts.day + ' ' +
        capitalize(dateParts.month) + ' ' + dateParts.year);
    }
    // Move native header nodes, preserving their filters and navigation links.
    if (source) source.mount.replaceChildren(cockpit);
    else {
      header.before(cockpit);
      var nativeTotals = element('details', 'status-cockpit-native-totals');
      nativeTotals.appendChild(element('summary', '', 'All host and service totals'));
      nativeTotals.appendChild(header);
    }
    instruments.appendChild(gauges);
    gauges.appendChild(clock);
    if (!source) {
      doc.body.appendChild(nativeInfoDetails);
      doc.body.appendChild(nativeTotals);
    }
    doc.body.classList.add('status-dashboard');
    updateClock();
    // The timer belongs to the CGI window and ends when that page reloads.
    view.setInterval(updateClock, 1000);
  }

  // Live Overview supplies its parsed counts; classic CGI keeps its native tables.
  window.mountNagiosStatusDashboard = function (source) {
    addStatusDashboard(document, source);
  };

  function addOutputDivider(doc, table, header) {
    if (!header || dividerTables.has(table)) return;
    dividerTables.add(table);
    table.classList.add('has-status-output-divider');
    function positionDivider() {
      var spacing = parseFloat(doc.defaultView.getComputedStyle(table).borderSpacing) || 0;
      table.style.setProperty('--status-output-divider-x', (header.offsetLeft - spacing / 2) + 'px');
    }
    positionDivider();
    if (doc.defaultView.ResizeObserver) {
      var observer = new doc.defaultView.ResizeObserver(positionDivider);
      observer.observe(table);
      observer.observe(header);
    } else {
      doc.defaultView.addEventListener('resize', positionDivider);
    }
  }

  // Native sort URLs can repeat parameters; the CGI uses the last value.
  function lastParam(url, name) {
    var values = url.searchParams.getAll(name);
    return values.length ? values[values.length - 1] : null;
  }

  function removeNativeNotificationNotice(doc) {
    doc.querySelectorAll('.infoBoxBadProcStatus').forEach(function (notice) {
      if (/^[-–—]?\s*Notifications are disabled[.!]?$/i.test(notice.textContent.replace(/\s+/g, ' ').trim())) {
        notice.remove();
      }
    });
  }

  function decorateStatusGroup(doc, card, mode) {
    var grid = mode === 'grid';
    var summary = mode === 'summary';
    var states = ['OK', 'WARNING', 'UNKNOWN', 'CRITICAL', 'PENDING'];
    var counts = states.map(function () { return 0; });
    var hostCount = 0;
    if (grid) {
      var rows = card.querySelectorAll('.hg-member-row');
      hostCount = rows.length;
      rows.forEach(function (row) {
        Array.from(row.cells[1].querySelectorAll('a')).forEach(function (link) {
          var index = states.findIndex(function (state) { return link.classList.contains('status' + state); });
          if (index >= 0) { counts[index]++; link.classList.add('hg-service-chip'); link.dataset.state = states[index].toLowerCase(); }
          else if (link.classList.contains('statusNULL')) { counts[4]++; link.classList.add('hg-service-chip'); link.dataset.state = 'pending'; }
        });
      });
    } else {
      var area = summary ? card.cells[2] : card;
      states.forEach(function (state, index) {
        area.querySelectorAll('td.miniStatus' + state).forEach(function (cell) {
          if (cell.querySelector('td.miniStatus' + state)) return;
          var match = /^\s*(\d+)/.exec(cell.textContent);
          if (match) counts[index] += Number(match[1]);
        });
      });
      hostCount = summary ? Array.from(card.cells[1].querySelectorAll('td[class*="miniStatus"]')).reduce(function (sum, cell) {
        if (cell.querySelector('td[class*="miniStatus"]')) return sum;
        var match = /^\s*(\d+)/.exec(cell.textContent); return sum + (match ? Number(match[1]) : 0);
      }, 0) : card.querySelectorAll('.hg-member-row').length;
    }
    var total = counts.reduce(function (a, b) { return a + b; }, 0);
    var state = counts[3] ? 'critical' : counts[1] ? 'warning' : counts[2] ? 'unknown' : counts[4] ? 'pending' : total ? 'ok' : 'pending';
    card.dataset.health = state;
    var head = summary ? card.cells[0] : card.querySelector(':scope > div.status:first-child');
    if (!head) return;
    var details = doc.createElement('div');
    details.className = 'hg-group-meta';
    var caption = doc.createElement('span');
    caption.textContent = hostCount.toLocaleString('en-US') + (hostCount === 1 ? ' host' : ' hosts') + ' · ' + total.toLocaleString('en-US') + (total === 1 ? ' service' : ' services');
    var ratio = doc.createElement('strong');
    ratio.textContent = total ? (counts[0] / total * 100).toFixed(1).replace(/\.0$/, '') + '% OK' : 'NO SERVICE DATA';
    details.append(caption, ratio);
    var bar = doc.createElement('div');
    bar.className = 'hg-health-bar';
    bar.setAttribute('role', 'img');
    bar.setAttribute('aria-label', states.map(function (state, index) { return state + ': ' + counts[index]; }).join(', '));
    counts.forEach(function (count, index) {
      if (!count || !total) return;
      var part = doc.createElement('span');
      part.dataset.state = states[index].toLowerCase();
      part.style.width = count / total * 100 + '%';
      part.title = states[index] + ': ' + count;
      bar.appendChild(part);
    });
    head.append(details, bar);
  }

  function enhanceStatusGroups(doc, current) {
    var style = current.searchParams.get('style');
    var groupParam = current.searchParams.has('servicegroup') ? 'servicegroup' : current.searchParams.has('hostgroup') ? 'hostgroup' : null;
    if (!groupParam || !['overview', 'summary', 'grid'].includes(style)) return;
    var serviceGroups = groupParam === 'servicegroup';
    if (doc.body.classList.contains('modern-groups')) return;
    var summary = style === 'summary';
    var grid = style === 'grid';
    var cards = grid
      ? Array.from(doc.querySelectorAll('div.status > a[href*="' + groupParam + '="][href*="style=detail"]')).map(function (link) { return link.parentElement.parentElement; })
          .filter(function (card) { return card.tagName === 'DIV' && card.querySelector(':scope > table.status'); })
      : summary
      ? Array.from(doc.querySelectorAll('table.status > tbody > tr')).filter(function (row) {
          return row.querySelector(':scope > td:first-child > a[href*="' + groupParam + '="][href*="style=overview"]');
        })
      : Array.from(doc.querySelectorAll('div.status > a[href*="' + groupParam + '="][href*="style=detail"]')).map(function (link) {
          return link.parentElement.parentElement;
        }).filter(function (card) { return card.tagName === 'TD' && card.querySelector('div.status > table.status'); });
    // The cockpit is independent of group membership. Keep native diagnostics
    // visible even when no groups exist, filters match nothing, or access is denied.
    var title = doc.querySelector('.statusTitle');
    if (!title || !doc.querySelector('body > table.headertable')) return;
    doc.body.id = serviceGroups ? 'modern-servicegroups' : 'modern-hostgroups';
    doc.body.classList.add('modern-groups', serviceGroups ? 'modern-servicegroups' : 'modern-hostgroups');
    doc.body.dataset.groupKind = serviceGroups ? 'service' : 'host';
    doc.body.dataset.groupView = style;
    doc.querySelectorAll('.headertable :is(table.hostTotals,table.serviceTotals) > tbody > tr:nth-child(2) > td').forEach(function (cell) {
      if (/^\s*0\s*$/.test(cell.textContent)) cell.classList.add('hg-total-zero');
    });
    var heading = doc.createElement('header');
    heading.className = 'hg-heading';
    var identity = doc.createElement('div');
    var eyebrow = doc.createElement('div');
    eyebrow.className = 'hg-eyebrow';
    eyebrow.textContent = serviceGroups ? 'Monitoring / Service Groups' : 'Monitoring / Host Groups';
    var h1 = doc.createElement('h1');
    h1.textContent = grid ? 'Grid' : summary ? 'Summary' : 'Overview';
    identity.append(eyebrow, h1);
    if (title) {
      var context = doc.createElement('p');
      context.textContent = title.textContent.trim();
      identity.appendChild(context);
      title.classList.add('hg-native-title');
      var filters = title.closest('table');
      if (filters) filters.classList.add('hg-filters');
    }
    var nav = doc.createElement('nav');
    nav.className = 'hg-nav';
    nav.setAttribute('aria-label', serviceGroups ? 'Service group views' : 'Host group views');
    ['overview', 'summary', 'grid'].forEach(function (mode) {
      var link = doc.createElement('a');
      var url = new URL(current.href);
      url.searchParams.set('style', mode);
      link.href = url.href;
      link.textContent = mode[0].toUpperCase() + mode.slice(1);
      if (mode === style) { link.className = 'is-active'; link.setAttribute('aria-current', 'page'); }
      nav.appendChild(link);
    });
    heading.append(identity, nav);
    doc.body.prepend(heading);
    var gridContainer = null;
    if (grid && cards.length) {
      gridContainer = doc.createElement('div');
      gridContainer.className = 'hg-grid-groups';
      cards[0].before(gridContainer);
    }
    cards.forEach(function (card) {
      card.classList.add('hg-group-card');
      if (grid) gridContainer.appendChild(card);
      var groupLink = card.querySelector(summary ? ':scope > td:first-child > a' : ':scope > div.status > a');
      if (groupLink) {
        card.setAttribute('aria-label', groupLink.textContent.trim());
      }
      if (!grid) {
        var container = card.closest('table');
        container.classList.add('hg-groups');
        container.tBodies[0].classList.add('hg-group-body');
      }
      if (!summary) {
        var table = card.querySelector(grid ? ':scope > table.status' : 'div.status > table.status');
        table.classList.add('hg-host-table');
        var labels = Array.from(table.rows[0].cells, function (cell) { return cell.textContent.trim(); });
        Array.from(table.rows).slice(1).forEach(function (row) {
          row.classList.add('hg-member-row');
          Array.from(row.cells).forEach(function (cell, index) { cell.dataset.label = labels[index] || ''; });
          if (!grid && row.cells[1]) {
            var state = doc.createElement('span');
            state.className = 'hg-host-state';
            state.dataset.state = row.cells[1].textContent.trim().toLowerCase();
            while (row.cells[1].firstChild) state.appendChild(row.cells[1].firstChild);
            row.cells[1].appendChild(state);
          }
        });
      }
      decorateStatusGroup(doc, card, style);
    });
    if (!cards.length) {
      doc.querySelectorAll('.errorMessage').forEach(function (message) {
        if (/There are no (?:service|host) groups defined\./i.test(message.textContent)) message.classList.add('hg-empty-state');
      });
      if (summary) doc.querySelectorAll('table.status').forEach(function (table) {
        if (table.rows.length === 1 && table.rows[0].querySelector('th') && /(?:Host|Service) Group/.test(table.rows[0].cells[0].textContent)) table.hidden = true;
      });
    }
    if (filters && !filters.querySelector('table.filter :is(input, select, button, a)') && !Array.from(filters.querySelectorAll('.filterValue')).some(function (value) { return value.textContent.trim(); })) {
      filters.hidden = true;
    }
    var scale = doc.getElementById('__rscale');
    if (scale) scale.remove();
  }

  // Let Nagios filter the complete result before sorting/pagination, rather than
  // hiding only the rows loaded on the current page.
  function addProblemHandlingFilter(doc, current) {
    if (doc.querySelector('.status-handled-toggle')) return;
    var style = lastParam(current, 'style') || 'detail';
    var hosts = style === 'hostdetail' && lastParam(current, 'hoststatustypes') === '12';
    var serviceState = lastParam(current, 'servicestatustypes');
    var allServiceProblems = style === 'detail' && lastParam(current, 'host') === 'all' &&
      ['28', '16', '4', '8'].indexOf(serviceState) !== -1 &&
      !lastParam(current, 'hostgroup') && !lastParam(current, 'servicegroup');
    var services = style === 'detail' && (serviceState === '28' || allServiceProblems);
    if (!hosts && !services) return;
    var title = doc.querySelector('table.pageTitle .statusTitle');
    if (!title) return;
    // Native bit masks: 2 = not in downtime, 8 = unacknowledged.
    var hostProps = Number(lastParam(current, 'hostprops')) || 0;
    var serviceProps = Number(lastParam(current, 'serviceprops')) || 0;
    var includeHandled = !(hostProps & 15) && (!services || !(serviceProps & 15));
    var unhandledOnly = (hostProps & 10) === 10 && (!services || (serviceProps & 10) === 10);
    var target = new URL(current.href);
    function setHandling(name, value) {
      // Clear both positive/negative ACK and downtime flags, keep other filters.
      var next = (value & ~15) | (includeHandled ? 10 : 0);
      target.searchParams.delete(name);
      if (next) target.searchParams.set(name, String(next));
    }
    setHandling('hostprops', hostProps);
    if (services) setHandling('serviceprops', serviceProps);
    // A previous page offset may exceed the new filtered result count.
    target.searchParams.delete('start');
    var row = doc.createElement('div');
    row.className = 'status-problem-title-row';
    var label = doc.createElement('span');
    label.className = 'status-problem-title-label';
    while (title.firstChild) label.appendChild(title.firstChild);
    var toggle = doc.createElement('button');
    toggle.type = 'button';
    toggle.className = 'status-handled-toggle';
    toggle.textContent = includeHandled ? 'Exclude handled' : 'Include handled';
    toggle.setAttribute('aria-pressed', String(includeHandled));
    toggle.title = includeHandled ? 'All problems, including acknowledged incidents and maintenance.'
      : unhandledOnly ? 'Unhandled only. Include acknowledged incidents and maintenance.'
      : 'Custom handling filters are active. Include acknowledged incidents and maintenance.';
    toggle.addEventListener('click', function () { doc.defaultView.location.assign(target.href); });
    row.appendChild(label);
    if (allServiceProblems) {
      var filters = doc.createElement('div');
      filters.className = 'status-severity-filters';
      filters.setAttribute('role', 'group');
      filters.setAttribute('aria-label', 'Filter service problems by severity');
      // Native totals precede pagination: OK, Warning, Unknown, Critical, Pending.
      var totals = doc.querySelectorAll('table.serviceTotals > tbody > tr:nth-child(2) > td');
      [['All services', '28'], ['Critical', '16', 3], ['Warning', '4', 1], ['Unknown', '8', 2]].forEach(function (item) {
        var active = serviceState === item[1];
        var button = doc.createElement('button');
        button.type = 'button';
        button.className = 'status-severity-toggle';
        var count = totals.length === 5 && totals[item[2]] && totals[item[2]].textContent.trim();
        button.textContent = item[0] + (/^\d+$/.test(count) ? ' ' + count : '');
        button.setAttribute('aria-pressed', String(active));
        button.title = active || item[1] === '28' ? 'Show all service problems' : 'Show only ' + item[0] + ' service problems';
        var destination = new URL(current.href);
        destination.searchParams.set('servicestatustypes', active ? '28' : item[1]);
        destination.searchParams.delete('start');
        button.addEventListener('click', function () { doc.defaultView.location.assign(destination.href); });
        filters.appendChild(button);
      });
      var toolbar = doc.getElementById('pagelimit');
      var limit = toolbar && toolbar.querySelector(':scope > #result_limit');
      if (limit) limit.after(filters);
      else if (toolbar) toolbar.appendChild(filters);
      else row.appendChild(filters);
    }
    toggle.style.marginLeft = 'auto';
    row.appendChild(toggle);
    title.appendChild(row);
  }

  // All native CGI tables share the same sort controls, regardless of column
  // count or wrapper tables. Only enhance real native header links.
  function enhanceTableSorting(doc, current) {
    var direction = lastParam(current, 'sorttype');
    var option = lastParam(current, 'sortoption');
    // Native summaries also describe default sorting (not always present in the
    // URL), especially Scheduling Queue's next-check ordering.
    var summary = Array.from(doc.querySelectorAll('.statusSort')).find(function (node) {
      return /^Entries sorted by\b/.test(node.textContent.trim());
    });
    var nativeDirection = summary && /\((ascending|descending)\)/i.exec(summary.textContent);
    var nativeColumn = summary && summary.querySelector('b');
    if (!direction && nativeDirection) direction = nativeDirection[1].toLowerCase() === 'ascending' ? '1' : '2';
    var headers = new Map();
    doc.querySelectorAll('th a[href*="sorttype="][href*="sortoption="]').forEach(function (link) {
      var target = new URL(link.href);
      var sortDirection = lastParam(target, 'sorttype');
      var original = link.querySelector('img');
      if (!original || target.origin !== current.origin || target.pathname !== current.pathname ||
          (sortDirection !== '1' && sortDirection !== '2')) return;
      if (!option && nativeColumn) {
        var nativeLabel = 'Sort by ' + nativeColumn.textContent.trim() + ' (';
        var imageLabel = original.getAttribute('title') || original.getAttribute('alt') || '';
        if (imageLabel.toLowerCase().startsWith(nativeLabel.toLowerCase())) option = lastParam(target, 'sortoption');
      }
      var header = link.closest('th');
      if (!headers.has(header)) { headers.set(header, true); header.removeAttribute('aria-sort'); }
      var label = original.getAttribute('title') || original.getAttribute('alt') ||
        'Sort ' + header.textContent.trim() + (sortDirection === '1' ? ' ascending' : ' descending');
      link.classList.add('status-sort-link');
      link.setAttribute('aria-label', label);
      link.setAttribute('title', label);
      if (!link.querySelector('svg')) {
        var svg = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('width', '12');
        svg.setAttribute('height', '12');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        var path = doc.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', sortDirection === '1' ? 'm6 15 6-6 6 6' : 'm6 9 6 6 6-6');
        svg.appendChild(path);
        link.appendChild(svg);
      }
      var active = sortDirection === direction && lastParam(target, 'sortoption') === option;
      link.classList.toggle('is-active', active);
      if (active) header.setAttribute('aria-sort', direction === '1' ? 'ascending' : 'descending');
    });
  }

  // Decorate native service detail rows without replacing links, icons or CGI controls.
  function modernizeStatusRows(doc, table) {
    var hostDetail = !table.querySelector(':scope > tbody > tr > th:nth-child(7)');
    table.classList.add('modern-status-list');
    Array.from(table.rows).forEach(function (row) {
      var cell = Array.from(row.cells).find(function (node, index) {
        if (hostDetail && index !== 1) return false;
        return /^(CRITICAL|WARNING|UNKNOWN|OK|UP|DOWN|UNREACHABLE|PENDING)$/.test(node.textContent.trim()) &&
          Array.from(node.classList).some(function (name) { return /^status(?:HOST)?(?:CRITICAL|WARNING|UNKNOWN|OK|UP|DOWN|UNREACHABLE|PENDING)(?:ACK|SCHED)?$/.test(name); });
      });
      if (!cell || cell.querySelector('.status-incident-badge')) return;
      var state = cell.textContent.trim().toLowerCase();
      row.classList.add('status-incident-row');
      state = ({ up: 'ok', down: 'critical', unreachable: 'unknown' })[state] || state;
      row.dataset.severity = state;
      // Native service lists leave an empty host cell on continuation rows.
      // Preserve that gap instead of painting it as another independent host.
      var hostCell = !hostDetail && row.cells.length === 7 ? row.cells[0] : null;
      if (hostCell) hostCell.classList.add('status-incident-host');
      if (hostCell && hostCell.rowSpan === 1 && !hostCell.textContent.trim() &&
          !hostCell.querySelector('a[href], img, svg, input, button, select')) {
        hostCell.classList.add('status-incident-gap');
      }
      var leading = Array.from(row.cells).find(function (node) {
        return node.rowSpan === 1 && !node.classList.contains('status-incident-host') &&
          !node.classList.contains('status-incident-gap');
      });
      if (leading) leading.classList.add('status-incident-leading');
      Array.from(row.cells).forEach(function (node) {
        if (node.rowSpan > 1 || node.rowSpan === 0) node.classList.add('status-incident-shared');
      });
      var badge = doc.createElement('span');
      badge.className = 'status-incident-badge';
      var svg = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
      svg.setAttribute('viewBox', '0 0 24 24');
      svg.setAttribute('width', '16'); svg.setAttribute('height', '16');
      svg.setAttribute('aria-hidden', 'true'); svg.setAttribute('focusable', 'false');
      svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor');
      svg.setAttribute('stroke-width', '1.8'); svg.setAttribute('stroke-linecap', 'round'); svg.setAttribute('stroke-linejoin', 'round');
      var path = doc.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', state === 'warning' ? 'M12 3 2 21h20L12 3Z M12 9v5 M12 17h.01' :
        state === 'ok' ? 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20 M7 12l3 3 7-7' :
        state === 'pending' ? 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20 M12 6v6l4 2' :
        state === 'unknown' ? 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20 M9.1 9a3 3 0 0 1 5.8 1c0 2-3 2-3 4 M12 17h.01' :
        'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20 M12 7v6 M12 17h.01');
      svg.appendChild(path); badge.appendChild(svg);
      while (cell.firstChild) badge.appendChild(cell.firstChild);
      cell.appendChild(badge);
    });
  }

  function addIncidentActions(doc, table, current) {
    if (table.classList.contains('status-incident-expandable')) return;
    var headers = table.querySelectorAll(':scope > tbody > tr > th');
    var serviceDetail = headers.length === 7;
    if (!serviceDetail && headers.length !== 5) return;
    var rows = Array.from(table.querySelectorAll(':scope > tbody > tr.status-incident-row'));
    if (!rows.length) return;
    // Keep the native table intact for uncommon CGI variants with shared cells.
    if (rows.some(function (row) {
      return row.cells.length !== headers.length ||
        Array.from(row.cells).some(function (cell) { return cell.rowSpan !== 1; });
    })) return;
    var removeAck = {
      type: serviceDetail ? 52 : 51, label: 'Remove problem acknowledgment',
      icon: 'M9 5 4 10l5 5 M4 10h10a6 6 0 0 1 0 12h-2'
    };
    var commands = serviceDetail ? [
      { type: 7, label: 'Re-schedule next check of this service', icon: 'M12 3v4m0 5 4 2 M20 12a8 8 0 1 1-3-6' },
      { type: 34, acknowledge: true, label: 'Acknowledge this problem', icon: 'M5 12l4 4L19 6' },
      { type: 56, label: 'Schedule downtime for this service', icon: 'M4 5h16v16H4z M4 10h16 M8 3v4m8-4v4 M9 15h6' },
      { type: 17, label: 'Schedule a check of all services of this host', icon: 'M3 5h12v4H3z M3 11h12v4H3z M3 17h12v4H3z M17 6a5 5 0 1 1-1 8 M17 3v3h-3' }
    ] : [
      { type: 96, label: 'Re-schedule next check of this host', icon: 'M12 3v4m0 5 4 2 M20 12a8 8 0 1 1-3-6' },
      { type: 33, acknowledge: true, label: 'Acknowledge this problem', icon: 'M5 12l4 4L19 6' },
      { type: 55, label: 'Schedule downtime for this host', icon: 'M4 5h16v16H4z M4 10h16 M8 3v4m8-4v4 M9 15h6' },
      { type: 17, label: 'Schedule a check of all services of this host', icon: 'M3 5h12v4H3z M3 11h12v4H3z M3 17h12v4H3z M17 6a5 5 0 1 1-1 8 M17 3v3h-3' }
    ];
    function icon(pathData) {
      var svg = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
      svg.setAttribute('viewBox', '0 0 24 24');
      svg.setAttribute('aria-hidden', 'true');
      var path = doc.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', pathData);
      svg.appendChild(path);
      return svg;
    }
    var statusIcons = {
      comment: 'M5 4h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2h-8l-5 4v-4H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z',
      ack: 'M12 2 21 6v6q0 6-9 10-9-4-9-10V6Z M8 12l3 3 5-6',
      action: 'M3 3v18h18 M7 15l4-5 4 3 6-8',
      downtime: 'M4 5h16v16H4z M4 10h16 M8 3v4m8-4v4 M9 15h6',
      ndisabled: 'M3 3l18 18 M6 6q-1 2-1 6l-2 5h14 M10 3q9-2 9 10 M10 20q2 3 4 0',
      disabled: 'M12 2a10 10 0 1 0 0 20 10 10 0 1 0 0-20 M5 5l14 14',
      passiveonly: 'M12 3v12m-5-5 5 5 5-5 M4 15v6h16v-6',
      flapping: 'M2 12h5l3-9 4 18 3-9h5',
      notes: 'M5 3h10l4 4v14H5Z M9 11h6 M9 15h6',
      status2: 'M4 3h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z M5 10h4l2-4 3 8 2-4h3 M12 17v4 M8 21h8'
    };
    function decorateStatusIcons(cell) {
      cell.querySelectorAll('a > img[src]').forEach(function (img) {
        var src = img.getAttribute('src').split(/[?#]/)[0];
        var match = /(?:^|\/)([a-z0-9]+)(?:-dark)?\.(?:gif|svg|png)$/i.exec(src);
        if (!match || /\/logos\//i.test(src)) return;
        var kind = match[1].toLowerCase();
        var link = img.parentElement;
        var label = img.title || img.alt || link.title;
        if (!label || typeof statusIcons[kind] !== 'string' || link.textContent.trim()) return;
        link.dataset.statusIcon = kind;
        link.title = label;
        link.setAttribute('aria-label', label);
        img.replaceWith(icon(statusIcons[kind]));
      });
    }
    function alignHostShortcuts(content) {
      var details = content.querySelector('a[data-status-icon="status2"]');
      if (!details) return;
      var identity = doc.createElement('div');
      var indicators = doc.createElement('div');
      indicators.className = 'status-host-indicators';
      content.querySelectorAll('a[data-status-icon]').forEach(function (link) {
        var cell = link.parentElement;
        if (link !== details) indicators.appendChild(link);
        else link.remove();
        if (cell.tagName === 'TD' && !cell.children.length && !cell.textContent.trim()) cell.remove();
      });
      while (content.firstChild) identity.appendChild(content.firstChild);
      content.classList.add('status-host-shortcuts');
      content.append(identity, details, indicators);
    }
    function moveHostLogo(content, line) {
      var logo = content.querySelector('img[src*="/logos/" i], img[src^="logos/" i]');
      if (!logo) return;
      var link = logo.closest('a');
      var item = link || logo;
      // Keep native links intact, including any that already wrap the host name.
      if (link && (link.textContent.trim() || link.children.length !== 1)) return;
      var cell = item.parentElement;
      item.classList.add('status-host-logo');
      table.classList.add('has-host-logo');
      line.appendChild(item);
      if (cell.tagName === 'TD' && !cell.children.length && !cell.textContent.trim()) cell.remove();
    }
    var detailItems = [];
    var expandAll;
    var storageKey = 'nagios.status.expandServiceDetails';
    var initiallyExpanded = false;
    if (serviceDetail) {
      try { initiallyExpanded = doc.defaultView.localStorage.getItem(storageKey) === 'true'; }
      catch (error) { /* Browser storage is optional. */ }
    }
    function setExpanded(item, expanded) {
      item.row.hidden = !expanded;
      item.toggle.setAttribute('aria-expanded', String(expanded));
      item.toggle.title = expanded ? 'Hide status information' : 'Show status information';
      item.toggle.setAttribute('aria-label', item.toggle.title);
    }
    function syncExpandAll() {
      if (!expandAll) return;
      var expanded = detailItems.every(function (item) { return !item.row.hidden; });
      expandAll.setAttribute('aria-expanded', String(expanded));
      expandAll.lastChild.textContent = expanded ? 'Collapse all details' : 'Expand all details';
    }
    var detailAnchor;
    rows.forEach(function (row, index) {
      var cells = Array.from(row.cells);
      // The native list has a separate output cell even when the host name is blank.
      var targetCell = cells[serviceDetail ? 1 : 0];
      var outputCell = cells[cells.length - 1];
      var targetLink = Array.from(targetCell.querySelectorAll('a[href]')).find(function (link) {
        var url = new URL(link.href, current.href);
        return url.searchParams.has('host') && (!serviceDetail || url.searchParams.has('service'));
      });
      var target = targetLink && new URL(targetLink.href, current.href);
      var host = target && target.searchParams.get('host');
      var service = serviceDetail && target && target.searchParams.get('service');
      var detailId = 'status-incident-detail-' + index;
      var detailRow = doc.createElement('tr');
      detailRow.className = 'status-incident-detail-row';
      detailRow.dataset.severity = row.dataset.severity;
      detailRow.id = detailId;
      if (serviceDetail) {
        detailRow.classList.add('status-incident-service-detail');
        var hostGap = doc.createElement('td');
        hostGap.className = 'status-incident-detail-gap';
        hostGap.setAttribute('aria-hidden', 'true');
        detailRow.appendChild(hostGap);
      }
      var detailCell = doc.createElement('td');
      detailCell.className = 'status-incident-detail-cell';
      detailCell.colSpan = headers.length - (serviceDetail ? 1 : 0);
      var detail = doc.createElement('div');
      detail.className = 'status-incident-detail-content';
      var heading = doc.createElement('strong');
      heading.className = 'status-incident-detail-heading';
      heading.textContent = 'Status Information';
      detail.appendChild(heading);
      var meta = doc.createElement('div');
      meta.className = 'status-incident-detail-meta';
      meta.textContent = 'Duration ' + cells[serviceDetail ? 4 : 3].textContent.trim() +
        (serviceDetail ? ' · attempt ' + cells[5].textContent.trim() : '');
      detail.appendChild(meta);
      var output = doc.createElement('div');
      output.className = 'status-incident-detail-output';
      while (outputCell.firstChild) output.appendChild(outputCell.firstChild);
      detail.appendChild(output);
      detailCell.appendChild(detail);
      detailRow.appendChild(detailCell);
      row.after(detailRow);
      var toggle = doc.createElement('button');
      toggle.type = 'button';
      toggle.className = 'status-incident-expand';
      toggle.setAttribute('aria-controls', detailId);
      toggle.appendChild(icon('m9 6 6 6-6 6'));
      var item = { row: detailRow, toggle: toggle };
      detailItems.push(item);
      setExpanded(item, initiallyExpanded);
      toggle.addEventListener('click', function () {
        setExpanded(item, detailRow.hidden);
        syncExpandAll();
      });
      targetCell.classList.add('status-incident-target');
      var targetLine = doc.createElement('div');
      targetLine.className = 'status-incident-target-line';
      var targetContent = doc.createElement('div');
      targetContent.className = 'status-incident-target-content';
      while (targetCell.firstChild) targetContent.appendChild(targetCell.firstChild);
      if (!detailAnchor) detailAnchor = serviceDetail ? (targetLink || targetContent) : toggle;
      targetLine.appendChild(toggle);
      if (serviceDetail && !cells[0].classList.contains('status-incident-gap')) {
        var hostLine = doc.createElement('div');
        var hostContent = doc.createElement('div');
        hostLine.className = 'status-service-host-line';
        while (cells[0].firstChild) hostContent.appendChild(cells[0].firstChild);
        moveHostLogo(hostContent, hostLine);
        hostLine.appendChild(hostContent);
        decorateStatusIcons(hostContent);
        if (host) {
          var details = hostContent.querySelector('a[data-status-icon="status2"]') || doc.createElement('a');
          var detailsUrl = new URL('status.cgi', current.href);
          detailsUrl.searchParams.set('host', host);
          details.href = detailsUrl.href;
          details.dataset.statusIcon = 'status2';
          details.title = 'View Service Details For This Host';
          details.setAttribute('aria-label', details.title + ' (' + host + ')');
          if (!details.firstChild) details.appendChild(icon(statusIcons.status2));
          hostLine.appendChild(details);
        }
        cells[0].appendChild(hostLine);
      }
      if (!serviceDetail) {
        targetLine.classList.add('status-host-line');
        moveHostLogo(targetContent, targetLine);
      }
      targetLine.appendChild(targetContent);
      targetCell.appendChild(targetLine);
      outputCell.classList.add('status-incident-actions-cell');
      var problem = !/^(ok|pending)$/.test(row.dataset.severity || '');
      if (host && (!serviceDetail || service)) {
        // A service's host can be acknowledged independently of the service.
        var acknowledged = problem && (cells.slice(serviceDetail ? 1 : 0).some(function (cell) {
          return /\bstatus(?:BG|HOST)?(?:DOWN|UNREACHABLE|WARNING|CRITICAL|UNKNOWN)ACK\b/.test(cell.className);
        }) || targetContent.querySelector('img[alt*="problem has been acknowledged" i], img[title*="problem has been acknowledged" i]'));
        var actions = doc.createElement('div');
        actions.className = 'status-incident-actions';
        commands.forEach(function (command) {
          if (command.acknowledge) {
            if (!problem) return;
            if (acknowledged) command = removeAck;
          }
          var url = new URL('cmd.cgi', current.href);
          url.searchParams.set('cmd_typ', String(command.type));
          url.searchParams.set('host', host);
          if (serviceDetail && command.type !== 17) url.searchParams.set('service', service);
          var link = doc.createElement('a');
          link.className = 'status-incident-action';
          link.href = url.href;
          link.title = command.label;
          link.setAttribute('aria-label', command.label);
          link.appendChild(icon(command.icon));
          actions.appendChild(link);
        });
        outputCell.appendChild(actions);
      }
      // Read the native ACK marker before replacing its image.
      decorateStatusIcons(targetContent);
      if (!serviceDetail) alignHostShortcuts(targetContent);
    });
    if (!detailItems.length) return;
    if (serviceDetail) {
      expandAll = doc.createElement('button');
      expandAll.type = 'button';
      expandAll.className = 'status-expand-all';
      expandAll.title = 'Toggle Status Information for all services on this page';
      expandAll.append(icon('M5 5h14 M6 10l6 5 6-5 M6 15l6 5 6-5'), doc.createElement('span'));
      expandAll.addEventListener('click', function () {
        var expanded = expandAll.getAttribute('aria-expanded') !== 'true';
        detailItems.forEach(function (item) { setExpanded(item, expanded); });
        syncExpandAll();
        try { doc.defaultView.localStorage.setItem(storageKey, String(expanded)); }
        catch (error) { /* Keep the current view usable without storage. */ }
      });
      syncExpandAll();
      var toolbar = doc.getElementById('pagelimit');
      var limit = toolbar && toolbar.querySelector(':scope > #result_limit');
      if (limit) limit.after(expandAll);
      else if (toolbar) toolbar.prepend(expandAll);
      else table.before(expandAll);
    }
    table.classList.add('status-incident-expandable');
    headers[headers.length - 1].textContent = 'Quick actions';
    function positionDetails() {
      if (!detailAnchor) return;
      var origin = serviceDetail ? detailAnchor.closest('.status-incident-target') : table;
      var scale = table.getBoundingClientRect().width / table.offsetWidth || 1;
      var offset = (detailAnchor.getBoundingClientRect().left - origin.getBoundingClientRect().left) / scale;
      table.style.setProperty('--status-incident-detail-indent', Math.max(0, offset - 18) + 'px');
    }
    positionDetails();
    if (doc.defaultView.ResizeObserver) new doc.defaultView.ResizeObserver(positionDetails).observe(table);
    else doc.defaultView.addEventListener('resize', positionDetails);
  }

  function addHostProblemCounts(doc, table, current) {
    var mask = Number(lastParam(current, 'servicestatustypes'));
    if ((lastParam(current, 'style') || 'detail') !== 'detail' || !mask || (mask & ~28) ||
        !table.querySelector(':scope > tbody > tr > th:nth-child(7)')) return;
    var groups = new Map();
    var previousHost = '';
    table.querySelectorAll('.status-host-problem-count').forEach(function (badge) { badge.remove(); });
    Array.from(table.rows).forEach(function (row) {
      var state = Array.from(row.cells).find(function (cell) {
        return /^(CRITICAL|WARNING|UNKNOWN)$/.test(cell.textContent.trim()) &&
          cell.querySelector('.status-incident-badge');
      });
      if (!state) return;
      var hostCell = row.cells.length === 7 ? row.cells[0] : null;
      var nameLink = hostCell && Array.from(hostCell.querySelectorAll('a[href]:not(.status-host-logo)')).find(function (link) {
        var url = new URL(link.href, current.href);
        return url.searchParams.has('host') && !url.searchParams.has('service');
      });
      var serviceLink = row.querySelector('a[href*="service="][href*="host="]');
      var host = nameLink ? new URL(nameLink.href, current.href).searchParams.get('host') :
        serviceLink ? new URL(serviceLink.href, current.href).searchParams.get('host') :
        hostCell && !hostCell.classList.contains('status-incident-gap') ?
          (hostCell.dataset.incidentHost || hostCell.textContent.trim()) : previousHost;
      if (!host) return;
      previousHost = host;
      if (!groups.has(host)) groups.set(host, { count: 0, labels: [] });
      var group = groups.get(host);
      group.count++;
      if (hostCell && !hostCell.classList.contains('status-incident-gap')) {
        hostCell.dataset.incidentHost = host;
        group.labels.push({ cell: hostCell, link: nameLink });
      }
    });
    groups.forEach(function (group, host) {
      group.labels.forEach(function (label) {
        var badge = doc.createElement('span');
        badge.className = 'status-host-problem-count';
        badge.textContent = group.count + (group.count === 1 ? ' problem' : ' problems');
        badge.title = 'Service problems matching the current filters on this page.';
        badge.setAttribute('aria-label', badge.textContent + ' on this page for ' + host);
        if (label.link) label.link.after(badge);
        else label.cell.appendChild(badge);
      });
    });
  }

  window.enhanceNagiosStatusSorting = function (frame) {
    try {
      var doc = frame && frame.contentDocument;
      if (!doc || !doc.body) return;
      if (!refreshCountdowns.has(doc)) updateFooterRefresh(doc, null);
      var current = new URL(doc.location.href);
      if (!/\.cgi$/.test(current.pathname)) return;
      enhanceTableSorting(doc, current);
      removeNativeNotificationNotice(doc);
      if (!doc.body.classList.contains('status') || !/\/status\.cgi$/.test(current.pathname)) return;
      // Classify once. Body-wide CSS :has() checks otherwise run repeatedly
      // while Firefox is parsing the nested tables in each CGI row.
      var table = doc.querySelector('body.status > table.status:has(> tbody > tr > th:nth-child(7)), body.status > div > table.status:has(> tbody > tr > th:nth-child(5)):not(:has(> tbody > tr > th:nth-child(6)))');
      if (table) {
        doc.body.classList.add('status-detail', table.parentNode === doc.body ? 'status-service-detail' : 'status-host-detail');
      }
      // Some Core versions copy pagination inside the Page Tour callback.
      // Leave it to Core when that callback is present but still pending.
      var topPages = doc.getElementById('top_page_numbers');
      var bottomPages = doc.getElementById('bottom_page_numbers');
      if (topPages && bottomPages && !topPages.firstElementChild && typeof doc.defaultView.vBoxId === 'undefined') {
        bottomPages.querySelectorAll(':scope > :is(.inner_numbers, br, .itemTotalsTitle)').forEach(function (child) {
          topPages.appendChild(child.cloneNode(true));
        });
      }
      enhanceStatusGroups(doc, current);
      addLiveIndicator(doc);
      addStatusDashboard(doc);
      addProblemHandlingFilter(doc, current);
      if (!table) return;
      modernizeStatusRows(doc, table);
      addHostProblemCounts(doc, table, current);
      addIncidentActions(doc, table, current);
      var toolbar = doc.getElementById('pagelimit');
      var summary = Array.from(doc.querySelectorAll('body > table.pageTitle .statusSort')).find(function (node) {
        return /^Entries sorted by\b/.test(node.textContent.trim());
      });
      if (toolbar && summary) {
        summary.classList.add('status-sort-summary');
        toolbar.classList.add('has-sort-summary');
        toolbar.appendChild(summary);
      }
      var headers = table.querySelectorAll(':scope > tbody > tr > th');
      if (!table.classList.contains('status-incident-expandable')) addOutputDivider(doc, table, headers[6]);
    } catch (error) {
      // Preserve native controls on unrelated, unavailable or cross-origin pages.
    }
  };
})();

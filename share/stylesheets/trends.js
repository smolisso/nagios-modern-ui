(function () {
  'use strict';

  var asset = new URL('trends.css', document.currentScript.src);
  asset.search = new URL(document.currentScript.src).search;
  var pending = new WeakSet();

  function render(doc, current) {
    if (doc.body.classList.contains('modern-trends')) return;
    var info = doc.querySelector('table.infoBox');
    var header = info && info.closest('body > table');
    var title = header && header.querySelector('.dataTitle');
    var image = doc.querySelector('img[name="trendsimage"]');
    var form = header && header.querySelector('form');
    // Selection wizards, denied reports and unrecognized CGI versions stay native.
    if (!title || !image || !form || !current.searchParams.get('host')) return;
    var nativeImageUrl = new URL(image.src, doc.location.href);
    var start = Number(nativeImageUrl.searchParams.get('t1'));
    var end = Number(nativeImageUrl.searchParams.get('t2'));
    var service = nativeImageUrl.searchParams.has('service');
    var states = service ? ['OK', 'WARNING', 'UNKNOWN', 'CRITICAL', 'INDETERMINATE'] : ['UP', 'DOWN', 'UNREACHABLE', 'INDETERMINATE'];
    var map = Array.from(doc.querySelectorAll('map')).find(function (node) { return '#' + node.name === image.getAttribute('usemap'); });
    var areas = map ? Array.from(map.querySelectorAll('area')) : [];
    var totals = Object.fromEntries(states.map(function (state) { return [state, 0]; }));
    var intervals = [];
    var valid = Number.isFinite(start) && Number.isFinite(end) && end > start && Number.isFinite(new Date(start * 1000).getTime()) && Number.isFinite(new Date(end * 1000).getTime()) && Number(image.getAttribute('width')) === 900 && areas.length > 0;
    // These are the standard Nagios CGI map coordinates, not estimated times.
    // A changed/disabled map uses the original image instead of guessing data.
    areas.forEach(function (area) {
      var raw = area.getAttribute('onmouseover') || '';
      var stateMatch = /<B>\s*<U>(UP|DOWN|UNREACHABLE|OK|WARNING|UNKNOWN|CRITICAL|\?)<\/U>\s*<\/B>/i.exec(raw);
      var duration = /<B>Duration<\/B>:\s*<I>(\d+)d\s+(\d+)h\s+(\d+)m\s+(\d+)s<\/I>/i.exec(raw);
      var coords = (area.getAttribute('coords') || '').split(',').map(Number);
      var href = new URL(area.getAttribute('href') || '', doc.location.href);
      var state = stateMatch && (stateMatch[1] === '?' ? 'INDETERMINATE' : stateMatch[1].toUpperCase());
      if (!state || !states.includes(state) || !duration || coords.length !== 4 || !coords.every(Number.isFinite) ||
          coords[0] < 116 || coords[2] > 613 || coords[2] < coords[0] || coords[3] !== (service ? 145 : 125) ||
          href.origin !== current.origin || href.pathname !== current.pathname) { valid = false; return; }
      var seconds = Number(duration[1]) * 86400 + Number(duration[2]) * 3600 + Number(duration[3]) * 60 + Number(duration[4]);
      totals[state] += seconds;
      var popup = raw.match(/showPopup\(\s*"([\s\S]*)",\s*event\)/i);
      // Treat the popup as text; never execute its handler or insert plugin HTML.
      var text = popup ? popup[1].replace(/<BR\s*\/?\s*>/gi, '\n').replace(/<[^>]*>/g, '') : state;
      text = text.replace(/&(amp|lt|gt|quot|apos|nbsp);/g, function (_, entity) { return { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ' }[entity]; });
      intervals.push({ state: state, seconds: seconds, left: (coords[0] - 116) / 498 * 100, width: (coords[2] - coords[0] + 1) / 498 * 100, href: href.href, text: text });
    });
    var known = Object.values(totals).reduce(function (a, b) { return a + b; }, 0);
    valid = valid && known <= end - start;
    if (valid) totals.INDETERMINATE += end - start - known;

    function el(tag, name, text) {
      var node = doc.createElement(tag);
      if (name) node.className = name;
      if (text != null) node.textContent = text;
      return node;
    }
    function heading(text) { return el('h2', '', text); }
    function durationText(seconds) {
      var days = Math.floor(seconds / 86400), hours = Math.floor(seconds % 86400 / 3600), minutes = Math.floor(seconds % 3600 / 60);
      return (days ? days + 'd ' : '') + (hours ? hours + 'h ' : '') + (minutes ? minutes + 'm ' : '') + (seconds % 60 || (!days && !hours && !minutes) ? seconds % 60 + 's' : '');
    }
    var root = el('main', 'tr-page');
    var hero = el('header', 'tr-hero');
    var identity = el('div', 'tr-identity');
    identity.append(el('div', 'tr-eyebrow', 'Monitoring / Trends'), el('h1', '', service ? nativeImageUrl.searchParams.get('service') : current.searchParams.get('host')));
    identity.append(el('p', 'tr-subtitle', service ? 'Service state history on ' + current.searchParams.get('host') : 'Host state history'));
    var period = el('div', 'tr-period');
    period.append(el('span', 'tr-eyebrow', 'Report range'));
    ['.reportRange', '.reportDuration'].forEach(function (selector) { var node = header.querySelector(selector); if (node) period.appendChild(node); });
    hero.append(identity, period);
    root.appendChild(hero);
    var nav = el('nav', 'tr-nav');
    nav.setAttribute('aria-label', 'Related reports');
    var labels = { 'avail.cgi': 'Availability', 'histogram.cgi': 'Histogram', 'status.cgi': 'Status details', 'history.cgi': 'History', 'notifications.cgi': 'Notifications', 'trends.cgi': 'Host trends' };
    header.querySelectorAll('table.linkBox a[href]').forEach(function (link) {
      var name = new URL(link.href).pathname.split('/').pop();
      link.title = link.textContent.trim();
      if (labels[name]) link.textContent = labels[name];
      nav.appendChild(link);
    });
    if (nav.children.length) root.appendChild(nav);
    var layout = el('div', 'tr-layout');
    var report = el('section', 'tr-panel tr-report');
    var reportHeading = el('div', 'tr-section-heading');
    reportHeading.append(heading('State history'), el('p', '', valid ? 'Select an interval to zoom into its time range.' : 'Native Nagios report for the selected time range.'));
    report.appendChild(reportHeading);
    if (valid) {
      var metrics = el('div', 'tr-metrics');
      states.forEach(function (state) {
        var metric = el('div', 'tr-metric'); metric.dataset.state = state.toLowerCase();
        metric.append(el('span', 'tr-state-label', state === 'INDETERMINATE' ? 'Indeterminate' : state), el('strong', '', (totals[state] / (end - start) * 100).toFixed(2) + '%'), el('small', '', durationText(totals[state])));
        metrics.appendChild(metric);
      });
      report.appendChild(metrics);
      var scroll = el('div', 'tr-timeline-scroll');
      var timeline = el('div', 'tr-timeline');
      timeline.setAttribute('role', 'group'); timeline.setAttribute('aria-label', 'State intervals. Select an interval to zoom.');
      states.forEach(function (state) {
        var row = el('div', 'tr-lane'); row.dataset.state = state.toLowerCase();
        var label = el('span', 'tr-lane-label', state === 'INDETERMINATE' ? 'Indeterminate' : state);
        var track = el('div', 'tr-track');
        intervals.filter(function (interval) { return interval.state === state; }).forEach(function (interval) {
          var link = el('a', 'tr-interval'); link.href = interval.href; link.title = interval.text;
          link.setAttribute('aria-label', interval.text.replace(/\n/g, '. '));
          link.style.left = interval.left + '%'; link.style.width = interval.width + '%';
          track.appendChild(link);
        });
        row.append(label, track); timeline.appendChild(row);
      });
      var axis = el('div', 'tr-axis');
      var config = window.NagiosModernUITime ? window.NagiosModernUITime.resolve() : { timeZone: 'UTC' };
      var formatter = new Intl.DateTimeFormat('en-GB', { timeZone: config.timeZone, day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
      for (var i = 0; i <= 4; i++) axis.appendChild(el('span', '', formatter.format(new Date((start + (end - start) * i / 4) * 1000))));
      timeline.appendChild(axis); scroll.appendChild(timeline); report.appendChild(scroll);
      report.appendChild(el('p', 'tr-chart-note', 'Times shown in ' + config.timeZone + '. Indeterminate includes periods without a known state.'));
    }
    var nativeGraph = valid ? el('details', 'tr-native') : el('div', 'tr-native tr-native-fallback');
    if (valid) nativeGraph.appendChild(el('summary', '', 'Original Nagios graph'));
    var canvas = el('div', 'tr-native-scroll');
    // Keep intrinsic image dimensions and the original map in the same document.
    // Resizing this image would misalign the native clickable coordinates.
    canvas.appendChild(image); nativeGraph.appendChild(canvas); report.appendChild(nativeGraph);
    var settings = el('aside', 'tr-panel tr-settings');
    settings.append(heading('Report settings'), el('p', '', 'Choose the period and assumptions used by Nagios.'));
    var options = form.querySelector('table.optBox');
    var fields = el('div', 'tr-fields');
    var names = { timeperiod: 'Report period', zoom: 'Zoom factor', backtrack: 'Backtracked archives', initialassumedhoststate: 'First assumed host state', initialassumedservicestate: 'First assumed service state' };
    var controls = Array.from(form.querySelectorAll('select, input:not([type="hidden"]):not([type="submit"])'));
    var supported = controls.every(function (control) { return !!names[control.name]; });
    if (supported) {
      controls.sort(function (a, b) { return (a.name === 'timeperiod' ? -1 : 0) - (b.name === 'timeperiod' ? -1 : 0); });
      controls.forEach(function (control) { var label = el('label', 'tr-field'); label.append(el('span', '', names[control.name]), control); fields.appendChild(label); });
      form.querySelectorAll('input[type="hidden"]').forEach(function (input) { fields.appendChild(input); });
      var submit = form.querySelector('input[type="submit"]');
      if (submit) fields.appendChild(submit);
      // Preserve any context help and unrecognized links instead of dropping them.
      if (options) options.querySelectorAll('a[href]').forEach(function (link) { fields.appendChild(link); });
      if (options) options.hidden = true;
      form.appendChild(fields);
    }
    settings.appendChild(form);
    var metadata = el('details', 'tr-metadata');
    metadata.append(el('summary', '', 'Report information'), info);
    settings.appendChild(metadata);
    layout.append(report, settings); root.appendChild(layout);
    header.before(root); header.hidden = true;
    doc.body.classList.add('modern-trends');
    var scale = doc.getElementById('__rscale'); if (scale) scale.remove();
  }

  window.enhanceNagiosTrends = function (frame) {
    try {
      var doc = frame && frame.contentDocument;
      if (!doc || !doc.body || !doc.body.classList.contains('trends') || !/\/trends\.cgi$/.test(doc.location.pathname) || doc.body.classList.contains('modern-trends') || pending.has(doc)) return;
      var current = new URL(doc.location.href);
      pending.add(doc);
      var style = doc.createElement('link'); style.rel = 'stylesheet'; style.href = asset.href;
      style.onload = function () { pending.delete(doc); try { render(doc, current); } catch (error) { /* Native report stays available if enhancement is unsupported. */ } };
      style.onerror = function () { pending.delete(doc); style.remove(); };
      doc.head.appendChild(style);
    } catch (error) { /* Cross-origin and unsupported reports keep their native view. */ }
  };
})();

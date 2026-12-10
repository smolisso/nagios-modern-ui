(function () {
  'use strict';
  var script = document.currentScript;
  var stylesheet = new URL('process-info.css' + new URL(script.src).search, script.src).href;
  var pending = new WeakSet();
  var paths = {
    process: 'M6 6h12v12H6zM9 9h6v6H9zM9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4',
    version: 'm12 3 10 5-10 5L2 8zM2 12l10 5 10-5M2 16l10 5 10-5',
    clock: 'M12 8v4l3 2M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0',
    calendar: 'M4 5h16v16H4zM4 10h16M8 3v4M16 3v4',
    activity: 'M2 12h4l3-8 6 16 3-8h4',
    bell: 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4',
    refresh: 'M20 7v5h-5M4 17v-5h5M5 8a8 8 0 0 1 13-3l2 3M4 16l2 3a8 8 0 0 0 13-3',
    power: 'M12 2v10M6 5a9 9 0 1 0 12 0',
    controls: 'M3 6h18M3 12h18M3 18h18M8 3v6M16 9v6M8 15v6',
    arrow: 'm9 5 7 7-7 7'
  };
  var features = [
    ['Notifications Enabled?', 'Notifications', 'bell'],
    ['Service Checks Being Executed?', 'Active service checks', 'activity'],
    ['Passive Service Checks Being Accepted?', 'Passive service checks', 'version'],
    ['Host Checks Being Executed?', 'Active host checks', 'activity'],
    ['Passive Host Checks Being Accepted?', 'Passive host checks', 'version'],
    ['Event Handlers Enabled?', 'Event handlers', 'controls'],
    ['Obsessing Over Services?', 'Service check obsessing', 'refresh'],
    ['Obsessing Over Hosts?', 'Host check obsessing', 'refresh'],
    ['Flap Detection Enabled?', 'Flap detection', 'activity'],
    ['Performance Data Being Processed?', 'Performance data processing', 'version']
  ];
  function el(doc, tag, name, text) {
    var result = doc.createElement(tag); if (name) result.className = name;
    if (text != null) result.textContent = text; return result;
  }
  function icon(doc, name) {
    var svg = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('aria-hidden', 'true'); svg.setAttribute('focusable', 'false');
    var path = doc.createElementNS(svg.namespaceURI, 'path'); path.setAttribute('d', paths[name]); svg.appendChild(path); return svg;
  }
  function text(node) { return node ? node.textContent.replace(/\s+/g, ' ').trim() : ''; }
  function key(value) { return value.replace(/[:?]\s*$/, '').trim().toLowerCase(); }
  function panel(doc, title) {
    var result = el(doc, 'section', 'pr-panel'); result.appendChild(el(doc, 'h2', '', title)); return result;
  }
  function render(doc) {
    if (doc.getElementById('modern-process-info')) return;
    var entries = Array.from(doc.querySelectorAll('td.dataVar')).map(function (label) {
      var value = label.nextElementSibling;
      return value && value.classList.contains('dataVal') ? { label: text(label), value: value } : null;
    }).filter(Boolean);
    function find(label) { return entries.find(function (entry) { return key(entry.label) === key(label); }); }
    function value(label) { var entry = find(label); return entry ? text(entry.value) : '\u2014'; }
    if (!find('Program Version') || !find('Program Start Time') || !find('Nagios PID')) return;
    var links = Array.from(doc.querySelectorAll('table.command a[href]'));
    var notices = Array.from(doc.querySelectorAll('table.command .infoMessage, .errorMessage, .errorDescription'));
    var root = el(doc, 'main'); root.id = 'modern-process-info';
    var header = el(doc, 'header', 'pr-header');
    var identity = el(doc, 'div'); identity.append(el(doc, 'div', 'pr-eyebrow', 'SYSTEM / MONITORING ENGINE'), el(doc, 'h1', '', 'Process Information'), el(doc, 'p', 'pr-lead', 'Nagios Core process details and program-wide monitoring controls.'));
    header.append(identity, el(doc, 'span', 'pr-scope', 'Program-wide')); root.appendChild(header);
    var noticesPanel = null;
    if (notices.length) {
      noticesPanel = el(doc, 'section', 'pr-notices'); noticesPanel.setAttribute('aria-label', 'Nagios process notices');
      notices.forEach(function (notice) { noticesPanel.appendChild(notice.cloneNode(true)); }); root.appendChild(noticesPanel);
    }
    var kpis = el(doc, 'div', 'pr-kpis');
    [['Program Version', 'Nagios Core version', 'version'], ['Nagios PID', 'Process ID', 'process'], ['Total Running Time', 'Total running time', 'clock'], ['Program Start Time', 'Program start', 'calendar']].forEach(function (definition) {
      var card = el(doc, 'section', 'pr-panel pr-kpi'); card.appendChild(icon(doc, definition[2]));
      var content = el(doc, 'div'); content.append(el(doc, 'span', 'pr-kpi-label', definition[1]), el(doc, 'strong', '', value(definition[0])));
      if (definition[0] === 'Program Start Time') card.classList.add('pr-kpi-date');
      card.appendChild(content); kpis.appendChild(card);
    }); root.appendChild(kpis);
    var columns = el(doc, 'div', 'pr-columns'); var main = el(doc, 'div', 'pr-main');
    var controls = panel(doc, 'Monitoring controls'); controls.appendChild(el(doc, 'p', 'pr-note', 'Current program-wide settings reported by Nagios.'));
    var grid = el(doc, 'div', 'pr-control-grid');
    features.forEach(function (definition) {
      var entry = find(definition[0]); if (!entry) return;
      var state = /^yes$/i.test(text(entry.value)) ? 'enabled' : /^no$/i.test(text(entry.value)) ? 'disabled' : 'unknown';
      var row = el(doc, 'div', 'pr-control'); row.dataset.state = state; row.dataset.sourceLabel = entry.label;
      row.appendChild(icon(doc, definition[2]));
      var label = el(doc, 'span', 'pr-control-label', definition[1]); label.title = entry.label;
      var status = el(doc, 'span', 'pr-control-state', text(entry.value));
      row.append(label, status); grid.appendChild(row);
    });
    if (grid.childElementCount) { controls.appendChild(grid); main.appendChild(controls); }
    var details = panel(doc, 'Process details'); var list = el(doc, 'dl', 'pr-details');
    entries.filter(function (entry) { return !features.some(function (definition) { return key(entry.label) === key(definition[0]); }); }).forEach(function (entry) {
      var row = el(doc, 'div', 'pr-detail-row'); var content = el(doc, 'dd');
      Array.from(entry.value.childNodes).forEach(function (child) { content.appendChild(child.cloneNode(true)); });
      row.append(el(doc, 'dt', '', entry.label.replace(/:\s*$/, '')), content); list.appendChild(row);
    }); details.appendChild(list); main.appendChild(details);
    var actions = panel(doc, 'Process actions');
    actions.appendChild(el(doc, 'p', 'pr-note', 'Review and confirm each operation in the Nagios command dialog.'));
    var groups = [
      { title: 'Notifications', test: /notifications/i, icon: 'bell' },
      { title: 'Host & service checks', test: /(?:executing|accepting).*checks/i, icon: 'activity' },
      { title: 'Automation & processing', test: /event handlers|obsessing|flap detection|performance data/i, icon: 'controls' },
      { title: 'Process management', test: /shutdown|restart/i, icon: 'power' },
      { title: 'Other commands', test: /./, icon: 'controls' }
    ];
    var remaining = links.slice();
    groups.forEach(function (group) {
      var matched = remaining.filter(function (link) { return group.test.test(text(link)); });
      if (!matched.length) return;
      var section = el(doc, 'div', 'pr-action-group'); section.appendChild(el(doc, 'h3', '', group.title));
      matched.forEach(function (source) {
        var link = source.cloneNode(false); link.className = 'pr-action';
        if (/shutdown|restart/i.test(text(source))) link.classList.add('pr-process-action');
        link.append(icon(doc, /restart/i.test(text(source)) ? 'refresh' : group.icon), el(doc, 'span', '', text(source)), icon(doc, 'arrow'));
        section.appendChild(link);
      });
      remaining = remaining.filter(function (link) { return matched.indexOf(link) === -1; }); actions.appendChild(section);
    });
    if (!links.length) actions.appendChild(el(doc, 'p', 'pr-empty', 'No process commands are available in this report.'));
    columns.append(main, actions); root.appendChild(columns);
    var info = doc.querySelector('table.infoBox');
    if (info) {
      var metadata = el(doc, 'details', 'pr-panel pr-metadata'); metadata.appendChild(el(doc, 'summary', '', 'Monitoring details'));
      var copy = info.cloneNode(true); copy.classList.add('pr-native-info'); metadata.appendChild(copy); root.appendChild(metadata);
      var snapshot = info.cloneNode(true); snapshot.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
      var updated = /Last Updated:\s*([^\n]+)/i.exec(snapshot.textContent);
      if (updated) header.appendChild(el(doc, 'div', 'pr-updated', 'Updated ' + updated[1].trim()));
    }
    Array.from(doc.body.children).forEach(function (child) { if (!['SCRIPT', 'STYLE', 'LINK'].includes(child.tagName)) child.classList.add('pr-native-hidden'); });
    doc.body.classList.add('modern-process-info'); doc.body.appendChild(root);
  }
  window.enhanceNagiosProcessInfo = function (frame) {
    try {
      var doc = frame && frame.contentDocument;
      if (!doc || !doc.body || !doc.body.classList.contains('extinfo')) return;
      var url = new URL(doc.location.href);
      if (!/\/extinfo\.cgi$/.test(url.pathname) || (url.searchParams.has('type') && url.searchParams.get('type') !== '0') || doc.getElementById('modern-process-info') || pending.has(doc)) return;
      var style = doc.getElementById('modern-process-css');
      if (style && style.sheet) { render(doc); return; }
      pending.add(doc); style = el(doc, 'link'); style.id = 'modern-process-css'; style.rel = 'stylesheet'; style.href = stylesheet;
      style.onload = function () { pending.delete(doc); try { render(doc); } catch (error) { /* Native page stays available. */ } };
      style.onerror = function () { pending.delete(doc); style.remove(); }; doc.head.appendChild(style);
    } catch (error) { /* Preserve unrelated frames and native diagnostics. */ }
  };
})();

(function () {
  'use strict';

  var assetUrl = new URL('host-detail.css', document.currentScript.src);
  assetUrl.search = document.currentScript.src.split('?')[1] || '';
  var pending = new WeakSet();
  var icons = {
    pulse: '<path d="M2 12h4l3-8 5 16 3-8h5"/>',
    layers: '<path d="m12 3 10 5-10 5L2 8Z"/><path d="m2 12 10 5 10-5M2 16l10 5 10-5"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    calendar: '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 11h18"/>',
    bell: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M9 21h6"/>',
    check: '<path d="m5 12 4 4L19 6"/>',
    arrow: '<path d="m9 6 6 6-6 6"/>',
    message: '<path d="M21 13a4 4 0 0 1-4 4H9l-5 4v-4a3 3 0 0 1-2-3V6a4 4 0 0 1 4-4h11a4 4 0 0 1 4 4Z"/>',
    settings: '<path d="M4 6h16M4 12h16M4 18h16"/><circle cx="8" cy="6" r="2"/><circle cx="16" cy="12" r="2"/><circle cx="10" cy="18" r="2"/>'
  };

  function render(doc, current) {
    if (doc.getElementById('modern-host-detail')) return;
    var isService = current.searchParams.get('type') === '2';
    var objectType = isService ? 'Service' : 'Host';
    var serviceName = isService ? current.searchParams.get('service') : '';
    var statePanel = doc.querySelector('.stateInfoPanel');
    var commandPanel = doc.querySelector('.commandPanel');
    var info = doc.querySelector('table.infoBox');
    var header = info && info.closest('body > table');
    var identity = header && header.querySelector(':scope > tbody > tr > td:nth-child(2)');
    var entries = statePanel && Array.from(statePanel.querySelectorAll('td.dataVar')).map(function (label) {
      return { label: label.textContent.replace(/\s+/g, ' ').trim().replace(/:$/, ''), value: label.nextElementSibling };
    }).filter(function (row) { return row.value && row.value.matches('td.dataVal'); });
    // Unknown, pending and denied CGI documents keep their complete native view.
    if (!identity || !commandPanel || !entries || !entries.length) return;
    var nativeState = statePanel.querySelector(isService
      ? '.serviceOK, .serviceWARNING, .serviceCRITICAL, .serviceUNKNOWN'
      : '.hostUP, .hostDOWN, .hostUNREACHABLE');
    if (!nativeState) return;

    function el(tag, name, text) {
      var node = doc.createElement(tag);
      if (name) node.className = name;
      if (text != null) node.textContent = text;
      return node;
    }
    function icon(name) {
      var node = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
      node.setAttribute('viewBox', '0 0 24 24');
      node.setAttribute('aria-hidden', 'true');
      node.innerHTML = icons[name] || icons.settings;
      return node;
    }
    function text(node) { return node ? node.textContent.replace(/\s+/g, ' ').trim() : ''; }
    function copyContents(source, target) {
      Array.from(source.childNodes).forEach(function (node) { target.appendChild(node.cloneNode(true)); });
      target.querySelectorAll('.host-copy-button, .host-open-button').forEach(function (button) { button.remove(); });
      return target;
    }
    function field(label) { return entries.find(function (row) { return row.label.toLowerCase() === label.toLowerCase(); }); }
    function value(label) { var row = field(label); return row ? text(row.value) : ''; }
    function panel(title, className) {
      var node = el('section', 'hd-panel ' + (className || ''));
      node.appendChild(el('h2', '', title));
      return node;
    }
    function commandId(link) {
      try { return new URL(link.href, doc.baseURI).searchParams.get('cmd_typ'); }
      catch (error) { return null; }
    }
    function commandLink(source, label, name, className) {
      var link = source.cloneNode(true);
      link.className = 'hd-action ' + (className || '');
      link.replaceChildren(icon(name), el('span', '', label || text(source)), icon('arrow'));
      return link;
    }

    var app = el('main', 'hd-page');
    app.id = 'modern-host-detail';
    app.dataset.kind = isService ? 'service' : 'host';
    app.dataset.state = text(nativeState).toLowerCase();
    var hostname = current.searchParams.get('host');
    var breadcrumbs = el('div', 'hd-breadcrumbs');
    breadcrumbs.append(el('span', '', 'Monitoring'), el('span', '', '/'), el('span', '', isService ? 'Services' : 'Hosts'), el('span', '', '/'), el('strong', '', isService ? serviceName : hostname));
    app.appendChild(breadcrumbs);

    var hero = el('section', 'hd-panel hd-hero');
    var heroTop = el('div', 'hd-hero-top');
    var logo = identity.querySelector('img');
    if (logo || isService) {
      var logoBox = el('div', 'hd-logo');
      logoBox.appendChild(logo ? logo.cloneNode(true) : icon('layers'));
      heroTop.appendChild(logoBox);
    }
    var identityBlock = el('div', 'hd-identity');
    var heading = el('div', 'hd-heading');
    var name = el('h1', '', isService ? serviceName : hostname);
    if (window.addNagiosCopyControl) window.addNagiosCopyControl(doc, name, isService ? serviceName : hostname, isService ? 'Copy service name' : 'Copy host name');
    heading.append(name, el('span', 'hd-state', text(nativeState)));
    identityBlock.appendChild(heading);
    var alias = identity.querySelector(':scope > .dataTitle');
    if (!isService && alias && text(alias) !== hostname) identityBlock.appendChild(el('div', 'hd-alias', text(alias)));
    var meta = el('div', 'hd-host-meta');
    if (isService) {
      var parentHost = identity.querySelector('a[href*="extinfo.cgi"][href*="type=1"]')
        || header.querySelector('table.linkBox a[href*="extinfo.cgi"][href*="type=1"]');
      var hostField = el('span', 'hd-parent-host');
      hostField.appendChild(el('span', '', 'On host'));
      if (parentHost) {
        var hostLink = parentHost.cloneNode(true);
        hostLink.className = 'hd-parent-link';
        hostLink.textContent = hostname;
        hostField.appendChild(hostLink);
      } else {
        hostField.appendChild(el('strong', '', hostname));
      }
      if (window.addNagiosCopyControl) window.addNagiosCopyControl(doc, hostField, hostname, 'Copy host name');
      meta.appendChild(hostField);
    }
    var address = Array.from(identity.children).filter(function (node) { return node.matches('.data'); }).pop();
    if (address) {
      var addressNode = el('span', 'hd-address', text(address));
      if (window.addNagiosCopyControl) window.addNagiosCopyControl(doc, addressNode, text(address), 'Copy host address');
      if (!isService && window.addNagiosHostOpenControl) window.addNagiosHostOpenControl(doc, addressNode, text(address));
      meta.appendChild(addressNode);
    }
    identity.querySelectorAll(isService ? 'a[href*="servicegroup="]' : 'a[href*="hostgroup="]').forEach(function (source) {
      var group = source.cloneNode(true);
      group.className = 'hd-group';
      meta.appendChild(group);
    });
    if (isService && !identity.querySelector('a[href*="servicegroup="]')) {
      var membershipLabel = Array.from(identity.children).find(function (node) { return node.matches('.data') && text(node) === 'Member of'; });
      if (membershipLabel && membershipLabel.nextElementSibling) meta.appendChild(el('span', 'hd-duration', text(membershipLabel.nextElementSibling)));
    }
    var hostState = field(isService ? 'Current Status' : 'Host Status');
    if (hostState) {
      var duration = text(hostState.value).replace(text(nativeState), '').trim();
      if (duration) meta.appendChild(el('span', 'hd-duration', duration));
    }
    identityBlock.appendChild(meta);
    heroTop.appendChild(identityBlock);
    var commands = Array.from(commandPanel.querySelectorAll('a[href]')).filter(function (link) {
      return !new URL(link.href, doc.baseURI).pathname.endsWith('/statusmap.cgi');
    });
    var recheck = commands.find(function (link) { return commandId(link) === (isService ? '7' : '96'); });
    if (recheck) heroTop.appendChild(commandLink(recheck, isService ? 'Re-check service' : 'Re-check host', 'pulse', 'hd-primary hd-hero-action'));
    hero.appendChild(heroTop);
    var output = field('Status Information');
    if (output) {
      var outputBox = el('div', 'hd-output');
      outputBox.append(icon(['up', 'ok'].includes(app.dataset.state) ? 'check' : 'pulse'), copyContents(output.value, el('div')));
      hero.appendChild(outputBox);
    }
    app.appendChild(hero);

    var metrics = el('div', 'hd-metrics');
    var performance = value('Performance Data');
    var rta = performance.match(/(?:^|\s)rta=([\d.,]+)(ms|us|s)\b/i);
    var loss = performance.match(/(?:^|\s)pl=([\d.,]+)%/i);
    function metric(label, metricValue, name, isTime, hint) {
      var card = el('section', 'hd-panel hd-metric');
      var content = el('div');
      content.appendChild(el('span', 'hd-metric-label', label));
      var clock = isTime && metricValue.match(/^(.*?)\s+(\d{1,2}:\d{2}:\d{2})$/);
      var primary = el('strong', '', clock ? clock[2] : (metricValue || '—'));
      primary.title = metricValue;
      content.appendChild(primary);
      if (clock) content.appendChild(el('small', '', clock[1]));
      if (hint) content.appendChild(el('small', '', hint));
      card.append(icon(name), content);
      metrics.appendChild(card);
    }
    var roundTrip = rta && Number(rta[1].replace(',', '.'));
    var roundTripLabel = rta && (roundTrip >= 0.01 ? Number(roundTrip.toFixed(2)) : Number(roundTrip.toPrecision(3))) + ' ' + (rta ? rta[2] : '');
    if (isService) {
      var attempt = value('Current Attempt').match(/^(\d+\s*\/\s*\d+)\s*(.*)$/);
      metric('Check type', value('Check Type'), 'pulse');
      metric('Current attempt', attempt ? attempt[1] : value('Current Attempt'), 'layers', false, attempt ? attempt[2] : '');
    } else {
      metric(rta ? 'Round-trip time' : 'Check type', rta ? roundTripLabel : value('Check Type'), 'pulse');
      metric(loss ? 'Packet loss' : 'Current attempt', loss ? loss[1] + '%' : value('Current Attempt'), 'layers');
    }
    metric('Last check', value('Last Check Time'), 'clock', true);
    metric('Next check', value(isService ? 'Next Scheduled Check' : 'Next Scheduled Active Check'), 'calendar', true);
    app.appendChild(metrics);

    var nav = el('nav', 'hd-nav');
    nav.setAttribute('aria-label', objectType + ' views');
    var overview = el('a', 'is-active', 'Overview');
    overview.href = isService ? '#service-overview' : '#host-overview';
    overview.setAttribute('aria-current', 'page');
    nav.appendChild(overview);
    var navLabels = { 'status.cgi': 'Services', 'history.cgi': 'History', 'trends.cgi': 'Trends', 'histogram.cgi': 'Histogram', 'avail.cgi': 'Availability', 'notifications.cgi': 'Notifications' };
    if (isService) navLabels['extinfo.cgi'] = 'Host information';
    header.querySelectorAll('table.linkBox a[href]').forEach(function (source) {
      var path = new URL(source.href, doc.baseURI).pathname.split('/').pop();
      var link = source.cloneNode(true);
      link.textContent = navLabels[path] || text(source);
      nav.appendChild(link);
    });
    app.appendChild(nav);

    var columns = el('div', 'hd-columns');
    columns.id = isService ? 'service-overview' : 'host-overview';
    var left = el('div', 'hd-main');
    var right = el('aside', 'hd-aside');
    var diagnostics = panel(objectType + ' diagnostics', 'hd-diagnostics');
    var controls = panel('Monitoring controls', 'hd-controls');
    var controlGrid = el('div', 'hd-control-grid');
    var list = el('dl', 'hd-diagnostic-list');
    var controlLabels = ['Active Checks', 'Passive Checks', 'Notifications', 'Event Handler', 'Flap Detection', 'Obsessing'];
    // Keep every native diagnostic row, including optional version-specific fields.
    entries.forEach(function (row) {
      if (['Host Status', 'Current Status', 'Status Information', 'Performance Data'].includes(row.label)) return;
      if (controlLabels.includes(row.label)) return;
      var item = el('div', 'hd-diagnostic-row');
      item.append(el('dt', '', row.label), copyContents(row.value, el('dd')));
      list.appendChild(item);
    });
    diagnostics.appendChild(list);
    statePanel.querySelectorAll('.infoMessage, .errorMessage, .warningMessage').forEach(function (message) {
      diagnostics.appendChild(message.cloneNode(true));
    });
    if (performance) {
      var perf = el('div', 'hd-performance');
      var perfHeader = el('div', 'hd-performance-heading', 'Performance data');
      if (window.addNagiosCopyControl) window.addNagiosCopyControl(doc, perfHeader, performance, 'Copy performance data');
      perf.append(perfHeader, el('code', '', performance));
      diagnostics.appendChild(perf);
    }
    left.appendChild(diagnostics);
    controlLabels.forEach(function (label, index) {
      var row = field(label);
      if (!row) return;
      var tile = el('div', 'hd-control');
      tile.append(icon(['pulse', 'layers', 'bell', 'settings', 'pulse', 'settings'][index]), el('span', '', label), copyContents(row.value, el('span', 'hd-control-value')));
      controlGrid.appendChild(tile);
    });
    if (controlGrid.childElementCount) { controls.appendChild(controlGrid); left.appendChild(controls); }

    var actions = panel(objectType + ' actions', 'hd-actions');
    var featured = commands.find(function (link) { return commandId(link) === (isService ? '34' : '17'); });
    if (featured) {
      actions.appendChild(el('div', 'hd-eyebrow', isService ? 'PROBLEM ACTION' : 'SERVICE CHECKS'));
      actions.appendChild(commandLink(featured, isService ? null : 'Schedule a check of all services on this host', isService ? 'check' : 'layers', 'hd-featured'));
    }
    var buckets = [
      { title: 'Checks', icon: 'clock', links: [] },
      { title: 'Notifications', icon: 'bell', links: [] },
      { title: 'Maintenance', icon: 'calendar', links: [] },
      { title: 'Service actions', icon: 'layers', links: [], disclosure: true },
      { title: 'Advanced actions', icon: 'settings', links: [], disclosure: true }
    ];
    commands.forEach(function (link) {
      if (link === featured) return;
      var label = text(link).toLowerCase();
      var bucket = /all services/.test(label) ? 3
        : /re-schedule|submit passive/.test(label) ? 0
        : /send custom|delay.*notification/.test(label) ? 1
        : /downtime|acknowledg/.test(label) ? 2 : 4;
      buckets[bucket].links.push(link);
    });
    buckets.forEach(function (bucket) {
      if (!bucket.links.length) return;
      var group = el(bucket.disclosure ? 'details' : 'div', 'hd-action-group');
      group.appendChild(el(bucket.disclosure ? 'summary' : 'h3', '', bucket.title));
      bucket.links.forEach(function (link) { group.appendChild(commandLink(link, null, bucket.icon)); });
      actions.appendChild(group);
    });
    // Preserve native read-only / stopped-process messages instead of inventing actions.
    commandPanel.querySelectorAll('.infoMessage, .errorMessage').forEach(function (message) { actions.appendChild(message.cloneNode(true)); });
    right.appendChild(actions);
    var update = panel('Monitoring details', 'hd-update');
    var updateField = field('Last Update');
    if (updateField) update.appendChild(el('p', 'hd-updated', text(updateField.value)));
    update.appendChild(info.cloneNode(true));
    right.appendChild(update);

    // Notes, parent hosts, links to external tools and logo descriptions stay available.
    var metadata = el('details', 'hd-panel hd-metadata');
    metadata.appendChild(el('summary', '', objectType + ' metadata'));
    var identityExtra = copyContents(identity, el('div', 'hd-native-identity'));
    metadata.appendChild(identityExtra);
    var extra = header.querySelector(':scope > tbody > tr > td:nth-child(3)');
    if (extra) metadata.appendChild(copyContents(extra, el('div', 'hd-native-extra')));
    left.appendChild(metadata);
    columns.append(left, right);
    app.appendChild(columns);

    // Move the real comment contents at commit time, preserving forms and handlers.
    var nativeComments = doc.querySelector('.commentPanel');
    var comments = nativeComments ? panel('Comments', 'hd-comments') : null;
    if (comments) {
      var commentContent = el('div', 'hd-comment-content');
      comments.appendChild(commentContent);
      app.appendChild(comments);
    }

    // Only hide the two native panels we have represented. Other warnings stay visible.
    var stateRoot = statePanel;
    while (stateRoot.parentElement && stateRoot.parentElement !== doc.body) stateRoot = stateRoot.parentElement;
    if (stateRoot === header || stateRoot === doc.body) return;
    stateRoot.before(app);
    if (comments) {
      while (nativeComments.firstChild) commentContent.appendChild(nativeComments.firstChild);
      commentContent.querySelectorAll('.commentTitle').forEach(function (title) { title.hidden = true; });
      var commentHeading = el('div', 'hd-comment-heading');
      commentHeading.appendChild(comments.querySelector('h2'));
      var commentActions = el('div', 'hd-comment-actions');
      Array.from(commentContent.querySelectorAll('a[href]')).forEach(function (link) {
        if (!(isService ? ['3', '21'] : ['1', '20']).includes(commandId(link))) return;
        var oldTable = link.closest('table');
        link.classList.add('hd-comment-action');
        commentActions.appendChild(link);
        if (oldTable && !oldTable.querySelector('a, input, button, select, textarea')) oldTable.hidden = true;
      });
      commentHeading.appendChild(commentActions);
      comments.prepend(commentHeading);
      var commentTable = commentContent.querySelector('table.comment');
      if (commentTable && /This (host|service) has no comments associated with it/i.test(commentTable.textContent)) {
        commentTable.hidden = true;
        var empty = el('div', 'hd-empty-comments');
        empty.append(icon('message'), el('p', '', isService ? 'No comments for this service' : 'No comments for this host'));
        commentContent.appendChild(empty);
      }
    }
    header.classList.add('hd-native-hidden');
    stateRoot.classList.add('hd-native-hidden');
    doc.body.classList.add('modern-host-detail');
    var legacyScale = doc.getElementById('__rscale');
    if (legacyScale) legacyScale.remove();
  }

  window.enhanceNagiosHostDetail = function (frame) {
    try {
      var doc = frame && frame.contentDocument;
      var current = new URL(frame.contentWindow.location.href);
      if (!doc || !doc.body || !doc.body.classList.contains('extinfo') ||
          !current.pathname.endsWith('/extinfo.cgi') || !['1', '2'].includes(current.searchParams.get('type')) ||
          (current.searchParams.get('type') === '2' && !current.searchParams.get('service')) ||
          !current.searchParams.get('host') || doc.getElementById('modern-host-detail')) return;
      var style = doc.getElementById('modern-host-detail-css');
      if (style && style.sheet) { render(doc, current); return; }
      if (pending.has(doc)) return;
      pending.add(doc);
      style = doc.createElement('link');
      style.id = 'modern-host-detail-css';
      style.rel = 'stylesheet';
      style.href = assetUrl.href;
      style.onload = function () {
        pending.delete(doc);
        try { render(doc, current); } catch (error) { /* Native page remains the fallback. */ }
      };
      style.onerror = function () { pending.delete(doc); style.remove(); };
      doc.head.appendChild(style);
    } catch (error) { /* Leave unrelated and cross-origin frames untouched. */ }
  };
})();

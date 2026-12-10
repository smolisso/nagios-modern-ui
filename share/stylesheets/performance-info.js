(function () {
  'use strict';
  var script = document.currentScript;
  var stylesheet = new URL('performance-info.css' + new URL(script.src).search, script.src).href;
  var pending = new WeakSet();
  var paths = {
    service: 'M4 4h16v6H4zM4 14h16v6H4zM7 7h.01M7 17h.01',
    host: 'M3 4h18v13H3zM8 21h8M12 17v4',
    clock: 'M12 8v4l3 2M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0',
    activity: 'M2 12h4l3-8 6 16 3-8h4',
    buffer: 'M4 4h16v16H4zM4 10h16M9 10v10M15 10v10'
  };
  function el(doc, tag, name, text) {
    var result = doc.createElement(tag); if (name) result.className = name;
    if (text != null) result.textContent = text;
    return result;
  }
  function icon(doc, name) {
    var svg = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('aria-hidden', 'true'); svg.setAttribute('focusable', 'false');
    var path = doc.createElementNS(svg.namespaceURI, 'path'); path.setAttribute('d', paths[name]); svg.appendChild(path); return svg;
  }
  function text(cell) { return cell ? cell.textContent.replace(/\s+/g, ' ').trim() : ''; }
  function number(value) {
    var match = /^\s*([+-]?\d+(?:[.,]\d+)?)/.exec(value);
    return match ? Number(match[1].replace(',', '.')) : null;
  }
  function rows(table) {
    return Array.from(table.rows).filter(function (row) { return row.cells.length && !row.querySelector('th'); });
  }
  function metric(table, label) {
    return rows(table).find(function (row) { return text(row.cells[0]).toLowerCase().startsWith(label.toLowerCase()); });
  }
  function cloneTable(doc, source, caption) {
    var wrap = el(doc, 'div', 'pi-table-scroll');
    wrap.setAttribute('role', 'region'); wrap.setAttribute('aria-label', caption); wrap.tabIndex = 0;
    var table = source.cloneNode(true); table.classList.add('pi-table');
    var accessibleCaption = el(doc, 'caption', 'pi-sr-only', caption); table.prepend(accessibleCaption);
    // Native tr.data is styled as a command card by extinfo.css. Remove that
    // legacy hook so headers participate in the same column grid as values.
    Array.from(table.rows).forEach(function (row) {
      if (row.querySelector('th')) { row.classList.remove('data'); row.classList.add('pi-table-heading'); }
    });
    table.querySelectorAll('th').forEach(function (th) { th.scope = 'col'; });
    wrap.appendChild(table); return wrap;
  }
  function section(doc, id, title, note) {
    var node = el(doc, 'section', 'pi-section'); node.id = id;
    var heading = el(doc, 'div', 'pi-section-heading'); heading.appendChild(el(doc, 'h2', '', title));
    if (note) heading.appendChild(el(doc, 'p', '', note)); node.appendChild(heading); return node;
  }
  function readGroups(doc) {
    var definitions = [
      ['active-services', /^Services Actively Checked:$/, 'Services', 'service', 'Active'],
      ['active-hosts', /^Hosts Actively Checked:$/, 'Hosts', 'host', 'Active'],
      ['passive-services', /^Services Passively Checked:$/, 'Services', 'service', 'Passive'],
      ['passive-hosts', /^Hosts Passively Checked:$/, 'Hosts', 'host', 'Passive'],
      ['statistics', /^Check Statistics:$/], ['buffers', /^Buffer Usage:$/]
    ];
    return definitions.map(function (definition) {
      var heading = Array.from(doc.querySelectorAll('.perfTypeTitle')).find(function (node) { return definition[1].test(text(node)); });
      var row = heading && heading.closest('tr');
      var tables = row && Array.from(row.querySelectorAll('table')).filter(function (table) {
        return !table.querySelector('table') && table.querySelector('th');
      });
      return { key: definition[0], title: definition[2], icon: definition[3], mode: definition[4], tables: tables || [] };
    });
  }
  function render(doc) {
    if (doc.getElementById('modern-performance-info')) return;
    var groups = readGroups(doc);
    // Authorization/error pages and unknown CGI variants stay fully native.
    if (groups.some(function (group, i) { return group.tables.length < (i < 4 ? 2 : 1); })) return;
    var root = el(doc, 'main'); root.id = 'modern-performance-info';
    var header = el(doc, 'header', 'pi-header');
    var identity = el(doc, 'div'); identity.append(el(doc, 'div', 'pi-eyebrow', 'SYSTEM / MONITORING ENGINE'), el(doc, 'h1', '', 'Performance Information'), el(doc, 'p', 'pi-lead', 'Check execution, scheduling latency and engine activity.'));
    var badge = el(doc, 'span', 'pi-scope', 'Program-wide'); header.append(identity, badge); root.appendChild(header);
    var kpis = el(doc, 'div', 'pi-kpis');
    [groups[0], groups[1]].forEach(function (group) {
      [['Check Execution Time', 'execution time', 'activity'], ['Check Latency', 'latency', 'clock']].forEach(function (definition) {
        var row = metric(group.tables[1], definition[0]);
        var card = el(doc, 'section', 'pi-panel pi-kpi'); card.appendChild(icon(doc, definition[2]));
        var content = el(doc, 'div'); content.appendChild(el(doc, 'span', 'pi-kpi-label', group.title + ' \u00b7 avg. ' + definition[1]));
        var valid = row && row.cells.length >= 4;
        content.appendChild(el(doc, 'strong', '', valid ? text(row.cells[3]) : '\u2014'));
        content.appendChild(el(doc, 'small', '', valid ? 'Min ' + text(row.cells[1]) + ' \u00b7 Max ' + text(row.cells[2]) : 'No metric reported'));
        card.appendChild(content); kpis.appendChild(card);
      });
    });
    root.appendChild(kpis);
    var nav = el(doc, 'nav', 'pi-nav'); nav.setAttribute('aria-label', 'Performance sections');
    [['pi-active', 'Active checks'], ['pi-passive', 'Passive checks'], ['pi-engine', 'Engine activity']].forEach(function (item) {
      var a = el(doc, 'a', '', item[1]); a.href = '#' + item[0]; nav.appendChild(a);
    }); root.appendChild(nav);
    function checkCard(group) {
      var card = el(doc, 'article', 'pi-panel pi-check-card');
      var heading = el(doc, 'div', 'pi-card-heading'); var name = el(doc, 'div', 'pi-card-name'); name.append(icon(doc, group.icon), el(doc, 'h3', '', group.title));
      heading.append(name, el(doc, 'span', 'pi-mode', group.mode)); card.appendChild(heading);
      card.appendChild(el(doc, 'p', 'pi-card-note', 'Objects checked within each time window'));
      var coverage = el(doc, 'div', 'pi-coverage');
      rows(group.tables[0]).forEach(function (row) {
        if (row.cells.length < 2) return;
        var line = el(doc, 'div', 'pi-coverage-row');
        var label = el(doc, 'div', 'pi-coverage-label'); label.append(el(doc, 'span', '', text(row.cells[0])), el(doc, 'strong', '', text(row.cells[1]))); line.appendChild(label);
        var match = /\(([+-]?[\d.,]+)%\)/.exec(text(row.cells[1]));
        if (match) {
          var percent = Number(match[1].replace(',', '.'));
          if (Number.isFinite(percent)) {
            var track = el(doc, 'div', 'pi-bar'); track.setAttribute('aria-hidden', 'true');
            var fill = el(doc, 'span'); fill.style.width = Math.max(0, Math.min(100, percent)) + '%'; track.appendChild(fill); line.appendChild(track);
          }
        }
        coverage.appendChild(line);
      }); card.appendChild(coverage);
      card.appendChild(el(doc, 'h4', '', 'Check metrics'));
      card.appendChild(cloneTable(doc, group.tables[1], group.mode + ' ' + group.title.toLowerCase() + ' check metrics'));
      return card;
    }
    [['pi-active', 'Active checks', [groups[0], groups[1]]], ['pi-passive', 'Passive checks', [groups[2], groups[3]]]].forEach(function (definition) {
      var block = section(doc, definition[0], definition[1], 'Cumulative windows \u00b7 percentages are reported by Nagios.');
      var grid = el(doc, 'div', 'pi-check-grid'); definition[2].forEach(function (group) { grid.appendChild(checkCard(group)); }); block.appendChild(grid); root.appendChild(block);
    });
    var engine = section(doc, 'pi-engine', 'Engine activity', 'Check counts and external command buffer usage.');
    var engineGrid = el(doc, 'div', 'pi-engine-grid');
    var stats = el(doc, 'article', 'pi-panel'); stats.append(el(doc, 'h3', '', 'Check statistics'), el(doc, 'p', 'pi-card-note', 'Executed checks across the last 1, 5 and 15 minutes.'), cloneTable(doc, groups[4].tables[0], 'Check statistics'));
    var buffers = el(doc, 'article', 'pi-panel pi-buffer'); var bufferHeading = el(doc, 'div', 'pi-card-name'); bufferHeading.append(icon(doc, 'buffer'), el(doc, 'h3', '', 'Buffer usage')); buffers.appendChild(bufferHeading);
    var bufferRows = rows(groups[5].tables[0]);
    var external = bufferRows.find(function (row) { return /External Commands/i.test(text(row.cells[0])); });
    if (external && external.cells.length >= 4) {
      var inUse = number(text(external.cells[1])), peak = number(text(external.cells[2])), capacity = number(text(external.cells[3]));
      buffers.appendChild(el(doc, 'p', 'pi-card-note', 'External command slots'));
      var amount = el(doc, 'div', 'pi-buffer-amount'); amount.append(el(doc, 'strong', '', text(external.cells[1])), el(doc, 'span', '', '/ ' + text(external.cells[3]) + ' available')); buffers.appendChild(amount);
      if (inUse !== null && capacity !== null && capacity > 0) {
        var meter = el(doc, 'div', 'pi-buffer-meter'); meter.setAttribute('aria-hidden', 'true');
        var current = el(doc, 'span', 'pi-buffer-current'); current.style.width = Math.max(0, Math.min(100, inUse / capacity * 100)) + '%'; meter.appendChild(current);
        if (peak !== null) { var marker = el(doc, 'span', 'pi-buffer-peak'); marker.style.left = Math.max(0, Math.min(100, peak / capacity * 100)) + '%'; meter.appendChild(marker); }
        buffers.appendChild(meter); buffers.appendChild(el(doc, 'p', 'pi-card-note', 'Marker: highest recorded use'));
      }
    }
    buffers.appendChild(cloneTable(doc, groups[5].tables[0], 'Buffer capacity and usage'));
    engineGrid.append(stats, buffers); engine.appendChild(engineGrid); root.appendChild(engine);
    var info = doc.querySelector('table.infoBox');
    if (info) {
      var details = el(doc, 'details', 'pi-panel pi-metadata'); details.appendChild(el(doc, 'summary', '', 'Monitoring details'));
      var metadata = info.cloneNode(true); metadata.classList.add('pi-native-info'); details.appendChild(metadata); root.appendChild(details);
      var snapshot = info.cloneNode(true); snapshot.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
      var updated = /Last Updated:\s*([^\n]+)/i.exec(snapshot.textContent);
      if (updated) header.appendChild(el(doc, 'div', 'pi-updated', 'Updated ' + updated[1].trim()));
    }
    // Hide the native report only after the replacement is complete.
    Array.from(doc.body.children).forEach(function (child) {
      if (!['SCRIPT', 'STYLE', 'LINK'].includes(child.tagName)) child.classList.add('pi-native-hidden');
    });
    doc.body.classList.add('modern-performance-info'); doc.body.appendChild(root);
  }
  window.enhanceNagiosPerformanceInfo = function (frame) {
    try {
      var doc = frame && frame.contentDocument;
      if (!doc || !doc.body || !doc.body.classList.contains('extinfo')) return;
      var url = new URL(doc.location.href);
      if (!/\/extinfo\.cgi$/.test(url.pathname) || url.searchParams.get('type') !== '4' || doc.getElementById('modern-performance-info') || pending.has(doc)) return;
      var style = doc.getElementById('modern-performance-css');
      if (style && style.sheet) { render(doc); return; }
      pending.add(doc); style = el(doc, 'link'); style.id = 'modern-performance-css'; style.rel = 'stylesheet'; style.href = stylesheet;
      style.onload = function () { pending.delete(doc); try { render(doc); } catch (error) { /* Native report stays visible. */ } };
      style.onerror = function () { pending.delete(doc); style.remove(); }; doc.head.appendChild(style);
    } catch (error) { /* Unknown or unavailable frames retain the native report. */ }
  };
})();

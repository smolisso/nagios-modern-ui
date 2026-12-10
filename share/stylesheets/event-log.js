(function () {
  'use strict';
  var script = document.currentScript;
  var stylesheet = new URL('event-log.css' + new URL(script.src).search, script.src).href;
  var endpoint = new URL('../modern_ui_logs.php', script.src);
  var pending = new WeakSet();
  var kinds = { alerts: 'Alerts', notifications: 'Notifications', downtime: 'Downtime', commands: 'Commands', handlers: 'Event handlers', passive: 'Passive checks', states: 'State snapshots', flapping: 'Flapping', system: 'System', other: 'Other' };
  function el(doc, tag, name, text) {
    var result = doc.createElement(tag); if (name) result.className = name;
    if (text != null) result.textContent = text; return result;
  }
  async function api(params, signal) {
    var url = new URL(endpoint); Object.keys(params).forEach(function (key) { if (params[key] !== '') url.searchParams.set(key, params[key]); });
    var response = await fetch(url.href, { credentials: 'same-origin', cache: 'no-store', signal: signal, headers: { Accept: 'application/json' } });
    var data; try { data = await response.json(); } catch (error) { throw new Error('Log search is unavailable or requires sign-in.'); }
    if (!response.ok || !data.success) throw new Error(data.error || 'Log search is unavailable.'); return data;
  }
  function render(doc) {
    if (doc.getElementById('modern-event-log')) return;
    if (!doc.querySelector('.logEntries') && doc.querySelector('.errorMessage')) return;
    var view = doc.defaultView;
    var systemAccess = doc.body.dataset.logSystem !== 'false';
    var mode = 'events', analyticsController = null, analyticsGeneration = 0, analyticsData = null, analyticsBusy = false, analyticsCursor = '', analyticsQuery = null, analyticsLines = 0, analyticsComplete = false;
    var settings = window.NagiosModernUITime ? window.NagiosModernUITime.resolve() : { timeZone: Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC', language: navigator.language };
    var zone = settings.timeZone;
    var cgiBase = doc.body.dataset.cgiBaseUrl ? new URL(doc.body.dataset.cgiBaseUrl, doc.location.href) : new URL('./', doc.location.href);
    var wallFormatter = new Intl.DateTimeFormat('en-CA', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
    function parts(timestamp) { var result = {}; wallFormatter.formatToParts(new Date(timestamp * 1000)).forEach(function (p) { result[p.type] = p.value; }); return result; }
    function wall(timestamp) { var p = parts(timestamp); return p.year + '-' + p.month + '-' + p.day + 'T' + p.hour + ':' + p.minute; }
    function epoch(value) {
      var match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/.exec(value);
      if (!match) throw new Error('Enter both start and end date/time.');
      var target = Date.UTC(+match[1], +match[2] - 1, +match[3], +match[4], +match[5]); var guess = target;
      for (var i = 0; i < 4; i++) { var p = parts(guess / 1000); var shown = Date.UTC(+p.year, +p.month - 1, +p.day, +p.hour, +p.minute, +p.second); guess += target - shown; }
      if (wall(guess / 1000) !== value) throw new Error('This local date/time does not exist in ' + zone + '.');
      return Math.floor(guess / 1000);
    }
    var root = el(doc, 'main'); root.id = 'modern-event-log';
    var header = el(doc, 'header', 'lg-header'); var identity = el(doc, 'div');
    identity.append(el(doc, 'div', 'lg-eyebrow', 'MONITORING / LOGS & ALERTS'), el(doc, 'h1', '', 'Logs & Alerts'), el(doc, 'p', 'lg-lead', 'Find incidents, notifications and monitoring activity across current and archived logs.'));
    var nativeButton = el(doc, 'button', 'lg-native-button', 'Native log view'); nativeButton.type = 'button'; header.append(identity, nativeButton); root.appendChild(header);
    var tabs = el(doc, 'nav', 'lg-tabs'); tabs.setAttribute('aria-label', 'Log views');
    var eventsTab = el(doc, 'button', '', 'Events'); eventsTab.type = 'button';
    var analyticsTab = el(doc, 'button', '', 'Analytics'); analyticsTab.type = 'button'; tabs.append(eventsTab, analyticsTab);
    var localNavigation = el(doc, 'div', 'lg-history-navigation'); localNavigation.setAttribute('role','group'); localNavigation.setAttribute('aria-label','Navigation within Logs & Alerts');
    var historyBack = el(doc,'button','','← Back'), historyForward = el(doc,'button','','Forward →'); historyBack.type = historyForward.type = 'button';
    historyBack.title = 'Previous view within Logs & Alerts'; historyForward.title = 'Next view within Logs & Alerts'; historyBack.disabled = historyForward.disabled = true;
    localNavigation.append(historyBack,historyForward); tabs.appendChild(localNavigation); root.appendChild(tabs);
    var visits = [], visitIndex = -1;

    if (!systemAccess) { nativeButton.hidden = true; identity.querySelector('.lg-lead').textContent = 'Alert history and analytics for the hosts and services you are authorized to view.'; }

    var form = el(doc, 'form', 'lg-panel lg-filters'); var fields = {};
    function field(name, label, type, placeholder) {
      var wrapper = el(doc, 'label', 'lg-field lg-field-' + name); wrapper.appendChild(el(doc, 'span', '', label));
      var input = el(doc, 'input'); input.type = type; input.name = name; input.id = 'lg-' + name;
      if (placeholder) input.placeholder = placeholder; wrapper.appendChild(input); fields[name] = input; return wrapper;
    }
    var primary = el(doc, 'div', 'lg-primary-fields');
    primary.append(field('from', 'From', 'datetime-local'), field('to', 'To', 'datetime-local'), field('host', 'Host', 'text', 'All hosts'), field('service', 'Service', 'text', 'All services'));
    fields.from.required = fields.to.required = true;
    fields.host.maxLength = fields.service.maxLength = 512;
    form.appendChild(primary);
    function suggestions(name, title) {
      var input = fields[name], choices = [], matches = [], active = -1, requested = false;
      var wrapper = input.parentElement; wrapper.classList.add('lg-combobox');
      var list = el(doc, 'ul', 'lg-suggestions'); list.id = 'lg-' + name + '-suggestions'; list.hidden = true;
      list.setAttribute('role','listbox'); list.setAttribute('aria-label',title);
      var status = el(doc, 'span', 'lg-suggestion-status'); status.id = list.id + '-status'; status.setAttribute('role','status'); status.setAttribute('aria-live','polite');
      input.autocomplete = 'off'; input.spellcheck = false; input.setAttribute('role','combobox'); input.setAttribute('aria-autocomplete','list'); input.setAttribute('aria-expanded','false'); input.setAttribute('aria-controls',list.id); input.setAttribute('aria-describedby',status.id);
      wrapper.append(list,status);
      function close() { list.hidden = true; active = -1; requested = false; input.setAttribute('aria-expanded','false'); input.removeAttribute('aria-activedescendant'); status.textContent = ''; }
      function choose(value) { input.value = value; close(); if (name === 'host') { fields.service.value = ''; serviceSuggestions.set([]); options(); } submit(); }
      function show() {
        var query = input.value.trim().toLowerCase(); list.replaceChildren(); active = -1; input.removeAttribute('aria-activedescendant');
        var all = query ? choices.filter(function (value) { return value.toLowerCase().includes(query); }) : []; matches = all.slice(0,10);
        matches.forEach(function (value,index) { var option = el(doc,'li','',value); option.id = list.id + '-' + index; option.setAttribute('role','option'); option.setAttribute('aria-selected','false'); option.addEventListener('pointerdown',function (event) { event.preventDefault(); }); option.addEventListener('click',function () { choose(value); }); list.appendChild(option); });
        list.hidden = !matches.length; input.setAttribute('aria-expanded',String(!!matches.length));
        status.textContent = !query ? '' : all.length ? (all.length > 10 ? 'Showing 10 of ' + all.length + ' matches. Keep typing to narrow the results. ' : all.length + ' matches. ') + 'Use arrow keys and Enter to select.' : 'No suggestions. You can enter an exact historical name and apply the filters.';
      }
      input.addEventListener('input',function () { requested = true; show(); }); input.addEventListener('blur',close);
      input.addEventListener('keydown',function (event) {
        if (event.isComposing) return;
        if (event.key === 'Escape') { event.preventDefault(); close(); }
        else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
          event.preventDefault(); if (list.hidden) { requested = true; show(); } if (!matches.length) return;
          active = active < 0 ? (event.key === 'ArrowDown' ? 0 : matches.length-1) : (active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length;
          Array.from(list.children).forEach(function (option,index) { option.setAttribute('aria-selected',String(index === active)); });
          input.setAttribute('aria-activedescendant',list.children[active].id); list.children[active].scrollIntoView({block:'nearest'});
        } else if (event.key === 'Enter' && active >= 0 && !list.hidden) { event.preventDefault(); choose(matches[active]); }
      });
      return { close:close, set:function (values) { choices = values; if (requested && doc.activeElement === input) show(); else close(); } };
    }
    var hostSuggestions = suggestions('host','Matching hosts'), serviceSuggestions = suggestions('service','Matching services');
    var secondary = el(doc, 'div', 'lg-secondary-fields'); secondary.appendChild(field('q', 'Search text', 'search', 'Message, contact, command or any raw text\u2026')); fields.q.maxLength = 1000;
    var stateLabel = el(doc, 'div', 'lg-field'); stateLabel.appendChild(el(doc, 'span', '', 'Event state'));
    var stateInput = el(doc, 'input'); stateInput.type = 'hidden'; stateInput.name = 'state'; fields.state = stateInput;
    var states = el(doc,'details','lg-types lg-states'); var statesSummary = el(doc,'summary','','All states'); statesSummary.setAttribute('aria-label','Event states: All states'); states.appendChild(statesSummary);
    var stateChoices = el(doc,'div','lg-type-choices lg-state-choices'); var stateNames = {CRITICAL:'Critical',WARNING:'Warning',UNKNOWN:'Unknown',DOWN:'Down',UNREACHABLE:'Unreachable',OK:'OK',UP:'Up',RECOVERY:'Recovery'};
    var statePresets = el(doc,'div','lg-state-presets'); stateChoices.appendChild(statePresets);
    function setStates(value) {
      var selected = (value || '').split(',').flatMap(function (state) { return state === 'problems' ? ['CRITICAL','WARNING','UNKNOWN','DOWN','UNREACHABLE'] : state === 'recovery' ? ['OK','UP','RECOVERY'] : Object.prototype.hasOwnProperty.call(stateNames,state) ? [state] : []; });
      selected = Array.from(new Set(selected)).sort(); fields.state.value = selected.join(',');
      stateChoices.querySelectorAll('input[type=checkbox]').forEach(function (input) { input.checked = selected.includes(input.value); });
      statesSummary.textContent = !selected.length ? 'All states' : selected.length <= 2 ? selected.map(function (key) { return stateNames[key]; }).join(' + ') : selected.length + ' states selected';
      statesSummary.setAttribute('aria-label','Event states: ' + (!selected.length ? 'All states' : selected.map(function (key) { return stateNames[key]; }).join(', ')));
    }
    [['All states',''],['Problems','problems'],['Recoveries','recovery']].forEach(function (item) { var button = el(doc,'button','',item[0]); button.type = 'button'; button.addEventListener('click',function () { setStates(item[1]); }); statePresets.appendChild(button); });
    Object.keys(stateNames).forEach(function (key) { var label = el(doc,'label'); var input = el(doc,'input'); input.type = 'checkbox'; input.value = key; label.append(input,doc.createTextNode(stateNames[key])); stateChoices.appendChild(label); });
    stateChoices.addEventListener('change',function () { setStates(Array.from(stateChoices.querySelectorAll('input:checked')).map(function (input) { return input.value; }).join(',')); });
    var applyStates = el(doc,'button','lg-primary','Apply states'); applyStates.type = 'button'; applyStates.addEventListener('click',function () { submit(); }); stateChoices.appendChild(applyStates);
    states.addEventListener('keydown',function (event) { if (event.key === 'Escape') { states.open = false; statesSummary.focus(); } });
    states.appendChild(stateChoices); stateLabel.append(stateInput,states); secondary.appendChild(stateLabel);
    var advanced = el(doc, 'details', 'lg-advanced'); advanced.appendChild(el(doc, 'summary', '', 'Advanced filters'));
    var advancedFields = el(doc, 'div', 'lg-advanced-fields');
    function selectField(name, title, values) { var label = el(doc, 'label', 'lg-field'); label.appendChild(el(doc, 'span', '', title)); var select = el(doc, 'select'); select.name = name; values.forEach(function (item) { var option = el(doc, 'option', '', item[1]); option.value = item[0]; select.appendChild(option); }); fields[name] = select; label.appendChild(select); advancedFields.appendChild(label); }
    selectField('stateType', 'State type', [['', 'HARD & SOFT'], ['HARD', 'HARD — confirmed states'], ['SOFT', 'SOFT — retry states']]);
    selectField('hour', 'Hour of day · ' + zone, [['', 'All hours']].concat(Array.from({length:24}, function (_, h) { return [String(h), String(h).padStart(2, '0') + ':00–' + String(h).padStart(2, '0') + ':59']; })));
    selectField('weekday', 'Day of week', [['', 'Every day']].concat(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'].map(function (day, i) { return [String(i), day]; })));
    advanced.appendChild(advancedFields);
    var types = el(doc, 'details', 'lg-types'); var typesSummary = el(doc, 'summary', '', 'Event types \u00b7 All'); types.appendChild(typesSummary);
    var typeChoices = el(doc, 'div', 'lg-type-choices');
    Object.keys(kinds).filter(function (kind) { return systemAccess || ['alerts','downtime','flapping'].includes(kind); }).forEach(function (kind) { var label = el(doc, 'label'); var input = el(doc, 'input'); input.type = 'checkbox'; input.value = kind; label.append(input, doc.createTextNode(kinds[kind])); typeChoices.appendChild(label); });
    function selectedTypes() { return Array.from(typeChoices.querySelectorAll('input:checked')).map(function (input) { return input.value; }); }
    function typeLabel() { var count = selectedTypes().length; typesSummary.textContent = 'Event types \u00b7 ' + (count ? count + ' selected' : 'All'); }
    types.addEventListener('change', typeLabel); types.appendChild(typeChoices); secondary.appendChild(types); form.append(secondary, advanced);
    var quick = el(doc, 'div', 'lg-quick'); quick.setAttribute('aria-label', 'Quick time ranges');
    var actions = el(doc, 'div', 'lg-filter-actions'); var apply = el(doc, 'button', 'lg-primary', 'Apply filters'); apply.type = 'submit';
    var reset = el(doc, 'button', '', 'Reset'); reset.type = 'button'; var stop = el(doc, 'button', '', 'Stop search'); stop.type = 'button'; stop.hidden = true;
    actions.append(apply, reset, stop); form.append(quick, actions, el(doc, 'p', 'lg-filter-help', 'Times in ' + zone + '. Up to 31 days per search. Host/service filters use exact names; historical objects are accepted.'));
    root.appendChild(form);
    var results = el(doc, 'section', 'lg-panel lg-results'); var resultsHeading = el(doc, 'div', 'lg-results-heading');
    var summary = el(doc, 'p', 'lg-summary', 'Ready to search'); summary.setAttribute('role', 'status');
    var sizeLabel = el(doc, 'label', 'lg-page-size', 'Per page '); var size = el(doc, 'select'); [25, 50, 100].forEach(function (n) { var option = el(doc, 'option', '', String(n)); option.value = n; if (n === 50) option.selected = true; size.appendChild(option); }); sizeLabel.appendChild(size);
    resultsHeading.append(summary, sizeLabel); results.appendChild(resultsHeading);
    var errorBox = el(doc, 'div', 'lg-error'); errorBox.hidden = true; errorBox.setAttribute('role', 'alert'); results.appendChild(errorBox);
    var orderNote = el(doc, 'p', 'lg-order', 'Newest log entries first \u00b7 current and uncompressed Nagios archives'); results.appendChild(orderNote);
    var listHeader = el(doc, 'div', 'lg-list-header'); listHeader.setAttribute('aria-hidden', 'true'); ['Time', 'Event', 'Object & message'].forEach(function (s) { listHeader.appendChild(el(doc, 'span', '', s)); }); results.appendChild(listHeader);
    var list = el(doc, 'div', 'lg-list'); results.appendChild(list);
    var footer = el(doc, 'div', 'lg-pagination'); var previous = el(doc, 'button', '', '\u2190 Previous'); previous.type = 'button';
    var pageLabel = el(doc, 'span'); var next = el(doc, 'button', '', 'Next \u2192'); next.type = 'button'; footer.append(previous, pageLabel, next); results.appendChild(footer);
    var topPages = el(doc, 'div', 'lg-top-pagination');
    var topPrevious = el(doc, 'button', '', '\u2190 Previous'); topPrevious.type = 'button';
    var topPageLabel = el(doc, 'span'); var topNext = el(doc, 'button', '', 'Next \u2192'); topNext.type = 'button';
    topPages.append(topPrevious, topPageLabel, topNext); resultsHeading.appendChild(topPages); root.appendChild(results);
    var analytics = el(doc, 'section', 'lg-analytics'); analytics.hidden = true;
    var analysisStatus = el(doc, 'div', 'lg-panel lg-analysis-status'); var analysisText = el(doc, 'p', '', 'Apply filters to analyze the selected interval.'); analysisText.setAttribute('role', 'status');
    var analysisResume = el(doc, 'button', '', 'Resume analysis'); analysisResume.type = 'button'; analysisResume.hidden = true; analysisStatus.append(analysisText, analysisResume); analytics.appendChild(analysisStatus);
    var analysisError = el(doc, 'div', 'lg-error'); analysisError.hidden = true; analysisError.setAttribute('role', 'alert'); analytics.appendChild(analysisError);
    var analysisContent = el(doc, 'div', 'lg-analysis-content'); analytics.appendChild(analysisContent); root.appendChild(analytics);
    function mergeStats(target, source) {
      Object.keys(source).forEach(function (key) {
        if (typeof source[key] === 'number') target[key] = (target[key] || 0) + source[key];
        else { if (!target[key]) target[key] = Array.isArray(source[key]) ? [] : Object.create(null); mergeStats(target[key], source[key]); }
      });
    }
    function drill(changes) {
      Object.keys(changes).forEach(function (key) { if (fields[key] && key !== 'from' && key !== 'to') fields[key].value = changes[key]; });
      if (Object.prototype.hasOwnProperty.call(changes,'host')) { serviceSuggestions.set([]); options(); }
      typeChoices.querySelectorAll('input').forEach(function (input) { input.checked = input.value === 'alerts'; }); typeLabel();
      if (changes.from != null) { fields.from.value = wall(changes.from); fields.to.value = wall(changes.to); }
      advanced.open = !!(fields.hour.value || fields.weekday.value || fields.stateType.value); mode = 'events'; submit(); updateMode(); results.scrollIntoView({block:'start'});
    }
    function drawAnalytics(complete) {
      analysisContent.replaceChildren(); if (!analyticsData) return;
      var metrics = el(doc, 'div', 'lg-metrics');
      [['Matching events', 'total'], ['Alert records', 'alerts'], ['Problem alerts', 'problems'], ['Recovery alerts', 'recoveries'], ['Notifications sent', 'notifications']].forEach(function (item) { var card = el(doc, 'div', 'lg-panel lg-metric'); card.append(el(doc, 'span', '', item[0]), el(doc, 'strong', '', (analyticsData[item[1]] || 0).toLocaleString())); metrics.appendChild(card); }); analysisContent.appendChild(metrics);
      analysisContent.appendChild(el(doc, 'p', 'lg-analytics-note', (complete ? 'Complete for the selected filters and available uncompressed logs. ' : 'Partial results — analysis has not finished. ') + 'Charts count alert records, including repeated states and retries; these are not distinct incidents. Notifications are counted separately. Times in ' + zone + '. Click a bar to inspect its events.'));
      var grid = el(doc, 'div', 'lg-chart-grid'); analysisContent.appendChild(grid);
      function chart(title, note, pairs, callback, empty) {
        var panel = el(doc, 'section', 'lg-panel lg-chart'); var hourly = title === 'Hour of day'; if (hourly) panel.classList.add('lg-hour-chart'); panel.append(el(doc, 'h2', '', title), el(doc, 'p', 'lg-chart-note', note));
        var maximum = Math.max.apply(null, [1].concat(pairs.map(function (p) { return p[1]; })));
        var rows = el(doc, 'div', 'lg-bars');
        if (!pairs.length || !pairs.some(function (p) { return p[1]; })) rows.appendChild(el(doc, 'p', 'lg-empty', empty || 'No alert records match these filters.'));
        else pairs.forEach(function (pair) { var button = el(doc, 'button', 'lg-bar'); button.type = 'button'; button.dataset.state = pair[0]; button.disabled = !pair[1] || pair[0] === 'Unspecified'; button.setAttribute('aria-label', pair[0] + ': ' + pair[1] + ' alert records. Show events.'); var track = el(doc, 'span', 'lg-bar-track'); var fill = el(doc, 'span', 'lg-bar-fill'); fill.style[hourly ? 'height' : 'width'] = (pair[1] / maximum * 100) + '%'; track.appendChild(fill); button.append(el(doc, 'span', 'lg-bar-label', hourly ? pair[0].slice(0,2) : pair[0]), track, el(doc, 'strong', '', pair[1].toLocaleString())); button.addEventListener('click', function () { callback(pair); }); rows.appendChild(button); });
        panel.appendChild(rows); grid.appendChild(panel);
      }
      function ranked(object) { return Object.keys(object || {}).map(function (key) { return [key, object[key]]; }).sort(function (a,b) { return b[1] - a[1] || a[0].localeCompare(b[0]); }).slice(0, 10); }
      if (complete) {
        var firstDay = wall(Number(query.from)).slice(0,10), lastDay = wall(Number(query.to)).slice(0,10); if (!analyticsData.days) analyticsData.days = {};
        for (var dayIndex = Date.parse(firstDay + 'T00:00:00Z'); dayIndex <= Date.parse(lastDay + 'T00:00:00Z'); dayIndex += 86400000) { var key = new Date(dayIndex).toISOString().slice(0,10); if (!analyticsData.days[key]) analyticsData.days[key] = 0; }
      }
      chart('Alerts over time', 'Daily totals in the interface timezone.', Object.keys(analyticsData.days || {}).sort().map(function (day) { return [day, analyticsData.days[day]]; }), function (pair) { var start = epoch(pair[0] + 'T00:00'); var date = new Date(Date.parse(pair[0] + 'T00:00:00Z') + 86400000).toISOString().slice(0,10); var end = epoch(date + 'T00:00') - 1; drill({from:Math.max(Number(query.from),start),to:Math.min(Number(query.to),end)}); });
      chart('Alert states', 'Problem states and recovery states.', ranked(analyticsData.states), function (pair) { drill({state:pair[0]}); });
      chart('Top hosts', 'The 10 hosts with the most alert records.', ranked(analyticsData.hosts), function (pair) { drill({host:pair[0],service:''}); });
      var services = ranked(analyticsData.services).map(function (pair) { var object = JSON.parse(pair[0]); return [object[0] + ' / ' + object[1], pair[1], object]; });
      chart('Top services', 'The 10 services with the most alert records.', services, function (pair) { drill({host:pair[2][0],service:pair[2][1]}); });
      chart('Hour of day', 'Recurring hourly distribution across the selected period.', Array.from({length:24}, function (_, h) { return [String(h).padStart(2,'0') + ':00', (analyticsData.hours || [])[h] || 0, h]; }), function (pair) { drill({hour:String(pair[2])}); });
      chart('Day of week', 'Identify recurring weekday patterns.', ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'].map(function (day,i) { return [day,(analyticsData.weekdays || [])[i] || 0,i]; }), function (pair) { drill({weekday:String(pair[2])}); });
      chart('HARD & SOFT', 'Confirmed states and retry states, counted separately.', ranked(analyticsData.stateTypes), function (pair) { if (pair[0] !== 'Unspecified') drill({stateType:pair[0]}); });
    }
    async function analyze(resume) {
      if (analyticsController) analyticsController.abort(); analyticsController = new AbortController(); var token = ++analyticsGeneration;
      if (!resume) { analyticsData = {}; analyticsComplete = false; analyticsCursor = ''; analyticsQuery = Object.assign({}, query); analyticsLines = 0; analysisContent.replaceChildren(); }
      analyticsBusy = true; analysisError.hidden = true; analysisResume.hidden = true; stop.hidden = false; analytics.setAttribute('aria-busy','true');
      try {
        var complete = false;
        while (!complete) {
          analysisText.textContent = 'Analyzing the full selected interval… ' + analyticsLines.toLocaleString() + ' lines examined · ' + (analyticsData.total || 0).toLocaleString() + ' matching events';
          var data = await api(Object.assign({}, analyticsQuery, {action:'analytics',timezone:zone,cursor:analyticsCursor}), analyticsController.signal);
          if (token !== analyticsGeneration) return;
          if (!data.complete && (!data.cursor || data.cursor === analyticsCursor)) throw new Error('Invalid analytics continuation.');
          mergeStats(analyticsData,data.analytics); analyticsCursor = data.cursor || ''; analyticsLines += data.lines; complete = data.complete;
        }
        analyticsComplete = true; drawAnalytics(true); analysisText.textContent = 'Analysis complete · entire selected interval · ' + analyticsLines.toLocaleString() + ' lines examined';
      } catch (error) {
        if (token !== analyticsGeneration) return;
        drawAnalytics(false);
        if (error.name === 'AbortError') { analysisText.textContent = 'Analysis paused · partial results'; analysisResume.hidden = false; }
        else { analysisText.textContent = 'Analysis incomplete · partial results'; analysisError.textContent = error.message; analysisError.hidden = false; }
      } finally { if (token === analyticsGeneration) { analyticsBusy = false; stop.hidden = true; analytics.setAttribute('aria-busy','false'); checkpoint(); } }
    }
    analysisResume.addEventListener('click', function () { analyze(true); });
    function updateMode() { results.hidden = mode !== 'events'; analytics.hidden = mode !== 'analytics'; eventsTab.setAttribute('aria-pressed',String(mode === 'events')); analyticsTab.setAttribute('aria-pressed',String(mode === 'analytics')); }
    function switchMode(value) { if (mode === value) return; mode = value; updateMode(); submit(); }
    eventsTab.addEventListener('click', function () { switchMode('events'); }); analyticsTab.addEventListener('click', function () { switchMode('analytics'); });
    var controller = null, generation = 0, query = null, pages = [], page = 0, busy = false, lines = 0;
    var dateFormat = new Intl.DateTimeFormat(settings.language, { timeZone: zone, year: 'numeric', month: 'short', day: '2-digit' });
    var timeFormat = new Intl.DateTimeFormat(settings.language, { timeZone: zone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
    function showError(message) { errorBox.textContent = message; errorBox.hidden = !message; if (analysisError) { analysisError.textContent = message; analysisError.hidden = !message; } }
    function renderEntries(items) {
      list.replaceChildren();
      if (!items.length) { list.appendChild(el(doc, 'p', 'lg-empty', busy ? 'Searching available logs\u2026' : 'No matching events in the available logs.')); return; }
      var fragment = doc.createDocumentFragment();
      items.forEach(function (entry) {
        var row = el(doc, 'article', 'lg-event'); row.dataset.state = entry.state;
        var timestamp = el(doc, 'time', 'lg-time'); var date = new Date(entry.timestamp * 1000); timestamp.dateTime = date.toISOString(); timestamp.append(el(doc, 'strong', '', timeFormat.format(date)), el(doc, 'span', '', dateFormat.format(date)));
        var badges = el(doc, 'div', 'lg-event-kind'); badges.appendChild(el(doc, 'span', 'lg-kind', kinds[entry.kind] || 'Other'));
        if (entry.stateType) badges.appendChild(el(doc, 'span', 'lg-state-type', entry.stateType));
        if (entry.state) {
          var filterState = entry.state;
          var clickableState = ['WARNING','CRITICAL','UNKNOWN','OK','DOWN','UP','UNREACHABLE','RECOVERY'].includes(entry.state);
          var badge = el(doc, clickableState ? 'button' : 'span', 'lg-state', entry.state);
          if (clickableState) {
            badge.type = 'button'; badge.classList.add('lg-state-filter'); badge.title = 'Filter events: ' + entry.state; badge.setAttribute('aria-label', badge.title);
            badge.addEventListener('click',function () { fields.state.value = filterState; submit(); });
          }
          badges.appendChild(badge);
        }
        var content = el(doc, 'div', 'lg-event-content'); var objects = el(doc, 'div', 'lg-objects');
        function objectFilter(label, service) {
          var button = el(doc, 'button', 'lg-object-filter', label); button.type = 'button'; button.title = service ? 'Filter events for this service' : 'Filter events for this host';
          button.addEventListener('click',function () { fields.host.value = entry.host; fields.service.value = service ? entry.service : ''; serviceSuggestions.set([]); options(); submit(); }); return button;
        }
        if (entry.host) objects.appendChild(objectFilter(entry.host, false));
        if (entry.service) { objects.appendChild(el(doc, 'span', 'lg-separator', '/')); objects.appendChild(objectFilter(entry.service, true)); }
        if (!entry.host) objects.appendChild(el(doc, 'span', 'lg-no-object', entry.kind === 'system' ? 'System event' : 'No object identified'));
        var details = el(doc, 'details', 'lg-entry-details'); var preview = entry.message.length > 200 ? entry.message.slice(0, 200) + '\u2026' : entry.message;
        details.appendChild(el(doc, 'summary', '', preview));
        var expanded = el(doc, 'div', 'lg-expanded'); expanded.append(el(doc, 'p', 'lg-entry-source', entry.event + ' \u00b7 ' + entry.source), el(doc, 'p', 'lg-full-message', entry.message), el(doc, 'pre', '', entry.raw));
        if (window.addNagiosCopyControl) window.addNagiosCopyControl(doc, expanded, entry.raw, 'Copy raw log entry');
        details.appendChild(expanded); content.append(objects, details); row.append(timestamp, badges, content); fragment.appendChild(row);
      }); list.appendChild(fragment);
    }
    function navigation() {
      previous.disabled = topPrevious.disabled = busy || page === 0; next.disabled = topNext.disabled = busy || !pages[page] || pages[page].complete;
      next.textContent = pages[page] && pages[page].items.length < Number(size.value) && !pages[page].complete ? 'Continue search \u2192' : 'Next \u2192';
      topNext.textContent = next.textContent; pageLabel.textContent = topPageLabel.textContent = 'Page ' + (page + 1); stop.hidden = !busy; results.setAttribute('aria-busy', busy ? 'true' : 'false');
    }
    function summarize(paused) {
      var current = pages[page]; if (!current) return;
      summary.textContent = current.items.length + ' events on this page \u00b7 ' + lines.toLocaleString() + ' lines examined' + (paused ? ' \u00b7 Search paused' : current.complete ? ' \u00b7 End of selected interval' : ' \u00b7 More logs to search');
    }
    async function loadPage(index, resume) {
      if (controller) controller.abort(); controller = new AbortController(); var token = ++generation;
      if (page !== index) { checkpoint(); page = index; remember(); }
      busy = true; showError(''); navigation();
      var current = resume ? pages[page] : { items: [], cursor: index ? pages[index - 1].cursor : '', complete: false };
      pages[page] = current; renderEntries(current.items);
      try {
        while (current.items.length < Number(size.value) && !current.complete) {
          summary.textContent = 'Searching available logs\u2026 ' + current.items.length + ' matches \u00b7 ' + lines.toLocaleString() + ' lines examined';
          var data = await api(Object.assign({}, query, { cursor: current.cursor || '', limit: Number(size.value) - current.items.length }), controller.signal);
          if (token !== generation) return;
          if (!Array.isArray(data.items) || (!data.complete && (!data.cursor || data.cursor === current.cursor))) throw new Error('The log search returned an invalid continuation.');
          current.items = current.items.concat(data.items); current.cursor = data.cursor; current.complete = data.complete; lines += data.lines;
        }
        busy = false; renderEntries(current.items); summarize(false);
      } catch (error) {
        if (token !== generation) return;
        busy = false; renderEntries(current.items);
        if (error.name === 'AbortError') { summarize(true); if (!current.items.length) list.replaceChildren(el(doc, 'p', 'lg-empty', 'Search paused before a match was found.')); } else { if (!current.items.length) list.replaceChildren(el(doc, 'p', 'lg-empty', 'Search unavailable. Review the error above.')); showError(error.message); summary.textContent = 'Search not completed. No complete result can be reported.'; }
      } finally { if (token === generation) { busy = false; navigation(); checkpoint(); } }
    }
    function saveHash() {
      var params = new URLSearchParams(query); params.set('size', size.value); params.set('view', mode);
      try { view.history.replaceState(view.history.state, '', '#log?' + params.toString()); if (view.parent !== view && view.parent.NagiosNavigation) view.parent.NagiosNavigation.sync(); } catch (error) { /* Filters remain active in memory. */ }
    }
    function historyButtons() { historyBack.disabled = visitIndex <= 0; historyForward.disabled = visitIndex >= visits.length - 1; }
    function checkpoint() {
      var visit = visits[visitIndex]; if (!visit) return;
      visit.pages = pages; visit.lines = lines; visit.scroll = view.scrollY;
      visit.error = errorBox.hidden ? '' : errorBox.textContent;
      visit.analytics = analyticsData; visit.analyticsCursor = analyticsCursor; visit.analyticsQuery = analyticsQuery; visit.analyticsLines = analyticsLines; visit.analyticsComplete = analyticsComplete;
      visit.analysisText = analysisText.textContent; visit.analysisError = analysisError.hidden ? '' : analysisError.textContent;
    }
    function remember() {
      if (!query) return;
      var key = JSON.stringify([query,mode,size.value,page]);
      if (visits[visitIndex] && visits[visitIndex].key === key) { historyButtons(); return; }
      visits.splice(visitIndex+1); visits.push({ key:key, query:Object.assign({},query), mode:mode, size:size.value, page:page, pages:pages, lines:lines, scroll:0 });
      if (visits.length > 40) visits.shift(); visitIndex = visits.length-1; historyButtons();
    }
    function setForm(saved) {
      fields.from.value = wall(Number(saved.from)); fields.to.value = wall(Number(saved.to));
      ['host','service','q','state','stateType','hour','weekday'].forEach(function (key) { fields[key].value = saved[key] || ''; });
      setStates(saved.state || '');
      var selected = (saved.types || '').split(','); typeChoices.querySelectorAll('input').forEach(function (input) { input.checked = selected.includes(input.value); }); typeLabel();
      advanced.open = !!(fields.stateType.value || fields.hour.value || fields.weekday.value);
    }
    function revisit(index) {
      if (index < 0 || index >= visits.length) return;
      checkpoint(); if (controller) controller.abort(); generation++; if (analyticsController) analyticsController.abort(); analyticsGeneration++; busy = analyticsBusy = false;
      visitIndex = index; var visit = visits[index]; query = Object.assign({},visit.query); mode = visit.mode; size.value = visit.size; page = visit.page; pages = visit.pages || []; lines = visit.lines || 0;
      setForm(query); hostSuggestions.close(); serviceSuggestions.set([]); options(); types.open = false; states.open = false;
      analyticsData = visit.analytics || null; analyticsCursor = visit.analyticsCursor || ''; analyticsQuery = visit.analyticsQuery || Object.assign({},query); analyticsLines = visit.analyticsLines || 0; analyticsComplete = !!visit.analyticsComplete;
      showError(visit.error || ''); updateMode(); stop.hidden = true;
      if (mode === 'events') { renderEntries(pages[page] ? pages[page].items : []); summarize(false); navigation(); }
      else { drawAnalytics(analyticsComplete); analysisText.textContent = analyticsComplete ? visit.analysisText : 'Analysis paused · partial results'; analysisError.textContent = visit.analysisError || ''; analysisError.hidden = !visit.analysisError; analysisResume.hidden = analyticsComplete || !!visit.analysisError; analytics.setAttribute('aria-busy','false'); }
      historyButtons(); saveHash(); view.requestAnimationFrame(function () { view.scrollTo(0,visit.scroll || 0); });
    }
    historyBack.addEventListener('click',function () { revisit(visitIndex-1); }); historyForward.addEventListener('click',function () { revisit(visitIndex+1); });
    function submit() {
      try {
        setStates(fields.state.value);
        var candidate = { from: epoch(fields.from.value), to: epoch(fields.to.value) + 59, host: fields.host.value.trim(), service: fields.service.value.trim(), q: fields.q.value.trim(), state: fields.state.value, types: selectedTypes().join(','), timezone:zone, stateType:fields.stateType.value, hour:fields.hour.value, weekday:fields.weekday.value };
        if (candidate.to < candidate.from || candidate.to - candidate.from > 31 * 86400) throw new Error('Choose a valid interval of 31 days or less.');
        checkpoint(); if (controller) controller.abort(); generation++; busy = false;
        if (analyticsController) analyticsController.abort(); analyticsGeneration++; analyticsBusy = false;
        hostSuggestions.close(); serviceSuggestions.close(); query = candidate; pages = []; page = 0; lines = 0; analyticsData = null; analyticsComplete = false; analyticsCursor = ''; analyticsLines = 0; types.open = false; states.open = false; remember(); saveHash(); updateMode(); if (mode === 'analytics') analyze(false); else loadPage(0, false);
      } catch (error) { showError(error.message); }
    }
    function range(hours) {
      var now = Math.floor(Date.now() / 1000); fields.to.value = wall(now);
      fields.from.value = hours === 0 ? wall(now).slice(0, 10) + 'T00:00' : wall(now - hours * 3600);
    }
    [['Last hour', 1], ['Today', 0], ['24 hours', 24], ['7 days', 168], ['30 days', 720]].forEach(function (item) {
      var button = el(doc, 'button', '', item[0]); button.type = 'button'; button.addEventListener('click', function () { range(item[1]); submit(); }); quick.appendChild(button);
    });
    var alertsOnly = el(doc, 'button', '', 'Alerts only'); alertsOnly.type = 'button'; alertsOnly.addEventListener('click', function () { typeChoices.querySelectorAll('input').forEach(function (input) { input.checked = input.value === 'alerts'; }); typeLabel(); submit(); }); quick.appendChild(alertsOnly);
    var problems = el(doc, 'button', '', 'Only problems'); problems.type = 'button'; problems.addEventListener('click', function () { fields.state.value = 'problems'; submit(); }); quick.appendChild(problems);
    form.addEventListener('submit', function (event) { event.preventDefault(); submit(); });
    reset.addEventListener('click', function () { form.reset(); serviceSuggestions.set([]); options(); range(0); typeLabel(); submit(); });
    stop.addEventListener('click', function () { if (mode === 'analytics') { if (analyticsController) analyticsController.abort(); } else if (controller) controller.abort(); });
    size.addEventListener('change', submit);
    function previousPage() { if (page > 0) { checkpoint(); page--; remember(); renderEntries(pages[page].items); summarize(false); navigation(); results.scrollIntoView({ block: 'start' }); } }
    previous.addEventListener('click', previousPage); topPrevious.addEventListener('click', previousPage);
    function nextPage() {
      if (!pages[page] || pages[page].complete) return;
      if (pages[page].items.length < Number(size.value)) loadPage(page, true);
      else if (pages[page + 1]) { checkpoint(); page++; remember(); renderEntries(pages[page].items); summarize(false); navigation(); }
      else loadPage(page + 1, false);
      results.scrollIntoView({ block: 'start' });
    }
    next.addEventListener('click', nextPage); topNext.addEventListener('click', nextPage);
    var optionsGeneration = 0;
    async function options() {
      var token = ++optionsGeneration;
      try {
        var data = await api({ action: 'options', host: fields.host.value.trim() }); if (token !== optionsGeneration) return;
        hostSuggestions.set(data.hosts); serviceSuggestions.set(data.services);
        if (data.system === false) nativeButton.hidden = true;
      } catch (error) { /* Exact historical names can still be entered manually. */ }
    }
    fields.host.addEventListener('input',function () { optionsGeneration++; fields.service.value = ''; serviceSuggestions.set([]); });
    fields.host.addEventListener('change', function () { fields.service.value = ''; options(); });
    var nativeNodes = Array.from(doc.body.children).filter(function (child) { return !['SCRIPT', 'STYLE', 'LINK'].includes(child.tagName); });
    var back = el(doc, 'button', 'lg-return', 'Return to Event Log search'); back.type = 'button'; back.hidden = true;
    nativeButton.addEventListener('click', function () { if (doc.body.dataset.logEntry) { var nativeURL = new URL('showlog.cgi', cgiBase); nativeURL.hash = 'native'; view.location.assign(nativeURL.href); return; } if (controller) controller.abort(); if (analyticsController) analyticsController.abort(); root.hidden = true; nativeNodes.forEach(function (node) { node.classList.remove('lg-native-hidden'); }); back.hidden = false; });
    back.addEventListener('click', function () { nativeNodes.forEach(function (node) { node.classList.add('lg-native-hidden'); }); root.hidden = false; back.hidden = true; });
    nativeNodes.forEach(function (node) { node.classList.add('lg-native-hidden'); }); doc.body.classList.add('modern-event-log'); doc.body.append(back, root);
    try { if (view.parent !== view && typeof view.parent.applyScale === 'function') view.parent.applyScale(); } catch (error) { /* Standalone pages keep their own layout. */ }
    view.addEventListener('pagehide', function () { generation++; analyticsGeneration++; if (analyticsController) analyticsController.abort(); if (controller) controller.abort(); }, { once: true });
    range(0);
    if (view.location.hash.startsWith('#log?')) {
      var saved = new URLSearchParams(view.location.hash.slice(5));
      if (/^\d{1,12}$/.test(saved.get('from') || '') && /^\d{1,12}$/.test(saved.get('to') || '') && Number(saved.get('from')) < 253402300800 && Number(saved.get('to')) < 253402300800) { fields.from.value = wall(Number(saved.get('from'))); fields.to.value = wall(Number(saved.get('to'))); }
      ['host','service','q','state','stateType','hour','weekday'].forEach(function (key) { if (saved.has(key)) fields[key].value = saved.get(key); });
      if (saved.get('view') === 'analytics') mode = 'analytics';
      advanced.open = !!(fields.stateType.value || fields.hour.value || fields.weekday.value);
      var savedTypes = (saved.get('types') || '').split(','); typeChoices.querySelectorAll('input').forEach(function (input) { input.checked = savedTypes.includes(input.value); }); typeLabel();
      if (['25','50','100'].includes(saved.get('size'))) size.value = saved.get('size');
    }
    view.addEventListener('hashchange',function () {
      if (!view.location.hash) { form.reset(); range(0); mode = 'events'; serviceSuggestions.set([]); options(); typeLabel(); submit(); return; }
      if (!view.location.hash.startsWith('#log?')) return;
      var params = new URLSearchParams(view.location.hash.slice(5));
      if (!/^\d{1,12}$/.test(params.get('from') || '') || !/^\d{1,12}$/.test(params.get('to') || '') || Number(params.get('from')) >= 253402300800 || Number(params.get('to')) >= 253402300800) return;
      setForm(Object.fromEntries(params)); mode = params.get('view') === 'analytics' ? 'analytics' : 'events'; if (['25','50','100'].includes(params.get('size'))) size.value = params.get('size'); options(); submit();
    });
    setStates(fields.state.value); options(); submit();
  }
  window.enhanceNagiosEventLog = function (frame) {
    try {
      var doc = frame && frame.contentDocument;
      if (!doc || !doc.body) return;
      var location = new URL(doc.location.href);
      if (/\/(history|summary|histogram)\.cgi$/.test(location.pathname) && location.hash !== '#native') {
        var destination = new URL('event_log.php', endpoint); var initial = new URLSearchParams();
        initial.set('view', /\/history\.cgi$/.test(location.pathname) ? 'events' : 'analytics'); initial.set('types','alerts');
        ['host','service'].forEach(function (key) { var value = location.searchParams.get(key); if (value && value !== 'all') initial.set(key,value); });
        var period = location.searchParams.get('timeperiod'); var durations = {last24hours:24,last7days:168};
        if (durations[period]) { var now = Math.floor(Date.now()/1000); initial.set('from',String(now - durations[period]*3600)); initial.set('to',String(now)); }
        var start = location.searchParams.get('ts_start') || location.searchParams.get('t1'); var end = location.searchParams.get('ts_end') || location.searchParams.get('t2');
        if (/^\d+$/.test(start || '') && /^\d+$/.test(end || '') && Number(end) >= Number(start) && Number(end)-Number(start) <= 31*86400) { initial.set('from',start); initial.set('to',end); }
        destination.hash = 'log?' + initial.toString(); doc.defaultView.location.replace(destination.href); return;
      }
      if (!doc.body.classList.contains('showlog')) return;
      if (location.hash === '#native' && /\/showlog\.cgi$/.test(location.pathname)) {
        doc.querySelectorAll('a[href],form[action]').forEach(function (control) {
          var attribute = control.tagName === 'FORM' ? 'action' : 'href';
          var target = new URL(control.getAttribute(attribute), doc.location.href);
          if (target.origin === location.origin && /\/showlog\.cgi$/.test(target.pathname)) { target.hash = 'native'; control.setAttribute(attribute, target.href); }
        });
        return;
      }
      if ((!/\/showlog\.cgi$/.test(location.pathname) && !doc.body.dataset.logEntry) || doc.getElementById('modern-event-log') || pending.has(doc)) return;
      var style = doc.getElementById('modern-event-log-css'); if (style) { if (style.sheet) render(doc); return; }
      pending.add(doc); style = el(doc, 'link'); style.id = 'modern-event-log-css'; style.rel = 'stylesheet'; style.href = stylesheet;
      style.onload = function () { pending.delete(doc); try { render(doc); } catch (error) { /* Preserve native log on unsupported pages. */ } };
      style.onerror = function () {
        pending.delete(doc); style.remove();
        if (doc.body.dataset.logEntry) {
          var fallback = doc.querySelector('.lg-bootstrap');
          if (fallback) {
            fallback.textContent = 'The search interface could not be loaded. ';
            var link = el(doc, 'a', '', 'Open the native event log');
            link.href = new URL('showlog.cgi#native', new URL(doc.body.dataset.cgiBaseUrl, doc.location.href)).href;
            fallback.appendChild(link);
          }
        }
      }; doc.head.appendChild(style);
    } catch (error) { /* Preserve unrelated frames. */ }
  };
})();

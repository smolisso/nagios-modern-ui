(function () {
  'use strict';
  var script = document.currentScript;
  var cssURL = new URL('command-dialog.css' + new URL(script.src).search, script.src).href;
  var bound = new WeakSet();
  var dialogs = new WeakMap();

  function node(doc, tag, className, text) {
    var result = doc.createElement(tag);
    result.className = className;
    if (text) result.textContent = text;
    return result;
  }
  function theme(source, target) {
    var light = source.documentElement.dataset.theme === 'light' || source.documentElement.classList.contains('light');
    target.documentElement.dataset.theme = light ? 'light' : 'dark';
    target.documentElement.classList.toggle('light', light);
    target.documentElement.classList.toggle('dark', !light);
  }

  function compactCommand(doc) {
    if (doc.querySelector('.cmd-workspace')) return;
    var form = doc.querySelector('form');
    if (!form) return; // Keep native errors and submission results visible.
    var card = form.closest('table.optBox') || form;
    var workspace = node(doc, 'main', 'cmd-workspace');
    var containers = [];
    function remember(element) {
      for (var parent = element.parentElement; parent && parent !== doc.body; parent = parent.parentElement) {
        if (containers.indexOf(parent) === -1) containers.push(parent);
      }
    }
    remember(card);
    var title = doc.querySelector('.cmdType');
    if (title) {
      var eyebrow = doc.querySelector('.cmd-eyebrow');
      if (eyebrow) workspace.appendChild(eyebrow);
      workspace.appendChild(title);
    }
    doc.querySelectorAll('.errorMessage, .errorDescription').forEach(function (message) { workspace.appendChild(message); });
    workspace.appendChild(card);
    var description = doc.querySelector('table.commandDescription');
    var instructions = Array.from(doc.querySelectorAll('.infoMessage')).filter(function (message) {
      return /^Please enter all required information/i.test(message.textContent.trim());
    });
    if (description || instructions.length) {
      var help = node(doc, 'details', 'cmd-help');
      help.appendChild(node(doc, 'summary', '', 'Command details & guidance'));
      if (description) { remember(description); help.appendChild(description); }
      instructions.forEach(function (message) { help.appendChild(message); });
      workspace.appendChild(help);
    }
    containers.forEach(function (container) { container.classList.add('cmd-native-container'); });
    doc.body.appendChild(workspace);
  }

  window.fitNagiosCommandFrame = function (frame, view) {
    var response = frame.contentDocument;
    var workspace = response && response.querySelector('.cmd-workspace');
    if (!workspace) return function () {};
    function resize() {
      var cap = Math.max(220, Math.min(650, view.innerHeight * .65));
      frame.style.height = Math.min(cap, Math.max(180, workspace.getBoundingClientRect().height + 44)) + 'px';
    }
    var observer = new view.ResizeObserver(resize);
    observer.observe(workspace);
    view.addEventListener('resize', resize);
    resize();
    return function () { observer.disconnect(); view.removeEventListener('resize', resize); };
  };

  window.modernizeNagiosCommand = function (doc, embedded) {
    if (!doc || !doc.body || !doc.body.classList.contains('cmd')) return;
    if (embedded) {
      doc.body.classList.add('cmd-embedded');
      doc.body.style.setProperty('background-image', 'none', 'important');
      compactCommand(doc);
    }
    doc.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (link) {
      var href = new URL(link.href);
      if (/\/cmd\.css$/.test(href.pathname)) {
        href.searchParams.set('v', new URL(script.src).searchParams.get('v') || 'modern-command');
        if (link.href !== href.href) link.href = href.href;
      }
    });
    if (doc.body.classList.contains('cmd-modern')) return;
    doc.body.classList.add('cmd-modern');
    var title = doc.querySelector('.cmdType');
    if (title) {
      var eyebrow = node(doc, 'div', 'cmd-eyebrow', 'MONITORING / COMMAND');
      title.before(eyebrow);
      title.setAttribute('role', 'heading');
      title.setAttribute('aria-level', '1');
    }
  };

  function openCommand(doc, url, trigger) {
    if (dialogs.has(doc)) return;
    var dialog = node(doc, 'dialog', 'modern-command-dialog');
    dialogs.set(doc, dialog);
    // Native CGI Refresh headers otherwise discard a command form mid-edit.
    var refreshMeta = doc.querySelector('meta[http-equiv="refresh" i]');
    var nativeInfo = doc.querySelector('td.infoBox');
    var refreshText = nativeInfo && nativeInfo.cloneNode(true);
    if (refreshText) refreshText.querySelectorAll('br').forEach(function (br) { br.replaceWith('\n'); });
    var interval = refreshText && /Updated every\s+(\d+)\s+seconds\b/i.exec(refreshText.textContent);
    var resumeRefresh = refreshMeta ? refreshMeta.getAttribute('content') : interval && interval[1];
    if (/\.cgi$/.test(doc.location.pathname) && resumeRefresh) {
      doc.defaultView.stop();
      if (refreshMeta) refreshMeta.remove();
    }
    if (!doc.getElementById('modern-command-css')) {
      var css = node(doc, 'link', '');
      css.id = 'modern-command-css'; css.rel = 'stylesheet'; css.href = cssURL;
      doc.head.appendChild(css);
    }
    var heading = node(doc, 'div', 'modern-command-heading');
    var title = node(doc, 'h2', '', 'Nagios command');
    title.id = 'modern-command-title';
    dialog.setAttribute('aria-labelledby', title.id);
    var close = node(doc, 'button', 'modern-command-close', 'Close'); close.type = 'button';
    close.addEventListener('click', function () { dialog.close(); });
    heading.append(title, close);
    var status = node(doc, 'p', 'modern-command-status', 'Review the options and click Commit to confirm.');
    status.setAttribute('role', 'status');
    var frame = node(doc, 'iframe', 'modern-command-frame');
    frame.title = 'Nagios command confirmation';
    var footer = node(doc, 'div', 'modern-command-footer');
    var fallback = node(doc, 'a', 'modern-command-page');
    var icon = doc.createElementNS('http://www.w3.org/2000/svg', 'svg');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('width', '16'); icon.setAttribute('height', '16');
    icon.setAttribute('aria-hidden', 'true'); icon.setAttribute('focusable', 'false');
    var iconPath = doc.createElementNS('http://www.w3.org/2000/svg', 'path');
    iconPath.setAttribute('d', 'M14 3h7v7M21 3 10 14M10 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-5');
    icon.appendChild(iconPath);
    fallback.append(icon, node(doc, 'span', '', 'Open command page'));
    fallback.href = url.href; fallback.target = '_self';
    fallback.addEventListener('click', function (event) {
      if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      dialog.close();
      // Navigate the source view, so the shell keeps its sidebar and theme.
      doc.defaultView.location.assign(url.href);
    });
    var refresh = node(doc, 'button', 'modern-command-refresh', 'Refresh view');
    refresh.type = 'button'; refresh.hidden = true;
    refresh.addEventListener('click', function () { dialog.close(); doc.defaultView.location.reload(); });
    footer.append(fallback, refresh);
    dialog.append(heading, status, frame, footer);
    var observer = new doc.defaultView.MutationObserver(function () {
      try { theme(doc, frame.contentDocument); } catch (error) { /* Cross-origin sign-in stays native. */ }
    });
    observer.observe(doc.documentElement, { attributes: true, attributeFilter: ['class', 'data-theme'] });
    var submitted = false;
    var stopSizing = function () {};
    frame.addEventListener('load', function () {
      try {
        var response = frame.contentDocument;
        // Inserting an iframe can fire a load for its initial empty document.
        if (response && response.location.href === 'about:blank') return;
        if (!response || !response.body || !response.body.classList.contains('cmd')) {
          status.textContent = 'The command page is unavailable or requires sign-in. Use Open command page below.';
          return;
        }
        if (!submitted) status.textContent = 'Review the options and click Commit to confirm.';
        theme(doc, response);
        window.modernizeNagiosCommand(response, true);
        stopSizing();
        stopSizing = window.fitNagiosCommandFrame(frame, doc.defaultView);
        response.addEventListener('keydown', function (event) {
          if (event.key === 'Escape' && !event.defaultPrevented) { event.preventDefault(); dialog.close(); }
        });
        var commandTitle = response.querySelector('.cmdType');
        if (commandTitle) {
          var caption = commandTitle.textContent.trim().replace(/^You are requesting to\s+/i, '');
          title.textContent = caption.charAt(0).toUpperCase() + caption.slice(1);
        }
        var success = Array.from(response.querySelectorAll('.infoMessage')).some(function (message) {
          return /Your command request was successfully submitted to Nagios for processing\./.test(message.textContent);
        });
        if (submitted && success) {
          // All command dialogs refresh the source view. Native Done follows CGI history.
          response.querySelectorAll('a, button, input[type="button"], input[type="submit"]').forEach(function (control) {
            var label = control.tagName === 'INPUT' ? control.value : control.textContent;
            if (/^done$/i.test(label.trim())) control.remove();
          });
          status.textContent = 'Command submitted to Nagios for processing. Refresh the view to see the updated status.';
          dialog.classList.add('is-success'); refresh.hidden = false;
        } else if (submitted) {
          status.textContent = 'Review the Nagios response below; submission has not been confirmed.';
        }
        var pending = false;
        response.querySelectorAll('form').forEach(function (form) {
          form.addEventListener('submit', function (event) {
            if (pending) { event.preventDefault(); return; }
            pending = true; submitted = true;
            status.textContent = 'Submitting command to Nagios…';
          });
        });
      } catch (error) {
        status.textContent = 'Cannot read the command response. Use Open command page below.';
      }
    });
    dialog.addEventListener('close', function () {
      observer.disconnect(); stopSizing(); frame.remove(); dialog.remove(); dialogs.delete(doc);
      doc.dispatchEvent(new doc.defaultView.CustomEvent('nagios:refresh-pause', { detail: false }));
      if (/\.cgi$/.test(doc.location.pathname) && resumeRefresh) {
        var resumed = refreshMeta || doc.createElement('meta');
        resumed.httpEquiv = 'refresh'; resumed.content = resumeRefresh; doc.head.appendChild(resumed);
      }
      if (trigger && trigger.isConnected) trigger.focus();
    }, { once: true });
    doc.body.appendChild(dialog);
    dialog.showModal();
    doc.dispatchEvent(new doc.defaultView.CustomEvent('nagios:refresh-pause', { detail: true }));
    // GET loads the original confirmation page; only its native form can submit.
    frame.src = url.href;
  }

  window.enhanceNagiosCommands = function (frame) {
    try {
      var doc = frame && frame.contentDocument;
      if (!doc || !doc.body) return;
      window.modernizeNagiosCommand(doc, false);
      if (bound.has(doc) || typeof doc.defaultView.HTMLDialogElement === 'undefined') return;
      bound.add(doc);
      doc.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        var link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || link.target === '_blank') return;
        var url = new URL(link.href, doc.location.href);
        if (url.origin !== doc.location.origin || !/\/cmd\.cgi$/.test(url.pathname) ||
            !/^\d+$/.test(url.searchParams.get('cmd_typ') || '') ||
            (url.searchParams.has('cmd_mod') && url.searchParams.get('cmd_mod') !== '1')) return;
        event.preventDefault(); openCommand(doc, url, link);
      });
    } catch (error) { /* Native navigation remains available. */ }
  };
})();

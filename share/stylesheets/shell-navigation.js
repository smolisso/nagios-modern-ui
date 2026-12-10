/* Keep same-origin framed pages addressable without server rewrite rules. */
(function () {
  'use strict';
  var shell = new URL(window.location.href); shell.hash = ''; shell.search = '';
  var base = new URL('./', shell), main, bound = new WeakSet();
  function page(value) {
    try {
      var url = new URL(value, base);
      if (url.origin !== base.origin || url.username || url.password || !url.pathname.startsWith(base.pathname)) return null;
      if (url.pathname === base.pathname || /\/(index|side)\.php$/.test(url.pathname)) return null;
      return url;
    } catch (error) { return null; }
  }
  function route(url) { var target = new URL(shell); target.hash = '/' + url.href.slice(base.href.length); return target; }
  function requested() { return window.location.hash.startsWith('#/') ? page(window.location.hash.slice(2)) : null; }
  function current() { try { return page(main.contentWindow.location.href); } catch (error) { return null; } }
  function mirror(url, push) {
    var target = route(url);
    if (window.location.href === target.href && window.history.state && window.history.state.nagiosRoute === url.href) return;
    window.history[push ? 'pushState' : 'replaceState']({ nagiosRoute: url.href }, '', target.href);
  }
  function display(url) {
    var previous = current();
    if (previous && previous.href === url.href) { if (typeof window.setMainLoading === 'function') window.setMainLoading(false); return; }
    if (previous && previous.pathname === url.pathname && previous.search === url.search) {
      var view = main.contentWindow, old = view.location.href;
      view.history.replaceState(view.history.state, '', url.href);
      view.dispatchEvent(new view.HashChangeEvent('hashchange', { oldURL: old, newURL: url.href }));
      if (!url.hash) view.scrollTo(0, 0);
      else if (!url.hash.startsWith('#log?')) {
        try { var id = decodeURIComponent(url.hash.slice(1)); var anchor = main.contentDocument.getElementById(id) || main.contentDocument.getElementsByName(id)[0]; if (anchor) anchor.scrollIntoView(); } catch (error) { /* An invalid fragment is harmless. */ }
      }
    } else main.contentWindow.location.replace(url.href);
  }
  function navigate(value, push) {
    var url = page(value); if (!url) return false;
    var previous = current();
    var insideLog = previous && previous.pathname === url.pathname && previous.search === url.search && (previous.hash.startsWith('#log?') || url.hash.startsWith('#log?'));
    mirror(url, push !== false && !insideLog); display(url); return true;
  }
  function command(url) { return /\/cmd\.cgi$/.test(url.pathname); }
  function bind(frame) {
    var doc; try { doc = frame.contentDocument; } catch (error) { return; }
    if (!doc || bound.has(doc)) return; bound.add(doc);
    if (frame === main) {
      var history = doc.defaultView.history;
      ['pushState','replaceState'].forEach(function (name) {
        var native = history[name];
        history[name] = function () { var result = native.apply(this, arguments); sync(); return result; };
      });
    }

    doc.addEventListener('click', function (event) {
      if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      var link = event.target.closest && event.target.closest('a[href]');
      if (!link || link.hasAttribute('download')) return;
      var target = link.getAttribute('target') || (doc.querySelector('base[target]') || {}).target || '_self';
      if (target !== 'main' && !(frame === main && (target === '_self' || target === ''))) return;
      var url = page(link.href); if (!url || command(url)) return;
      event.preventDefault(); navigate(url.href, true);
    });
    doc.addEventListener('submit', function (event) {
      if (event.defaultPrevented) return;
      var form = event.target; if (!form || form.tagName !== 'FORM' || form.method.toLowerCase() !== 'get') return;
      var submitter = event.submitter;
      if (submitter && (submitter.hasAttribute('formmethod') || submitter.hasAttribute('formaction') || submitter.hasAttribute('formtarget'))) return;
      var target = form.target || '_self'; if (target !== 'main' && !(frame === main && target === '_self')) return;
      var url = page(form.action); if (!url || command(url)) return;
      var params = new URLSearchParams(); new FormData(form).forEach(function (value, key) { if (typeof value === 'string') params.append(key, value); });
      if (submitter && submitter.name) params.append(submitter.name, submitter.value);
      url.search = params.toString(); event.preventDefault(); navigate(url.href, true);
    });
  }
  function sync() { var url = current(); if (url) mirror(url, false); }
  function restore() { var url = requested(); if (url) display(url); }
  function start() {
    main = document.querySelector('iframe[name="main"]'); if (!main) return;
    window.NagiosNavigation = { navigate: navigate, sync: sync };
    main.addEventListener('load', function () {
      bind(main); sync();
      try { main.contentWindow.addEventListener('hashchange', sync); main.contentWindow.addEventListener('popstate', sync); } catch (error) { /* Cross-origin pages retain native navigation. */ }
    });
    var side = document.querySelector('iframe[name="side"]'); if (side) { side.addEventListener('load', function () { bind(side); }); bind(side); }
    window.addEventListener('popstate', restore); window.addEventListener('hashchange', restore);
    var initial = requested() || page(main.dataset.defaultSrc || 'main.php');
    if (initial) { mirror(initial, false); display(initial); }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();

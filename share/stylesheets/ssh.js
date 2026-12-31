(function () {
  'use strict';
  const form = document.getElementById('connect');
  const login = document.getElementById('login');
  const status = document.getElementById('status');
  const panel = document.getElementById('terminal');
  const disconnect = document.getElementById('disconnect');
  let session, term, observer;
  // Single-flight HTTPS requests preserve keystroke order. Wake immediately
  // on input and back off while idle. Never retry a possibly delivered key.
  function startSession(ticket, size, connected, ended) {
    let pending = '', timer, busy = false, delay = 0;
    const exchange = (values, keepalive = false) => fetch(location.href, {
      method: 'POST', credentials: 'same-origin', redirect: 'error', keepalive,
      headers: {'X-Nagios-SSH': 'exchange'},
      body: new URLSearchParams({ticket, ...values})
    });
    const current = {
      closed: false,
      send(bytes) {
        if (current.closed) return;
        for (const byte of bytes) pending += String.fromCharCode(byte);
        clearTimeout(timer);
        if (!busy) timer = setTimeout(pump, 0);
      },
      close() {
        if (current.closed) return;
        exchange({close: '1'}, true).catch(() => {});
        finish(false);
      }
    };
    function finish(failed) {
      if (current.closed) return;
      clearTimeout(timer);
      current.closed = true;
      ended(failed);
    }
    async function pump() {
      busy = true;
      const input = pending.slice(0, 2048);
      pending = pending.slice(input.length);
      try {
        const response = await exchange({...size(), input: btoa(input)});
        if (!response.ok) return finish(true);
        const frame = await response.json();
        if (current.closed) return;
        if (frame.closed) return finish(frame.failed);
        if (status.dataset.connected !== 'true') connected();
        if (frame.output) term.write(Uint8Array.from(atob(frame.output), c => c.charCodeAt(0)));
        delay = pending || input || frame.output ? 0 : Math.min(500, delay * 2 + 20);
        busy = false;
        timer = setTimeout(pump, delay);
      } catch (error) { finish(true); }
    }
    timer = setTimeout(pump, 0);
    return current;
  }
  function reset(message) {
    if (observer) observer.disconnect();
    if (term) term.dispose();
    disconnect.textContent = 'Disconnect';
    term = null;
    session = null;
    panel.hidden = disconnect.hidden = true;
    form.hidden = false;
    status.dataset.connected = 'false';
    status.textContent = message;
    login.focus();
  }
  disconnect.onclick = () => { if (session && !session.closed) session.close(); else reset('Disconnected'); };
  window.addEventListener('pagehide', disconnect.onclick);
  form.onsubmit = async function (event) {
    event.preventDefault();
    if (form.hidden) return;
    form.hidden = true;
    status.textContent = 'Connecting…';
    try {
      const response = await fetch(location.href, {
        method: 'POST', credentials: 'same-origin', redirect: 'error',
        headers: {'X-Nagios-SSH': 'connect'}, body: new URLSearchParams({login: login.value})
      });
      if (!response.ok) return reset('Access denied or SSH unavailable.');
      const {ticket} = await response.json();
      if (!ticket) return reset('Session unavailable.');
      panel.hidden = disconnect.hidden = false;
      term = new Terminal({fontSize: 14, cursorBlink: true, scrollback: 2000,
        theme: {background:'#10151c',foreground:'#e2e8f0',cursor:'#66dfbd'}});
      const fit = new FitAddon.FitAddon();
      term.loadAddon(fit);
      term.open(panel);
      fit.fit();
      const size = () => ({cols:term.cols, rows:term.rows});
      const connected = () => {
        status.textContent = 'SSH terminal';
        status.dataset.connected = 'true';
        term.focus();
      };
      session = startSession(ticket, size, connected, failed => {
        if (!failed) reset('Disconnected');
        else if (term && status.dataset.connected === 'true') {
          status.textContent = 'Session ended. Review the terminal output.';
          disconnect.textContent = 'Close';
        } else reset('Unable to start the SSH session.');
      });
      const encoder = new TextEncoder();
      term.onData(data => session.send(encoder.encode(data)));
      observer = new ResizeObserver(() => { if (term) fit.fit(); });
      observer.observe(panel);
    } catch (error) {
      if (session) session.close();
      reset('Unable to open the SSH terminal.');
    }
  };
})();

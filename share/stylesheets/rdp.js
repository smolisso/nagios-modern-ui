import RFB from '../vendor/novnc/core/rfb.js';

const form = document.getElementById('connect');
const login = document.getElementById('login');
const password = document.getElementById('password');
const domain = document.getElementById('domain');
const status = document.getElementById('status');
const error = document.getElementById('error');
const desktop = document.getElementById('desktop');
const disconnect = document.getElementById('disconnect');
const fullscreen = document.getElementById('fullscreen');
const pasteRemote = document.getElementById('paste-remote');
const copyRemote = document.getElementById('copy-remote');
const submit = form.querySelector('button');
const certificate = document.getElementById('certificate');
const heading = document.getElementById('cert-heading');
const info = document.getElementById('cert-info');
const details = document.getElementById('cert-details');
const actions = document.getElementById('cert-actions');
const retry = document.getElementById('retry');
const trust = document.getElementById('trust');
let session, connecting = false;

async function post(action, fields, keepalive = false) {
  const response = await fetch(location.href, {
    method: 'POST', credentials: 'same-origin', redirect: 'error', keepalive,
    headers: {'X-Nagios-RDP': action}, body: new URLSearchParams(fields)
  });
  if (!response.ok) {
    const data = await response.json().catch(() => ({}));
    const failure = new Error(data.error || 'Remote desktop unavailable.');
    failure.expired = response.status === 410;
    failure.blocked = response.status === 409 || response.status === 403;
    throw failure;
  }
  return response;
}

function certificatePanel(title, message, blocked = false) {
  form.hidden = true;
  submit.disabled = true;
  form.reset();
  certificate.hidden = false;
  certificate.toggleAttribute('data-blocked', blocked);
  heading.textContent = title;
  info.textContent = message;
  details.hidden = actions.hidden = retry.hidden = true;
  status.textContent = 'Disconnected';
  trust.onclick = null;
}

async function checkCertificate(approval) {
  certificatePanel('Checking certificate…', 'Contacting the remote desktop server.');
  try {
    const result = await (await post(approval ? 'trust' : 'certificate', approval || {})).json();
    if (result.trusted || result.caOnly) {
      certificate.hidden = true;
      form.hidden = false;
      error.hidden = true;
      submit.disabled = false;
      login.focus();
      return;
    }
    const {fingerprint, endpoint} = result;
    if (!/^[a-f0-9]{64}$/.test(fingerprint)) throw new Error('Invalid certificate response.');
    certificatePanel('Verify server identity', 'This is the first connection to this RDP server.');
    document.getElementById('cert-address').textContent = endpoint.replace(/^\[([0-9.]+)\]/, '$1');
    document.getElementById('cert-name').textContent = result.name || '—';
    document.getElementById('cert-expires').textContent = result.expires + ' UTC';
    document.getElementById('cert-pin').textContent = fingerprint.toUpperCase().match(/.{32}/g)
      .map(row => row.match(/.{8}/g).join(' ')).join('\n');
    details.hidden = actions.hidden = false;
    trust.onclick = () => checkCertificate({endpoint, fingerprint});
  } catch (e) {
    certificatePanel('Connection blocked', e.message, true);
    retry.hidden = false;
  }
}

document.getElementById('cancel').onclick = () => {
  certificatePanel('Connection cancelled', 'No Windows credentials were sent.');
  retry.hidden = false;
};
retry.onclick = () => checkCertificate();

function end(message = '', notify = true) {
  const previous = session;
  session = null;
  if (previous) {
    cancelPaste(previous);
    clearTimeout(previous.noticeTimer);
    previous.copyFallback = '';
    if (copyRemote) copyRemote.hidden = true;
    if (pasteRemote) pasteRemote.hidden = true;
    document.getElementById('manual-copy')?.close();
    clearTimeout(previous.timer);
    previous.viewer?.disconnect();
    if (notify) post('exchange', {ticket: previous.ticket, close: '1'}, true).catch(() => {});
  }
  if (document.fullscreenElement) document.exitFullscreen().catch(() => {});
  desktop.replaceChildren();
  form.reset();
  desktop.hidden = disconnect.hidden = fullscreen.hidden = true;
  form.hidden = false;
  status.dataset.connected = 'false';
  status.textContent = 'Disconnected';
  error.hidden = !message;
  error.textContent = message;
  login.focus();
}

function focused(current) {
  return current === session && document.hasFocus() && desktop.contains(document.activeElement);
}

function clipboardNotice(current, message) {
  clearTimeout(current.noticeTimer);
  status.textContent = message;
  current.noticeTimer = setTimeout(() => {
    if (current === session && status.textContent === message) status.textContent = 'Remote Desktop';
  }, 2500);
}

// Only a local Ctrl+C can arm a write. Ignore unsolicited RDP clipboard
// changes, including those received during login or from a background tab.
async function remoteCopy(current, text) {
  if (!focused(current) || performance.now() > current.copyUntil || !text) return;
  current.copyUntil = 0;
  try {
    await navigator.clipboard.writeText(text);
    if (session === current) clipboardNotice(current, 'Copied to PC');
  } catch {
    if (session !== current) return;
    current.copyFallback = text;
    copyRemote.hidden = false;
  }
}

function cancelPaste(current) {
  clearTimeout(current.pasteTimer);
  current.pastePending = null;
}

// noVNC announces clipboard ownership first. Wait until that batch reaches
// the private display before sending the paste shortcut through FreeRDP.
function pasteAfterExchange(current) {
  current.pastePending = null;
  current.pasteTimer = setTimeout(() => {
    if (!focused(current)) return;
    const viewer = current.viewer;
    if (!current.ctrlHeld) viewer.sendKey(0xffe3, 'ControlLeft', true);
    viewer.sendKey(0x76, 'KeyV');
    if (!current.ctrlHeld) viewer.sendKey(0xffe3, 'ControlLeft', false);
  }, 150);
}

function localPaste(current, text) {
  cancelPaste(current);
  current.copyUntil = 0;
  pasteRemote.hidden = true;
  if (!text || text.includes('\0')) {
    clipboardNotice(current, 'Paste plain text only');
    pasteRemote.hidden = false;
    return;
  }
  // Leave room for RFB framing and compression in the 64 KiB input queue.
  if (new TextEncoder().encode(text.replace(/\r\n|\r|\n/g, '\r\n')).length > 49152) {
    clipboardNotice(current, 'Paste up to 48 KiB at a time');
    return;
  }
  status.textContent = 'Remote Desktop';
  current.active = true;
  current.pastePending = Symbol();
  current.viewer.clipboardPasteFrom(text);
}

desktop.addEventListener('keydown', event => {
  const current = session;
  if (!current || !event.isTrusted || !focused(current)) return;
  current.ctrlHeld = event.ctrlKey;
  if (!event.ctrlKey || event.altKey || event.shiftKey || event.metaKey) return;
  const key = event.key.toLowerCase();
  if (key === 'c' && copyRemote) {
    cancelPaste(current);
    current.copyUntil = performance.now() + 2500;
    current.copyFallback = '';
    copyRemote.hidden = true;
    // Leave this keystroke to noVNC so Windows performs the actual copy.
  } else if (key === 'v' && pasteRemote) {
    // Let Chrome dispatch its native paste event instead of having noVNC
    // prevent the default action and immediately paste stale remote data.
    event.stopPropagation();
    if (event.repeat) { event.preventDefault(); return; }
    current.copyUntil = 0;
    cancelPaste(current);
    current.pasteTimer = setTimeout(() => {
      if (focused(current)) pasteRemote.hidden = false;
    }, 500);
  }
}, true);

desktop.addEventListener('keyup', event => {
  if (session) session.ctrlHeld = event.ctrlKey;
}, true);

desktop.addEventListener('paste', event => {
  if (!pasteRemote || !session || !event.isTrusted || !focused(session)) return;
  event.preventDefault();
  localPaste(session, event.clipboardData?.getData('text/plain'));
}, true);

function blurDesktop() {
  if (!session) return;
  session.copyUntil = 0;
  session.ctrlHeld = false;
  cancelPaste(session);
}
desktop.addEventListener('focusout', blurDesktop);
desktop.addEventListener('pointerdown', () => {
  // Do not deliver a delayed paste to another input after the user clicks.
  if (session) cancelPaste(session);
}, true);
window.addEventListener('blur', blurDesktop);

function manualClipboard(paste) {
  const current = session;
  if (!current) return;
  const dialog = document.createElement('dialog');
  dialog.id = 'manual-copy';
  dialog.setAttribute('aria-label', paste ? 'Paste to RDP' : 'Copy remote text');
  const field = document.createElement('textarea');
  field.readOnly = !paste;
  field.spellcheck = false;
  field.value = paste ? '' : current.copyFallback;
  const close = document.createElement('button');
  close.textContent = 'Close';
  close.onclick = () => dialog.close();
  dialog.append(paste ? 'Paste plain text here, then select Paste to RDP.' :
    'Use Ctrl+C or ⌘C to copy the selected text.', field, close);
  if (paste) {
    const send = document.createElement('button');
    send.textContent = 'Paste to RDP';
    send.onclick = () => dialog.close('send');
    dialog.append(send);
  }
  dialog.onclose = () => {
    const text = field.value;
    field.value = '';
    dialog.remove();
    if (session !== current) return;
    if (!paste) {
      current.copyFallback = '';
      copyRemote.hidden = true;
    }
    current.viewer.focus();
    if (paste && dialog.returnValue === 'send') localPaste(current, text);
  };
  document.body.append(dialog);
  dialog.showModal();
  field.focus();
  field.select();
}

if (copyRemote) copyRemote.onclick = () => manualClipboard(false);
if (pasteRemote) pasteRemote.onclick = () => manualClipboard(true);

// noVNC accepts a binary channel. Only one HTTPS exchange is in flight,
// so keyboard, pointer and framebuffer messages stay in order.
function attach(ticket) {
  const current = {ticket, active: false, pending: [], busy: false, copyUntil: 0};
  session = current;
  function wake(delay) {
    clearTimeout(current.timer);
    if (!current.busy) current.timer = setTimeout(pump, delay);
  }
  const channel = {
    binaryType: 'arraybuffer', protocol: '', readyState: 1,
    onopen: null, onmessage: null, onerror: null, onclose: null,
    send(bytes) {
      if (current !== session) return;
      current.pending.push(bytes.slice());
      wake(0);
    },
    close() {
      if (this.readyState === 3) return;
      this.readyState = 3;
      queueMicrotask(() => this.onclose?.({wasClean: true}));
    }
  };
  async function pump() {
    if (session !== current) return;
    current.busy = true;
    try {
      const fields = {ticket};
      if (current.active) {
        fields.active = '1';
        current.active = false;
      }
      const paste = current.pastePending;
      if (current.pending.length) {
        const batch = new Blob(current.pending.splice(0));
        if (batch.size > 65536) throw new Error('Remote desktop input queue is full.');
        const bytes = new Uint8Array(await batch.arrayBuffer());
        let binary = '';
        for (const byte of bytes) binary += String.fromCharCode(byte);
        fields.input = btoa(binary);
      }
      if (session !== current) return;
      const response = await post('exchange', fields);
      const data = await response.arrayBuffer();
      if (session !== current) return;
      if (paste && paste === current.pastePending) pasteAfterExchange(current);
      if (data.byteLength) channel.onmessage({data});
      current.busy = false;
      if (session === current) wake(data.byteLength || current.pending.length ? 0 : 12);
    } catch (e) {
      if (session === current) end(e.message, !e.expired);
    }
  }
  form.hidden = true;
  desktop.hidden = disconnect.hidden = false;
  fullscreen.hidden = !document.fullscreenEnabled;
  const viewer = current.viewer = new RFB(desktop, channel);
  viewer.scaleViewport = true;
  if (copyRemote) viewer.addEventListener('clipboard', event => remoteCopy(current, event.detail.text));
  viewer.addEventListener('connect', () => {
    if (session !== current) return;
    status.dataset.connected = 'true';
    status.textContent = 'Remote Desktop';
    viewer.focus();
  });
  viewer.addEventListener('disconnect', () => {
    if (session === current) end('Remote desktop disconnected.');
  });
  wake(0);
}

for (const name of ['keydown', 'pointermove', 'pointerdown', 'wheel']) {
  desktop.addEventListener(name, () => { if (session) session.active = true; }, true);
}
disconnect.onclick = () => end();
fullscreen.onclick = async () => {
  try {
    if (document.fullscreenElement) await document.exitFullscreen();
    else await document.documentElement.requestFullscreen();
    session?.viewer.focus();
  } catch { status.textContent = 'Full screen unavailable'; }
};
document.addEventListener('fullscreenchange', () => {
  fullscreen.textContent = document.fullscreenElement ? 'Exit full screen' : 'Full screen';
});
window.addEventListener('pagehide', () => { if (session) end(); form.reset(); });
window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
form.onsubmit = async event => {
  event.preventDefault();
  if (form.hidden || connecting || session) return;
  connecting = true;
  submit.disabled = true;
  status.textContent = 'Connecting…';
  error.hidden = true;
  try {
    const request = post('connect', {login: login.value, domain: domain.value, password: password.value});
    form.reset();
    const {ticket} = await (await request).json();
    if (!ticket) throw new Error('Session unavailable.');
    attach(ticket);
  } catch (e) {
    if (e.blocked) {
      certificatePanel('Connection blocked', e.message, true);
      retry.hidden = false;
    } else end(e.message);
  } finally {
    connecting = false;
    submit.disabled = false;
  }
};
checkCertificate();

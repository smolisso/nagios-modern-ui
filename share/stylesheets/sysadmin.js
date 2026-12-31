(function () {
    'use strict';
    const remote = document.currentScript.hasAttribute('data-remote');
    const side = document.querySelector('iframe[name=side]');
    const main = document.querySelector('iframe[name=main]');
    const dialog = document.getElementById('sysadmin-dialog');
    const form = dialog?.querySelector('form');
    const error = document.getElementById('sysadmin-error');
    const indicator = document.getElementById('sysadmin-indicator');
    const exit = document.getElementById('sysadmin-exit');
    const channel = window.BroadcastChannel ? new BroadcastChannel('nagios-sysadmin') : null;
    let active = false;
    let available = false;
    let busy = false;
    let generation = 0;
    let timer;
    let pendingInput;
    let lastSent = 0;
    let interval = 15000;

    // Send no input contents. Ignore script events, frame reloads and protocol traffic.
    function activity(event) {
        if (!active || busy || !event.isTrusted || document.hidden) return;
        if (event.type === 'pointermove' && !event.movementX && !event.movementY) return;
        const now = Date.now();
        clearTimeout(pendingInput);
        const send = () => {
            // A timer suspended in a background tab must not count as fresh input.
            if (!active || busy || Date.now() - now > 1500) return;
            lastSent = Date.now();
            sync(true);
        };
        // Report the first event, sustained input at intervals, and the end of a burst.
        if (now - lastSent >= interval) send();
        else pendingInput = setTimeout(send, Math.min(500, interval));
    }

    const watched = new WeakSet();
    function watch(doc) {
        if (!doc || watched.has(doc)) return;
        watched.add(doc);
        for (const type of ['pointerdown', 'pointermove', 'wheel', 'keydown', 'touchmove', 'paste']) {
            doc.addEventListener(type, activity, { capture: true, passive: true });
        }
        // Events do not bubble out of the Nagios frames or command dialogs.
        doc.addEventListener('load', event => {
            if (event.target.tagName === 'IFRAME') watch(event.target.contentDocument);
        }, true);
        doc.querySelectorAll('iframe').forEach(frame => watch(frame.contentDocument));
    }

    function duration(seconds) {
        const [size, unit] = seconds % 3600 === 0 ? [3600, 'hour'] :
            seconds % 60 === 0 ? [60, 'minute'] : [1, 'second'];
        return (seconds / size) + ' ' + unit + (seconds === size ? '' : 's');
    }

    function updateMenu() {
        const button = side.contentDocument?.getElementById('sysadmin-toggle');
        if (!button) return;
        button.parentElement.hidden = !available;
        button.setAttribute('aria-pressed', String(active));
        button.title = active ? 'Exit Sysadmin mode' : 'Sysadmin mode';
        button.setAttribute('aria-label', button.title);
        button.querySelector('span').textContent = button.title;
        button.onclick = () => {
            if (busy) return;
            if (active) return change('lock');
            if (side.classList.contains('sidebar-open')) window.toggleSidebar();
            error.hidden = true;
            dialog.showModal();
        };
    }

    function render(state) {
        clearTimeout(timer);
        const changed = active !== state.active;
        active = state.active;
        if (!active) clearTimeout(pendingInput);
        if (state.idle_seconds) interval = Math.min(15000, state.idle_seconds * 250);
        if (remote) return;
        if (state.idle_seconds && state.max_seconds) {
            document.getElementById('sysadmin-description').textContent =
                'Unlock SSH and RDP on permitted hosts. Access locks after ' +
                duration(state.idle_seconds) + ' of inactivity or ' + duration(state.max_seconds) + ' in total.';
        }
        indicator.hidden = !active;
        indicator.parentElement.classList.toggle('sysadmin-on', active);
        document.getElementById('sysadmin-name').textContent = state.operator || '';
        updateMenu();
        if (active) {
            if (dialog.open) dialog.close();
            timer = setTimeout(sync, Math.min(30, Math.max(1, state.remaining)) * 1000);
        }
        // Only refresh the Host Information view. Never resubmit a command form.
        if (changed) {
            try {
                const url = new URL(main.contentWindow.location.href);
                if (url.pathname.endsWith('/extinfo.cgi') && url.searchParams.get('type') === '1')
                    main.contentWindow.location.reload();
            } catch (_) { /* Unrelated cross-origin frame. */ }
        }
    }

    async function request(body) {
        const response = await fetch('sysadmin.php', {
            credentials: 'same-origin', cache: 'no-store', redirect: 'error',
            method: body ? 'POST' : 'GET', body,
            headers: { 'X-Nagios-Sysadmin': '1' }
        });
        if (!body && response.status === 403) return { available: false, active: false };
        const data = await response.json();
        if (!response.ok || typeof data.active !== 'boolean') throw new Error(data.error || 'Sysadmin mode unavailable.');
        return data;
    }

    async function sync(input = false) {
        if (busy) return;
        const id = ++generation;
        try {
            const state = await request(input === true ? new URLSearchParams({ action: 'activity' }) : undefined);
            if (id !== generation) return;
            available = state.available !== false;
            render(state);
        } catch (_) {
            // A failed status request is not confirmation of logout.
            if (id === generation && active) {
                if (!remote) document.getElementById('sysadmin-name').textContent = 'Status unavailable';
                clearTimeout(timer);
                timer = setTimeout(sync, 5000);
            }
        }
    }

    async function change(action) {
        if (busy) return;
        busy = true;
        generation++;
        const body = new URLSearchParams(action === 'unlock' ? new FormData(form) : undefined);
        body.set('action', action);
        error.hidden = true;
        exit.disabled = true;
        form.querySelectorAll('button').forEach(button => button.disabled = true);
        try {
            const state = await request(body);
            dialog.close();
            render(state);
            channel?.postMessage('changed');
        } catch (e) {
            if (action === 'lock') {
                document.getElementById('sysadmin-name').textContent = 'Exit failed. Try again.';
                timer = setTimeout(sync, 5000);
            } else {
                form.elements.password.value = '';
                form.elements.password.focus();
                error.textContent = e.message;
                error.hidden = false;
            }
        } finally {
            busy = false;
            exit.disabled = false;
            form.querySelectorAll('button').forEach(button => button.disabled = false);
        }
    }

    watch(document);
    if (channel) channel.onmessage = () => sync();
    window.addEventListener('pageshow', event => { if (event.persisted) sync(); });
    document.addEventListener('visibilitychange', () => { if (!document.hidden && available) sync(); });
    sync();
    if (remote) return;

    form.addEventListener('submit', event => { event.preventDefault(); change('unlock'); });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    dialog.addEventListener('close', () => form.reset());
    document.getElementById('sysadmin-cancel').onclick = () => dialog.close();
    exit.onclick = () => change('lock');
    side.addEventListener('load', updateMenu);
})();

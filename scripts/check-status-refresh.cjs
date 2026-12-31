// Run with node scripts/check-status-refresh.cjs. Exercise the real dashboard
// entry point with no chart data and a controllable frame clock.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/../share/stylesheets/status-sort.js', 'utf8');

function dashboard(manageRefresh, skew = 0) {
  let elapsed = 250, tick, reloads = 0;
  const nodes = {};
  const view = {
    location: { href: 'https://nagios.test/nagios/live.php', reload() { reloads++; } },
    performance: { now: () => elapsed, timeOrigin: Date.now() - elapsed + skew },
    setInterval(fn, delay) { assert.equal(delay, 1000); tick = fn; return 1; },
    clearInterval(id) { assert.equal(id, 1); tick = null; }
  };
  function element() {
    return {
      classList: { contains: () => false, toggle() {} }, style: {},
      setAttribute() {},
      addEventListener(name, fn) { this[name] = fn; },
      appendChild(child) {
        if (child.className) nodes[child.className] = child;
        this.firstChild ||= child;
      }
    };
  }
  const doc = view.document = Object.assign(element(), {
    defaultView: view, location: view.location, body: element(),
    getElementById: () => null, querySelector: () => null,
    createElement: () => Object.assign(element(), { ownerDocument: doc }), createTextNode: nodeValue => ({ nodeValue })
  });
  vm.runInNewContext(source, { window: view, document: doc, URL });
  view.mountNagiosStatusDashboard({ title: element(), refreshSeconds: 30, manageRefresh });
  return {
    advance(ms) { elapsed += ms; if (tick) tick(); },
    pause(detail) { doc['nagios:refresh-pause']({ detail }); },
    refresh() { nodes['status-refresh-button'].click(); },
    get label() { return nodes['status-refresh-remaining'].firstChild.nodeValue; },
    get reloads() { return reloads; }
  };
}

// A stale time origin must neither loop at load nor delay the next refresh.
for (const skew of [-48870000, 0, 48870000]) {
  const live = dashboard(true, skew);
  assert.equal(live.label, '00:30');
  assert.equal(live.reloads, 0);
  live.advance(29000);
  assert.equal(live.label, '00:01');
  live.pause(true);
  live.advance(60000);
  assert.equal(live.reloads, 0);
  live.pause(false);
  assert.equal(live.label, '00:30');
  live.advance(30000);
  live.advance(1000);
  assert.equal(live.reloads, 1);
}

const native = dashboard(false);
native.advance(31000);
assert.equal(native.reloads, 0, 'Only the CGI should trigger its automatic refresh');
native.refresh();
native.advance(1000);
assert.equal(native.reloads, 1);
console.log('Status refresh checks passed');

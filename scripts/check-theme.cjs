// Run with node scripts/check-theme.cjs. No browser or external modules required.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(__dirname + '/../share/stylesheets/theme.js', 'utf8');

function page(storage, light, legacy = false) {
  const events = [];
  const query = { matches: light };
  if (legacy) query.addListener = fn => { query.change = fn; };
  else query.addEventListener = (name, fn) => { query[name] = fn; };
  const root = {
    classList: { add() {}, remove() {} },
    setAttribute(name, value) { this[name] = value; }
  };
  const window = {
    matchMedia: light === undefined ? undefined : () => query,
    get localStorage() {
      if (!storage) throw Error('Storage disabled');
      return {
        getItem: key => storage.get(key),
        removeItem: key => storage.delete(key),
        setItem: (key, value) => storage.set(key, value)
      };
    },
    dispatchEvent: event => events.push(event.detail.mode),
    addEventListener(name, fn) { this[name] = fn; }
  };
  vm.runInNewContext(source, {
    window, document: { documentElement: root },
    CustomEvent: class { constructor(name, options) { this.detail = options.detail; } }
  });
  const api = window.NagiosTheme;
  return {
    api, events,
    device(value) { query.matches = value; query.change(); },
    sync(key) { window.storage({ key }); },
    expect(mode, theme) {
      assert.equal(api.getMode(), mode);
      assert.equal(api.getTheme(), theme);
      assert.equal(root['data-theme'], theme);
    }
  };
}

for (const light of [true, false]) {
  const fixed = light ? 'light' : 'dark';
  const other = light ? 'dark' : 'light';
  const storage = new Map();
  const first = page(storage, light);
  const second = page(storage, light);
  first.expect('system', fixed);
  first.api.setTheme(fixed);
  first.device(!light);
  first.expect(fixed, fixed);
  assert.deepEqual(first.events, [fixed]);
  page(storage, !light).expect(fixed, fixed);
  second.sync('nagios.theme');
  second.device(!light);
  second.expect(fixed, fixed);
  first.api.setTheme('system');
  assert.equal(storage.size, 0);
  second.sync('theme');
  second.expect('system', other);
  first.device(light);
  first.expect('system', fixed);
  const blocked = page(null, light);
  blocked.api.setTheme(fixed);
  blocked.device(!light);
  blocked.expect(fixed, fixed);
  const legacy = page(new Map([['theme', fixed]]), !light, true);
  legacy.expect(fixed, fixed);
  legacy.api.setTheme('system');
  legacy.device(light);
  legacy.expect('system', fixed);
}
const fallback = page(new Map());
fallback.expect('system', 'dark');
fallback.api.toggleTheme();
fallback.expect('light', 'light');
console.log('Theme mode checks passed');

(function () {
  'use strict';

  var STORAGE_KEY = 'nagios.theme';
  var LEGACY_KEY = 'theme';
  var VALID_THEMES = {
    dark: true,
    light: true
  };
  var deviceQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: light)') : null;
  var currentTheme = 'dark';

  function deviceTheme() {
    return deviceQuery && deviceQuery.matches ? 'light' : 'dark';
  }

  function normalizeTheme(theme) {
    return VALID_THEMES[theme] ? theme : deviceTheme();
  }

  function readStoredTheme() {
    try {
      var stored = window.localStorage.getItem(STORAGE_KEY) || window.localStorage.getItem(LEGACY_KEY);
      return normalizeTheme(stored);
    } catch (e) {
      return deviceTheme();
    }
  }

  // A choice is only stored while it differs from the device theme, so picking
  // the device theme again goes back to following the device.
  function storeTheme(theme) {
    try {
      if (theme === deviceTheme()) {
        window.localStorage.removeItem(STORAGE_KEY);
        window.localStorage.removeItem(LEGACY_KEY);
      } else {
        window.localStorage.setItem(STORAGE_KEY, theme);
        window.localStorage.setItem(LEGACY_KEY, theme);
      }
    } catch (e) {
      // Storage might be unavailable (privacy mode, policy restrictions).
    }
  }

  function applyThemeToRoot(root, theme) {
    if (!root) {
      return;
    }

    root.classList.remove('dark', 'light');
    root.classList.add(theme);
    root.setAttribute('data-theme', theme);
  }

  function notifyThemeChange(theme) {
    try {
      window.dispatchEvent(new CustomEvent('nagios-theme-change', { detail: { theme: theme } }));
    } catch (e) {
      // Ignore event dispatch issues on older browsers.
    }
  }

  function applyTheme(theme, options) {
    options = options || {};
    var persist = options.persist !== false;
    var notify = options.notify !== false;
    currentTheme = normalizeTheme(theme);

    applyThemeToRoot(document.documentElement, currentTheme);

    if (persist) {
      storeTheme(currentTheme);
    }

    if (notify) {
      notifyThemeChange(currentTheme);
    }

    return currentTheme;
  }

  currentTheme = readStoredTheme();
  applyThemeToRoot(document.documentElement, currentTheme);

  window.NagiosTheme = {
    getTheme: function () {
      return currentTheme;
    },
    setTheme: function (theme) {
      return applyTheme(theme, { persist: true, notify: true });
    },
    applyTheme: function (theme) {
      return applyTheme(theme, { persist: false, notify: false });
    },
    toggleTheme: function () {
      var nextTheme = currentTheme === 'dark' ? 'light' : 'dark';
      return applyTheme(nextTheme, { persist: true, notify: true });
    }
  };

  window.addEventListener('storage', function (event) {
    if (event.key !== STORAGE_KEY && event.key !== LEGACY_KEY) {
      return;
    }

    applyTheme(event.newValue, { persist: false, notify: true });
  });

  function onDeviceChange() {
    applyTheme(readStoredTheme(), { persist: false, notify: true });
  }

  if (deviceQuery) {
    if (deviceQuery.addEventListener) {
      deviceQuery.addEventListener('change', onDeviceChange);
    } else if (deviceQuery.addListener) {
      deviceQuery.addListener(onDeviceChange);
    }
  }
})();

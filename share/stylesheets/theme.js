(function () {
  'use strict';

  var STORAGE_KEY = 'nagios.theme';
  var LEGACY_KEY = 'theme';
  var deviceQuery = window.matchMedia ? window.matchMedia('(prefers-color-scheme: light)') : null;
  var currentMode = readStoredMode();
  var currentTheme;

  function normalizeMode(mode) {
    return mode === 'dark' || mode === 'light' ? mode : 'system';
  }

  function readStoredMode() {
    try {
      return normalizeMode(window.localStorage.getItem(STORAGE_KEY) || window.localStorage.getItem(LEGACY_KEY));
    } catch (e) {
      return 'system';
    }
  }

  function storeMode(mode) {
    try {
      // An absent preference also means System for older installations.
      if (mode === 'system') {
        window.localStorage.removeItem(STORAGE_KEY);
        window.localStorage.removeItem(LEGACY_KEY);
      } else {
        window.localStorage.setItem(STORAGE_KEY, mode);
        window.localStorage.setItem(LEGACY_KEY, mode);
      }
    } catch (e) {
      // Keep the selection in memory when storage is unavailable.
    }
  }

  function applyMode(mode, notify) {
    mode = normalizeMode(mode);
    var theme = mode === 'system' ? (deviceQuery && deviceQuery.matches ? 'light' : 'dark') : mode;
    var changed = mode !== currentMode || theme !== currentTheme;
    currentMode = mode;
    if (theme !== currentTheme) {
      currentTheme = theme;
      var root = document.documentElement;
      root.classList.remove('dark', 'light');
      root.classList.add(theme);
      root.setAttribute('data-theme', theme);
    }
    if (notify && changed) {
      try {
        window.dispatchEvent(new CustomEvent('nagios-theme-change', { detail: { theme: theme, mode: mode } }));
      } catch (e) {
        // Older browsers may not support CustomEvent.
      }
    }
    return theme;
  }

  function setTheme(mode) {
    mode = normalizeMode(mode);
    storeMode(mode);
    return applyMode(mode, true);
  }

  applyMode(currentMode, false);
  window.NagiosTheme = {
    getMode: function () { return currentMode; },
    getTheme: function () { return currentTheme; },
    setTheme: setTheme,
    applyTheme: function (mode) { return applyMode(mode, false); },
    toggleTheme: function () {
      return setTheme(currentTheme === 'dark' ? 'light' : 'dark');
    }
  };

  window.addEventListener('storage', function (event) {
    if (event.key === STORAGE_KEY || event.key === LEGACY_KEY || event.key === null) {
      applyMode(readStoredMode(), true);
    }
  });

  function onDeviceChange() {
    if (currentMode === 'system') applyMode('system', true);
  }

  if (deviceQuery) {
    if (deviceQuery.addEventListener) {
      deviceQuery.addEventListener('change', onDeviceChange);
    } else if (deviceQuery.addListener) {
      deviceQuery.addListener(onDeviceChange);
    }
  }
})();

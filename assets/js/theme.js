/* SlopeGuard Theme Manager — Light / Dark (localStorage + prefers-color-scheme) */
(function () {
  const STORAGE_KEY = 'sg-theme';

  function getPreferredTheme() {
    try {
      const saved = localStorage.getItem(STORAGE_KEY);
      if (saved === 'light' || saved === 'dark') return saved;
    } catch (_) {}
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches
      ? 'dark'
      : 'light';
  }

  function applyTheme(theme, persist) {
    document.documentElement.setAttribute('data-theme', theme);
    if (persist) {
      try { localStorage.setItem(STORAGE_KEY, theme); } catch (_) {}
    }

    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
      meta.setAttribute('content', theme === 'dark' ? '#071314' : '#0d2a2b');
    }

    document.querySelectorAll('[data-theme-toggle]').forEach(btn => {
      const next = theme === 'dark' ? 'light' : 'dark';
      btn.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
      btn.setAttribute('aria-label', `Switch to ${next} mode`);
      btn.setAttribute('title', `Switch to ${next} mode`);
    });

    /* Swap auto-themed logo marks (e.g. login mobile card or light/dark headers) */
    document.querySelectorAll('img[data-logo-light][data-logo-dark]').forEach(img => {
      img.src = theme === 'dark' ? img.dataset.logoDark : img.dataset.logoLight;
    });

    window.dispatchEvent(new CustomEvent('sg-theme-change', { detail: { theme } }));
  }

  /* Apply immediately on script execution */
  applyTheme(getPreferredTheme(), false);

  document.addEventListener('DOMContentLoaded', () => {
    applyTheme(getPreferredTheme(), false);

    document.querySelectorAll('[data-theme-toggle]').forEach(btn => {
      btn.addEventListener('click', () => {
        const current = document.documentElement.getAttribute('data-theme') || getPreferredTheme();
        applyTheme(current === 'dark' ? 'light' : 'dark', true);
      });
    });
  });

  if (window.matchMedia) {
    const mq = window.matchMedia('(prefers-color-scheme: dark)');
    const onChange = (e) => {
      try {
        if (localStorage.getItem(STORAGE_KEY)) return;
      } catch (_) {}
      applyTheme(e.matches ? 'dark' : 'light', false);
    };
    if (mq.addEventListener) mq.addEventListener('change', onChange);
  }

  window.SlopeGuardTheme = {
    get: () => document.documentElement.getAttribute('data-theme') || getPreferredTheme(),
    set: (theme) => applyTheme(theme, true),
    toggle: () => {
      const cur = document.documentElement.getAttribute('data-theme') || getPreferredTheme();
      applyTheme(cur === 'dark' ? 'light' : 'dark', true);
    }
  };
})();

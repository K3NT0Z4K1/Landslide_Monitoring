/* SlopeGuard — Shared App Shell (Clock, Timed Hover Rail, Pinned Mode, Mobile Drawer) */
(function () {
  const PIN_KEY    = 'sg-sidebar-pinned';
  const OPEN_DELAY = 45;
  const CLOSE_DELAY = 150;

  let openTimer  = null;
  let closeTimer = null;

  function isDesktopRailMode() {
    return window.matchMedia('(min-width: 961px) and (hover: hover) and (pointer: fine)').matches;
  }

  function updateClock() {
    const el = document.getElementById('clock');
    if (el) el.textContent = new Date().toTimeString().slice(0, 8);
  }

  function isPinned() {
    return document.documentElement.classList.contains('sg-sidebar-pinned');
  }

  function applyPinned(pinned) {
    document.documentElement.classList.toggle('sg-sidebar-pinned', pinned);
    const btn = document.getElementById('sidebarPinBtn');
    if (btn) {
      btn.setAttribute('aria-pressed', pinned ? 'true' : 'false');
      btn.setAttribute('aria-label', pinned ? 'Unpin sidebar' : 'Pin sidebar open');
      btn.title = pinned ? 'Unpin sidebar (return to auto rail)' : 'Pin sidebar open';
    }
    const sidebar = document.getElementById('sidebar');
    if (sidebar && !pinned) {
      sidebar.classList.remove('is-expanded');
    }
  }

  window.toggleSidebar = function () {
    const sidebar  = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar || !backdrop) return;
    const isOpen = sidebar.classList.toggle('open');
    backdrop.classList.toggle('open', isOpen);
    document.body.classList.toggle('drawer-open', isOpen);
    const hb = document.querySelector('.topbar-hamburger');
    if (hb) hb.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    if (typeof window.disableMapInteraction === 'function' && typeof window.enableMapInteraction === 'function') {
      isOpen ? window.disableMapInteraction() : window.enableMapInteraction();
    }
  };

  window.closeSidebar = function () {
    const sidebar  = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (sidebar) sidebar.classList.remove('open');
    if (backdrop) backdrop.classList.remove('open');
    document.body.classList.remove('drawer-open');
    const hb = document.querySelector('.topbar-hamburger');
    if (hb) hb.setAttribute('aria-expanded', 'false');
    if (typeof window.enableMapInteraction === 'function') {
      window.enableMapInteraction();
    }
  };

  document.addEventListener('DOMContentLoaded', () => {
    updateClock();
    setInterval(updateClock, 1000);

    try {
      if (localStorage.getItem(PIN_KEY) === '1') {
        applyPinned(true);
      } else {
        applyPinned(false);
      }
    } catch (_) {}

    const sidebar = document.getElementById('sidebar');
    const pinBtn  = document.getElementById('sidebarPinBtn');

    if (pinBtn) {
      pinBtn.addEventListener('click', () => {
        const next = !isPinned();
        applyPinned(next);
        try { localStorage.setItem(PIN_KEY, next ? '1' : '0'); } catch (_) {}
      });
    }

    if (sidebar) {
      sidebar.addEventListener('mouseenter', () => {
        if (!isDesktopRailMode() || isPinned()) return;
        sidebar.classList.remove('is-escape-collapsed');
        clearTimeout(closeTimer);
        clearTimeout(openTimer);
        openTimer = setTimeout(() => {
          sidebar.classList.add('is-expanded');
        }, OPEN_DELAY);
      });

      sidebar.addEventListener('mouseleave', () => {
        clearTimeout(openTimer);
        clearTimeout(closeTimer);
        sidebar.classList.remove('is-escape-collapsed');
        if (!isDesktopRailMode() || isPinned()) return;
        closeTimer = setTimeout(() => {
          sidebar.classList.remove('is-expanded');
        }, CLOSE_DELAY);
      });

      sidebar.addEventListener('focusin', () => {
        if (!isDesktopRailMode()) return;
        sidebar.classList.remove('is-escape-collapsed');
      });

      sidebar.addEventListener('focusout', (e) => {
        if (!sidebar.contains(e.relatedTarget)) {
          sidebar.classList.remove('is-escape-collapsed');
        }
      });
    }

    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      if (sidebar && sidebar.classList.contains('open')) {
        window.closeSidebar();
        return;
      }
      if (sidebar && isDesktopRailMode() && !isPinned()) {
        clearTimeout(openTimer);
        clearTimeout(closeTimer);
        sidebar.classList.remove('is-expanded');
        sidebar.classList.add('is-escape-collapsed');
        if (sidebar.contains(document.activeElement)) {
          document.activeElement.blur();
        }
      }
    });
  });
})();

/* SlopeGuard — Shared App Shell (Clock, Timed Hover Rail, Pinned Mode, Mobile Drawer) */
(function () {
  const PIN_KEY     = 'sg-sidebar-pinned';
  const RAIL_QUERY  = '(min-width: 961px) and (hover: hover) and (pointer: fine)';
  const OPEN_DELAY  = 45;
  const CLOSE_DELAY = 150;

  let openTimer  = null;
  let closeTimer = null;

  const railMql = window.matchMedia ? window.matchMedia(RAIL_QUERY) : null;

  function isDesktopRailMode() {
    return railMql ? railMql.matches : window.innerWidth > 960;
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

  function getFocusableInSidebar(sidebar) {
    if (!sidebar) return [];
    return Array.from(
      sidebar.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])')
    ).filter((el) => el.offsetParent !== null);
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
    if (isOpen) {
      const target = sidebar.querySelector('.sidebar-nav .nav-item') || getFocusableInSidebar(sidebar)[0];
      if (target) target.focus({ preventScroll: true });
    } else if (hb) {
      hb.focus({ preventScroll: true });
    }
  };

  window.closeSidebar = function (restoreFocus) {
    const sidebar  = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const wasOpen  = !!(sidebar && sidebar.classList.contains('open'));
    if (sidebar) sidebar.classList.remove('open');
    if (backdrop) backdrop.classList.remove('open');
    document.body.classList.remove('drawer-open');
    const hb = document.querySelector('.topbar-hamburger');
    if (hb) hb.setAttribute('aria-expanded', 'false');
    if (typeof window.enableMapInteraction === 'function') {
      window.enableMapInteraction();
    }
    if (wasOpen && restoreFocus !== false && !isDesktopRailMode() && hb) {
      hb.focus({ preventScroll: true });
    }
  };

  document.addEventListener('DOMContentLoaded', () => {
    updateClock();
    setInterval(updateClock, 1000);

    try {
      applyPinned(localStorage.getItem(PIN_KEY) === '1');
    } catch (_) {}

    const sidebar  = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const pinBtn   = document.getElementById('sidebarPinBtn');

    if (backdrop) {
      backdrop.addEventListener('click', () => window.closeSidebar(true));
    }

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

      const navLinks = sidebar.querySelectorAll('.sidebar-nav a');
      navLinks.forEach((link) => {
        link.addEventListener('click', () => {
          if (!isDesktopRailMode() && sidebar.classList.contains('open')) {
            window.closeSidebar(false);
          }
        });
      });
    }

    if (railMql) {
      const handleModeChange = (e) => {
        clearTimeout(openTimer);
        clearTimeout(closeTimer);
        if (e.matches) {
          window.closeSidebar(false);
        } else if (sidebar) {
          sidebar.classList.remove('is-expanded', 'is-escape-collapsed');
        }
      };
      if (railMql.addEventListener) {
        railMql.addEventListener('change', handleModeChange);
      } else if (railMql.addListener) {
        railMql.addListener(handleModeChange);
      }
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Tab' && sidebar && sidebar.classList.contains('open') && !isDesktopRailMode()) {
        const focusables = getFocusableInSidebar(sidebar);
        if (focusables.length === 0) return;
        const first = focusables[0];
        const last  = focusables[focusables.length - 1];
        if (e.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && (document.activeElement === last || !sidebar.contains(document.activeElement))) {
          e.preventDefault();
          first.focus();
        }
        return;
      }

      if (e.key !== 'Escape') return;
      if (sidebar && sidebar.classList.contains('open')) {
        window.closeSidebar(true);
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

/* SlopeGuard — Shared App Shell (Clock + Mobile/Collapsed Sidebar) */
(function () {
  const COLLAPSE_KEY = 'sg-sidebar-collapsed';

  function updateClock() {
    const el = document.getElementById('clock');
    if (el) el.textContent = new Date().toTimeString().slice(0, 8);
  }

  function applyCollapsed(collapsed) {
    const sidebar = document.getElementById('sidebar');
    if (!sidebar) return;
    sidebar.classList.toggle('sidebar--collapsed', collapsed);
    document.body.classList.toggle('has-collapsed-sidebar', collapsed);
    const btn = document.getElementById('sidebarCollapseBtn');
    if (btn) {
      btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
      btn.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    }
  }

  window.toggleSidebar = function () {
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (!sidebar || !backdrop) return;
    const isOpen = sidebar.classList.toggle('open');
    backdrop.classList.toggle('open', isOpen);
    const hb = document.querySelector('.topbar-hamburger');
    if (hb) hb.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    if (typeof window.disableMapInteraction === 'function' && typeof window.enableMapInteraction === 'function') {
      isOpen ? window.disableMapInteraction() : window.enableMapInteraction();
    }
  };

  window.closeSidebar = function () {
    const sidebar = document.getElementById('sidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    if (sidebar) sidebar.classList.remove('open');
    if (backdrop) backdrop.classList.remove('open');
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
      if (localStorage.getItem(COLLAPSE_KEY) === '1') applyCollapsed(true);
    } catch (_) {}

    const collapseBtn = document.getElementById('sidebarCollapseBtn');
    if (collapseBtn) {
      collapseBtn.addEventListener('click', () => {
        const sidebar = document.getElementById('sidebar');
        const next = !(sidebar && sidebar.classList.contains('sidebar--collapsed'));
        applyCollapsed(next);
        try { localStorage.setItem(COLLAPSE_KEY, next ? '1' : '0'); } catch (_) {}
      });
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') window.closeSidebar();
    });
  });
})();

function tok(name, fallback) {
  const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  return v || fallback;
}

function escapeHtml(val) {
  return String(val ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function getRiskMeta() {
  return window.SLOPEGUARD_RISK_META || { levels: {}, by_code: {}, offline: { icon: 'status-offline', pin: 'pin-offline', badge_label: 'Offline' } };
}

function resolveNodeLevel(alert, status) {
  const meta = getRiskMeta();
  if (String(status).toUpperCase() === 'OFFLINE') {
    return { ...(meta.offline || {}), isOffline: true, level: 0, badge_label: 'Offline', pin: 'pin-offline', icon: 'status-offline', bg_token: '--offline-bg', color_token: '--offline', accent_token: '--offline-accent' };
  }
  const key = String(alert || 'SAFE').toUpperCase();
  const lvl = (meta.by_code && meta.by_code[key]) || (meta.levels && meta.levels[1]) || {
    level: 1, badge_label: 'Level 1 · Low', pin: 'pin-safe', icon: 'status-safe', bg_token: '--ok-bg', color_token: '--ok', accent_token: '--ok-accent'
  };
  return { ...lvl, isOffline: false };
}

/* Centered on seeded Manolo Fortich sensor nodes (db/slopeguard.sql) */
const map = L.map('map', { zoomControl: true }).setView([8.2495, 124.7541], 16);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution: '&copy; <a href="https://www.openstreetmap.org/">OpenStreetMap</a> contributors',
  maxZoom: 19
}).addTo(map);

let nodeLayer = L.layerGroup().addTo(map);

function makePinIcon(pinName) {
  return L.icon({
    iconUrl: `../assets/img/pins/${pinName}.svg`,
    iconSize: [32, 38],
    iconAnchor: [16, 36],
    popupAnchor: [0, -32]
  });
}

function loadNodes() {
  if (document.hidden) return;
  fetch('../api/get_nodes.php')
    .then(r => {
      if (r.status === 401) {
        window.location.href = '../auth/login.php?expired=1';
        return null;
      }
      return r.json();
    })
    .then(nodes => {
      if (!Array.isArray(nodes)) return;
      nodeLayer.clearLayers();
      const titleColor = tok('--text', '#051414');
      const subColor   = tok('--text2', '#0e3d3e');

      nodes.forEach(node => {
        const alertVal  = node.alert || 'SAFE';
        const statusVal = node.status || 'OFFLINE';
        const info      = resolveNodeLevel(alertVal, statusVal);

        if (!info.isOffline && info.level >= 2) {
          const haloColor = tok(info.accent_token, '#eab308');
          L.circleMarker([node.latitude, node.longitude], {
            radius: 22,
            color: haloColor,
            fillColor: haloColor,
            fillOpacity: 0.12,
            weight: 2,
            opacity: 0.55
          }).addTo(nodeLayer);
        }

        const marker = L.marker([node.latitude, node.longitude], {
          icon: makePinIcon(info.pin),
          title: String(node.node_name || 'Sensor Node'),
          alt: `${node.node_name || 'Sensor Node'} (${statusVal}, ${info.badge_label})`
        }).addTo(nodeLayer);

        const safeName     = escapeHtml(node.node_name || ('Node ' + node.id));
        const safeLocation = escapeHtml(node.location || 'Unknown');
        const safeStatus   = escapeHtml(statusVal);
        const safeBadge    = escapeHtml(info.badge_label);
        const badgeStyle   = `background:${tok(info.bg_token, '#e0f7f7')};color:${tok(info.color_token, '#0b6e6f')};`;

        marker.bindPopup(`
          <div style="font-family:var(--font-sans);min-width:205px;padding:2px 0">
            <div style="display:flex;align-items:center;gap:6px;font-weight:600;font-size:14px;color:${titleColor};margin-bottom:8px">
              <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-node"></use></svg>
              <span>${safeName}</span>
            </div>
            <div style="font-size:12.5px;color:${subColor};margin-bottom:3px">Location: ${safeLocation}</div>
            <div style="font-size:12.5px;color:${subColor};margin-bottom:10px">Link: ${safeStatus}</div>
            <span style="display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;${badgeStyle}">
              <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#${escapeHtml(info.icon)}"></use></svg>
              ${safeBadge}
            </span>
          </div>`, { maxWidth: 250 });
      });
    })
    .catch(e => console.error(e));
}

const legend = L.control({ position: 'bottomright' });
legend.onAdd = function () {
  const meta   = getRiskMeta();
  const levels = Object.values(meta.levels || {});
  const rowsHtml = levels.length
    ? levels.map(l => `<div class="map-legend-row"><img src="../assets/img/pins/${escapeHtml(l.pin)}.svg" width="16" height="16" alt=""> ${escapeHtml(l.badge_label)}</div>`).join('')
    : `
      <div class="map-legend-row"><img src="../assets/img/pins/pin-safe.svg" width="16" height="16" alt=""> Level 1 · Low</div>
      <div class="map-legend-row"><img src="../assets/img/pins/pin-caution.svg" width="16" height="16" alt=""> Level 2 · Moderate</div>
      <div class="map-legend-row"><img src="../assets/img/pins/pin-warning.svg" width="16" height="16" alt=""> Level 3 · High</div>
      <div class="map-legend-row"><img src="../assets/img/pins/pin-danger.svg" width="16" height="16" alt=""> Level 4 · Severe</div>
    `;
  const div = L.DomUtil.create('div', 'map-legend');
  div.innerHTML = `
    <h4>
      <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-gateway"></use></svg>
      <span>Risk Levels</span>
    </h4>
    ${rowsHtml}
    <div class="map-legend-row"><img src="../assets/img/pins/pin-offline.svg" width="16" height="16" alt=""> Offline</div>
  `;
  return div;
};
legend.addTo(map);

loadNodes();
setInterval(loadNodes, 10000);
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) loadNodes();
});
window.addEventListener('sg-theme-change', loadNodes);

window.disableMapInteraction = function () {
  if (!map) return;
  map.dragging.disable();
  map.touchZoom.disable();
  map.doubleClickZoom.disable();
  map.scrollWheelZoom.disable();
  map.boxZoom.disable();
  map.keyboard.disable();
  if (map.tap) map.tap.disable();
  document.getElementById('map').style.pointerEvents = 'none';
};

window.enableMapInteraction = function () {
  if (!map) return;
  map.dragging.enable();
  map.touchZoom.enable();
  map.doubleClickZoom.enable();
  map.scrollWheelZoom.enable();
  map.boxZoom.enable();
  map.keyboard.enable();
  if (map.tap) map.tap.enable();
  document.getElementById('map').style.pointerEvents = '';
};

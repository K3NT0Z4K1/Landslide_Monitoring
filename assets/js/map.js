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

/* Centered on seeded Manolo Fortich sensor nodes (db/slopeguard.sql) */
const map = L.map('map', { zoomControl: true }).setView([8.2495, 124.7541], 16);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution: '&copy; <a href="https://www.openstreetmap.org/">OpenStreetMap</a> contributors',
  maxZoom: 19
}).addTo(map);

let nodeLayer = L.layerGroup().addTo(map);

function getPinUrl(alert, status) {
  if (status === 'OFFLINE') return '../assets/img/pins/pin-offline.svg';
  if (alert  === 'DANGER')  return '../assets/img/pins/pin-danger.svg';
  if (alert  === 'WARNING') return '../assets/img/pins/pin-warning.svg';
  if (alert  === 'CAUTION') return '../assets/img/pins/pin-caution.svg';
  return '../assets/img/pins/pin-safe.svg';
}

function getHaloColor(alert) {
  if (alert === 'DANGER')  return tok('--danger-accent', '#dc2626');
  if (alert === 'WARNING') return tok('--warn-accent', '#f97316');
  if (alert === 'CAUTION') return tok('--caution-accent', '#eab308');
  return tok('--ok-accent', '#10b981');
}

function getStatusIconId(alert, status) {
  if (status === 'OFFLINE') return 'status-offline';
  if (alert  === 'DANGER')  return 'status-danger';
  if (alert  === 'WARNING') return 'status-warning';
  if (alert  === 'CAUTION') return 'status-caution';
  return 'status-safe';
}

function getBadgeStyle(alert, status) {
  if (status === 'OFFLINE') return `background:${tok('--offline-bg', '#f3f4f6')};color:${tok('--offline', '#4b5563')};`;
  if (alert === 'DANGER')   return `background:${tok('--danger-bg', '#fef2f2')};color:${tok('--danger', '#b91c1c')};`;
  if (alert === 'WARNING')  return `background:${tok('--warn-bg', '#fff7ed')};color:${tok('--warn', '#c2410c')};`;
  if (alert === 'CAUTION')  return `background:${tok('--caution-bg', '#fefce8')};color:${tok('--caution', '#a16207')};`;
  return `background:${tok('--ok-bg', '#e0f7f7')};color:${tok('--ok', '#0b6e6f')};`;
}

function makePinIcon(alert, status) {
  return L.icon({
    iconUrl: getPinUrl(alert, status),
    iconSize: [32, 38],
    iconAnchor: [16, 36],
    popupAnchor: [0, -32]
  });
}

function loadNodes() {
  if (document.hidden) return;
  fetch('../api/get_nodes.php')
    .then(r => r.json())
    .then(nodes => {
      if (!Array.isArray(nodes)) return;
      nodeLayer.clearLayers();
      const titleColor = tok('--text', '#051414');
      const subColor = tok('--text2', '#0e3d3e');

      nodes.forEach(node => {
        const alertVal  = node.alert || 'SAFE';
        const statusVal = node.status || 'OFFLINE';

        if (statusVal !== 'OFFLINE' && (alertVal === 'DANGER' || alertVal === 'WARNING' || alertVal === 'CAUTION')) {
          L.circleMarker([node.latitude, node.longitude], {
            radius: 22,
            color: getHaloColor(alertVal),
            fillColor: getHaloColor(alertVal),
            fillOpacity: 0.12,
            weight: 2,
            opacity: 0.55
          }).addTo(nodeLayer);
        }

        const marker = L.marker([node.latitude, node.longitude], {
          icon: makePinIcon(alertVal, statusVal),
          title: String(node.node_name || 'Sensor Node'),
          alt: `${node.node_name || 'Sensor Node'} (${statusVal}, ${alertVal})`
        }).addTo(nodeLayer);

        const safeName     = escapeHtml(node.node_name || ('Node ' + node.id));
        const safeLocation = escapeHtml(node.location || 'Unknown');
        const safeStatus   = escapeHtml(statusVal);
        const safeAlert    = escapeHtml(alertVal);
        const statusIcon   = getStatusIconId(alertVal, statusVal);

        marker.bindPopup(`
          <div style="font-family:var(--font-sans);min-width:195px;padding:2px 0">
            <div style="display:flex;align-items:center;gap:6px;font-weight:600;font-size:14px;color:${titleColor};margin-bottom:8px">
              <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-node"></use></svg>
              <span>${safeName}</span>
            </div>
            <div style="font-size:12.5px;color:${subColor};margin-bottom:3px">Location: ${safeLocation}</div>
            <div style="font-size:12.5px;color:${subColor};margin-bottom:10px">Link: ${safeStatus}</div>
            <span style="display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;${getBadgeStyle(alertVal, statusVal)}">
              <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#${statusIcon}"></use></svg>
              ${safeAlert}
            </span>
          </div>`, { maxWidth: 240 });
      });
    })
    .catch(e => console.error(e));
}

const legend = L.control({ position: 'bottomright' });
legend.onAdd = function () {
  const div = L.DomUtil.create('div', 'map-legend');
  div.innerHTML = `
    <h4>
      <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-gateway"></use></svg>
      <span>Node Status</span>
    </h4>
    <div class="map-legend-row"><img src="../assets/img/pins/pin-safe.svg" width="16" height="16" alt=""> Safe</div>
    <div class="map-legend-row"><img src="../assets/img/pins/pin-caution.svg" width="16" height="16" alt=""> Caution</div>
    <div class="map-legend-row"><img src="../assets/img/pins/pin-warning.svg" width="16" height="16" alt=""> Warning</div>
    <div class="map-legend-row"><img src="../assets/img/pins/pin-danger.svg" width="16" height="16" alt=""> Danger</div>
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

/* ── Sidebar open/close: disable map interaction on mobile ── */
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

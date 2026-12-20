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
    return { ...(meta.offline || {}), isOffline: true, level: 0, badge_label: 'Offline', pin: 'pin-offline', icon: 'status-offline', css_class: 'offline', bg_token: '--offline-bg', color_token: '--offline', accent_token: '--offline-accent' };
  }
  const key = String(alert || 'SAFE').toUpperCase();
  const lvl = (meta.by_code && meta.by_code[key]) || (meta.levels && meta.levels[1]) || {
    level: 1, badge_label: 'Level 1 · Low', pin: 'pin-safe', icon: 'status-safe', css_class: 'safe', bg_token: '--ok-bg', color_token: '--ok', accent_token: '--ok-accent'
  };
  return { ...lvl, isOffline: false };
}

/* Centered on seeded Manolo Fortich sensor nodes (db/slopeguard.sql) */
const map = L.map('map', { zoomControl: true }).setView([8.2495, 124.7541], 16);

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution: '&copy; <a href="https://www.openstreetmap.org/">OpenStreetMap</a> contributors',
  maxZoom: 19
}).addTo(map);

const ringLayer = L.layerGroup().addTo(map);
const nodeLayer = L.layerGroup().addTo(map);
const pinIconCache = {};
const markerEntries = {};

function makePinIcon(pinName) {
  if (pinIconCache[pinName]) return pinIconCache[pinName];
  const urls = window.sgPinUrls ? window.sgPinUrls(pinName) : null;
  const iconUrl = urls ? urls.webp1x : `../assets/img/3d/pins/${pinName}-128.webp`;
  const iconRetinaUrl = urls ? urls.webp2x : `../assets/img/3d/pins/${pinName}-256.webp`;
  pinIconCache[pinName] = L.icon({
    iconUrl: iconUrl,
    iconRetinaUrl: iconRetinaUrl,
    iconSize: [48, 48],
    iconAnchor: [24, 48],
    popupAnchor: [0, -44]
  });
  return pinIconCache[pinName];
}

function buildPopupHtml(node, statusVal, info, titleColor, subColor) {
  const safeName     = escapeHtml(node.node_name || ('Node ' + node.id));
  const safeLocation = escapeHtml(node.location || 'Unknown');
  const safeStatus   = escapeHtml(statusVal);
  const safeBadge    = escapeHtml(info.badge_label);
  const badgeStyle   = `background:${tok(info.bg_token, '#e0f7f7')};color:${tok(info.color_token, '#0b6e6f')};`;
  const headerIcon   = window.sgIcon ? window.sgIcon('sensor-node', 32) : '';
  const badgeIcon    = window.sgIcon ? window.sgIcon(info.icon, 16) : '';

  return `
    <div style="font-family:var(--font-sans);min-width:220px;padding:2px 0">
      <div style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:14px;color:${titleColor};margin-bottom:8px">
        ${headerIcon}
        <span>${safeName}</span>
      </div>
      <div style="font-size:12.5px;color:${subColor};margin-bottom:3px">Location: ${safeLocation}</div>
      <div style="font-size:12.5px;color:${subColor};margin-bottom:10px">Link: ${safeStatus}</div>
      <span style="display:inline-flex;align-items:center;gap:5px;font-size:11px;font-weight:600;padding:3px 10px;border-radius:20px;${badgeStyle}">
        ${badgeIcon}
        <span>${safeBadge}</span>
      </span>
    </div>`;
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
      const titleColor = tok('--text', '#051414');
      const subColor   = tok('--text2', '#0e3d3e');
      const seenIds    = new Set();

      nodes.forEach(node => {
        const id        = String(node.id);
        seenIds.add(id);
        const alertVal  = node.alert || 'SAFE';
        const statusVal = node.status || 'OFFLINE';
        const info      = resolveNodeLevel(alertVal, statusVal);
        const latLng    = [node.latitude, node.longitude];
        const popupHtml = buildPopupHtml(node, statusVal, info, titleColor, subColor);
        const altLabel  = `${node.node_name || 'Sensor Node'} (${statusVal}, ${info.badge_label})`;
        const needsRing = !info.isOffline && (info.level === 3 || info.level === 4);

        let entry = markerEntries[id];
        if (!entry) {
          const marker = L.marker(latLng, {
            icon: makePinIcon(info.pin),
            title: String(node.node_name || 'Sensor Node'),
            alt: altLabel
          }).addTo(nodeLayer);
          marker.bindPopup(popupHtml, { maxWidth: 260 });
          entry = { marker, ring: null, pin: info.pin };
          markerEntries[id] = entry;
        } else {
          entry.marker.setLatLng(latLng);
          if (entry.pin !== info.pin) {
            entry.marker.setIcon(makePinIcon(info.pin));
            entry.pin = info.pin;
          }
          if (entry.marker.getPopup()) {
            entry.marker.setPopupContent(popupHtml);
          }
        }

        /* Flat solid halo ring for Level 3 and Level 4 only (no glow/blur) */
        if (needsRing) {
          const ringColor = tok(info.accent_token, info.level === 4 ? '#dc2626' : '#ea580c');
          const ringRadius = info.level === 4 ? 18 : 14;
          if (!entry.ring) {
            entry.ring = L.circleMarker(latLng, {
              radius: ringRadius,
              color: ringColor,
              weight: 2,
              opacity: 0.9,
              fill: false,
              interactive: false
            }).addTo(ringLayer);
          } else {
            entry.ring.setLatLng(latLng);
            entry.ring.setStyle({ radius: ringRadius, color: ringColor, weight: 2, opacity: 0.9, fill: false });
          }
        } else if (entry.ring) {
          ringLayer.removeLayer(entry.ring);
          entry.ring = null;
        }
      });

      Object.keys(markerEntries).forEach(id => {
        if (!seenIds.has(id)) {
          nodeLayer.removeLayer(markerEntries[id].marker);
          if (markerEntries[id].ring) ringLayer.removeLayer(markerEntries[id].ring);
          delete markerEntries[id];
        }
      });
    })
    .catch(e => console.error(e));
}

const legend = L.control({ position: 'bottomright' });
legend.onAdd = function () {
  const meta   = getRiskMeta();
  const levels = Object.values(meta.levels || {});
  const ico    = (name) => (window.sgIcon ? window.sgIcon(name, 16) : '');
  const rowsHtml = levels.length
    ? levels.map(l => {
        const cls = l.css_class === 'normal' ? 'safe' : (l.css_class || 'safe');
        return `<div class="map-legend-row map-legend-row--${escapeHtml(cls)}">${ico(l.icon)}<span class="map-legend-row__text">${escapeHtml(l.badge_label)}</span></div>`;
      }).join('')
    : `
      <div class="map-legend-row map-legend-row--safe">${ico('status-safe')}<span class="map-legend-row__text">Level 1 · Low</span></div>
      <div class="map-legend-row map-legend-row--caution">${ico('status-caution')}<span class="map-legend-row__text">Level 2 · Moderate</span></div>
      <div class="map-legend-row map-legend-row--warning">${ico('status-warning')}<span class="map-legend-row__text">Level 3 · High</span></div>
      <div class="map-legend-row map-legend-row--danger">${ico('status-danger')}<span class="map-legend-row__text">Level 4 · Severe</span></div>
    `;
  const div = L.DomUtil.create('div', 'map-legend');
  div.innerHTML = `
    <h4>
      ${ico('status-gateway')}
      <span>Risk Levels</span>
    </h4>
    ${rowsHtml}
    <div class="map-legend-row map-legend-row--offline">${ico('status-offline')}<span class="map-legend-row__text">Offline</span></div>
  `;
  return div;
};
legend.addTo(map);

loadNodes();
setInterval(loadNodes, 10000);
document.addEventListener('visibilitychange', () => {
  if (!document.hidden) loadNodes();
});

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

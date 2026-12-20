<?php
require_once "../auth/auth_check.php";
require_once "../config/db.php";
require_once "../includes/helpers.php";

$node = isset($_GET['node']) ? (int)$_GET['node'] : 1;
if ($node < 1 || $node > 3) $node = 1;

/* Latest reading */
$stmt = $conn->prepare("SELECT * FROM sensor_readings WHERE node_id = ? ORDER BY created_at DESC, id DESC LIMIT 1");
$stmt->bind_param("i", $node);
$stmt->execute();
$latest = $stmt->get_result()->fetch_assoc();

/* Last 10 readings for table */
$stmt2 = $conn->prepare("SELECT temperature, humidity, soil_moisture, rainfall, status, created_at FROM sensor_readings WHERE node_id = ? ORDER BY created_at DESC, id DESC LIMIT 10");
$stmt2->bind_param("i", $node);
$stmt2->execute();
$readings = $stmt2->get_result();

$unread_alerts = sg_recent_alert_count($conn);

$soil   = (float)($latest['soil_moisture'] ?? 0);
$rain   = (float)($latest['rainfall']      ?? 0);
$status = $latest['status'] ?? 'SAFE';

$stInfo      = sg_status_meta($status);
$alert_class = $stInfo['cls'];
$alert_icon  = $stInfo['icon'];
$alert_msg   = $stInfo['msg'];

$soilCardCls = $soil >= 80 ? 'danger-card' : ($soil >= 70 ? 'warn-card' : ($soil >= 55 ? 'caution-card' : 'ok-card'));
$soilValCls  = $soil >= 80 ? 'danger'      : ($soil >= 70 ? 'warn'      : ($soil >= 55 ? 'caution'      : 'ok'));
$rainCardCls = $rain >= 30 ? 'danger-card' : ($rain >= 15 ? 'warn-card' : ($rain >= 7.5 ? 'caution-card' : 'ok-card'));
$rainValCls  = $rain >= 30 ? 'danger'      : ($rain >= 15 ? 'warn'      : ($rain >= 7.5 ? 'caution'      : 'ok'));

$node_labels = [1 => "Node 1 — Lower Slope A", 2 => "Node 2 — Lower Slope B", 3 => "Node 3 — Lower Slope C"];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#0d2a2b">
  <title>Dashboard — SlopeGuard</title>
  <link rel="icon" href="../favicon.ico" sizes="any">
  <link rel="icon" href="../favicon.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="../apple-touch-icon.png">
  <link rel="manifest" href="../site.webmanifest">
  <link rel="preload" href="../assets/css/tokens.css" as="style">
  <link rel="preload" href="../assets/css/style.css" as="style">
  <link rel="preload" href="../assets/img/icons/sprite.svg" as="image" type="image/svg+xml">
  <link rel="stylesheet" href="../assets/css/tokens.css">
  <link rel="stylesheet" href="../assets/css/icons.css">
  <link rel="stylesheet" href="../assets/css/style.css">
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
  <script src="../assets/js/theme.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
  <script src="../assets/js/shell.js" defer></script>
  <script src="../assets/js/charts.js" defer></script>
</head>

<body>

  <?php $active_page = 'dashboard';
  require_once "_sidebar.php"; ?>

  <div class="main">
    <header class="topbar">
      <div class="topbar-left">
        <button type="button" class="topbar-hamburger" onclick="toggleSidebar()" aria-label="Open navigation menu" aria-expanded="false">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-menu"></use></svg>
        </button>
        <h1>Dashboard</h1>
        <p>Welcome back, Admin &middot; <?= date('l, F j Y') ?></p>
      </div>
      <div class="topbar-right">
        <div class="topbar-time" aria-label="Current local time">
          <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-clock"></use></svg>
          <span id="clock"><?= date('H:i:s') ?></span>
        </div>
        <form method="GET" class="node-select-wrap">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-node"></use></svg>
          <label for="nodeSelect" class="sr-only">Select sensor node</label>
          <select id="nodeSelect" name="node" onchange="this.form.submit()">
            <option value="1" <?= $node == 1 ? 'selected' : '' ?>>Node 1</option>
            <option value="2" <?= $node == 2 ? 'selected' : '' ?>>Node 2</option>
            <option value="3" <?= $node == 3 ? 'selected' : '' ?>>Node 3</option>
          </select>
        </form>
        <button type="button" class="theme-toggle-btn" data-theme-toggle aria-label="Toggle theme">
          <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#action-theme"></use></svg>
        </button>
      </div>
    </header>

    <div class="alert-banner <?= $alert_class ?> fade-in" id="alertBanner" role="status" aria-live="polite">
      <span class="alert-pulse" aria-hidden="true"></span>
      <svg class="icon icon-md" aria-hidden="true"><use id="alertBannerIcon" href="../assets/img/icons/sprite.svg#<?= $alert_icon ?>"></use></svg>
      <div><strong id="alertBannerStatus"><?= $status ?></strong> &mdash; <span id="alertBannerMsg"><?= $alert_msg ?></span></div>
    </div>

    <main class="page-content">

      <!-- STAT CARDS + SERIAL MONITOR -->
      <div class="dashboard-top-row">

        <div class="stat-col" id="liveStats" aria-live="polite">
          <div class="stat-card">
            <div class="stat-label">
              <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-temperature"></use></svg>
              Temperature
            </div>
            <div class="stat-value" id="temp"><?= $latest['temperature'] ?? '--' ?></div>
            <div class="stat-unit">Degrees Celsius (°C)</div>
          </div>

          <div class="stat-card">
            <div class="stat-label">
              <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-humidity"></use></svg>
              Humidity
            </div>
            <div class="stat-value" id="humidity"><?= $latest['humidity'] ?? '--' ?></div>
            <div class="stat-unit">Relative Humidity (%)</div>
          </div>

          <div class="stat-card <?= $soilCardCls ?>" id="soilCard">
            <div class="stat-label">
              <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-soil"></use></svg>
              Soil Moisture
            </div>
            <div class="stat-value <?= $soilValCls ?>" id="soil"><?= $latest['soil_moisture'] ?? '--' ?></div>
            <div class="stat-unit">Percentage (%)</div>
          </div>

          <div class="stat-card <?= $rainCardCls ?>" id="rainCard">
            <div class="stat-label">
              <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-rain"></use></svg>
              Rainfall
            </div>
            <div class="stat-value <?= $rainValCls ?>" id="rain"><?= $latest['rainfall'] ?? '--' ?></div>
            <div class="stat-unit">Millimeters / hour (mm)</div>
          </div>

          <div class="stat-card <?= $stInfo['card'] ?>" id="riskCard">
            <div class="stat-label">
              <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-signal"></use></svg>
              Landslide Risk
            </div>
            <div class="stat-value risk <?= $stInfo['val'] ?>" id="riskWrap">
              <svg class="icon icon-md" aria-hidden="true"><use id="riskIcon" href="../assets/img/icons/sprite.svg#<?= $alert_icon ?>"></use></svg>
              <span id="risk"><?= $status ?></span>
            </div>
            <div class="stat-unit"><?= $node_labels[$node] ?></div>
          </div>
        </div>

        <!-- INLINE SERIAL MONITOR -->
        <section class="ide-wrap ide-wrap--inline" aria-label="Serial Monitor">
          <div class="ide-titlebar">
            <div class="ide-titlebar-left">
              <div class="ide-dot red" aria-hidden="true"></div>
              <div class="ide-dot yellow" aria-hidden="true"></div>
              <div class="ide-dot green" aria-hidden="true"></div>
              <span class="ide-title-text">Serial Monitor</span>
            </div>
            <div class="ide-titlebar-right">
              <span class="ide-port-chip">
                <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#status-gateway"></use></svg>
                COM3 / Master Node
              </span>
            </div>
          </div>

          <div class="ide-toolbar">
            <div class="ide-toolbar-left">
              <label class="ide-check-label">
                <input type="checkbox" id="autoscrollCheck" checked>
                <span>Autoscroll</span>
              </label>
              <label class="ide-check-label">
                <input type="checkbox" id="timestampCheck" checked>
                <span>Timestamp</span>
              </label>
            </div>
            <div class="ide-toolbar-right">
              <div class="ide-live-chip" id="liveChip">
                <span class="ide-live-dot" aria-hidden="true"></span>
                <span id="liveLabel">Live</span>
              </div>
              <button type="button" class="ide-btn" onclick="pollDashboardState(true)" aria-label="Refresh telemetry" title="Refresh now">
                <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#ui-refresh"></use></svg>
              </button>
              <button type="button" class="ide-btn" onclick="togglePause()" aria-label="Pause serial monitor" title="Pause / Resume" id="pauseBtn">
                <svg class="icon icon-sm" aria-hidden="true"><use id="pauseIconUse" href="../assets/img/icons/sprite.svg#action-pause"></use></svg>
              </button>
              <button type="button" class="ide-btn" onclick="clearMonitor()" aria-label="Clear serial monitor" title="Clear">
                <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#action-clear"></use></svg>
              </button>
              <button type="button" class="ide-btn" onclick="downloadLog()" aria-label="Download serial log" title="Save log">
                <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#action-download"></use></svg>
              </button>
            </div>
          </div>

          <div class="ide-output" id="ideOutput" aria-live="polite" aria-label="Serial packet output">
            <div class="ide-line sys">
              <span class="ide-ts">--:--:--</span>
              <span class="ide-txt">SlopeGuard Serial Monitor ready...</span>
            </div>
            <div class="ide-line sys">
              <span class="ide-ts">--:--:--</span>
              <span class="ide-txt">Waiting for LoRa packets...</span>
            </div>
          </div>

          <div class="ide-statusbar">
            <span id="lineCountEl">0 lines</span>
            <span class="ide-status-sep" aria-hidden="true">|</span>
            <span id="lastRxEl">No data received</span>
            <span class="ide-status-sep" aria-hidden="true">|</span>
            <span>Node <?= $node ?></span>
            <div class="ide-status-right">
              <span class="ide-status-sep" aria-hidden="true">|</span>
              <span id="rxCountEl">RX: 0</span>
              <span class="ide-status-sep" aria-hidden="true">|</span>
              <span>115200 baud</span>
            </div>
          </div>
        </section>

      </div><!-- /dashboard-top-row -->

      <!-- CHARTS -->
      <div class="two-col">
        <section class="panel" aria-label="Temperature and humidity chart">
          <div class="panel-header">
            <div class="panel-title">
              <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-temperature"></use></svg>
              Temperature &amp; Humidity
            </div>
            <span class="panel-badge teal">Live</span>
          </div>
          <div class="panel-body">
            <div class="chart-wrap"><canvas id="tempChart"></canvas></div>
          </div>
        </section>
        <section class="panel" aria-label="Rainfall chart">
          <div class="panel-header">
            <div class="panel-title">
              <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-rain"></use></svg>
              Rainfall
            </div>
            <span class="panel-badge teal">Live</span>
          </div>
          <div class="panel-body">
            <div class="chart-wrap"><canvas id="rainChart"></canvas></div>
          </div>
        </section>
      </div>

      <section class="panel" aria-label="Soil moisture chart">
        <div class="panel-header">
          <div class="panel-title">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#sensor-soil"></use></svg>
            Soil Moisture
          </div>
          <span class="panel-badge teal">Live</span>
        </div>
        <div class="panel-body">
          <div class="chart-wrap"><canvas id="soilChart"></canvas></div>
        </div>
      </section>

      <!-- READINGS TABLE -->
      <section class="panel" aria-label="Recent sensor readings">
        <div class="panel-header">
          <div class="panel-title">
            <svg class="icon icon-md" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#nav-summary"></use></svg>
            Recent Sensor Readings
          </div>
          <div class="export-wrap">
            <span class="panel-badge teal">Last 10 entries</span>
            <button type="button" class="export-btn" onclick="exportData('csv')" aria-label="Export readings as CSV">
              <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#action-download"></use></svg> CSV
            </button>
            <button type="button" class="export-btn" onclick="exportData('json')" aria-label="Export readings as JSON">
              <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#action-export"></use></svg> JSON
            </button>
          </div>
        </div>
        <div class="table-scroll">
          <table class="data-table data-table--cards">
            <thead>
              <tr>
                <th>Date &amp; Time</th>
                <th>Temp (°C)</th>
                <th>Humidity (%)</th>
                <th>Soil (%)</th>
                <th>Rainfall (mm)</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="recentReadingsBody">
              <?php if ($readings->num_rows === 0): ?>
                <tr><td colspan="6"><div class="empty-state"><p>No readings recorded yet for this node.</p></div></td></tr>
              <?php else: ?>
                <?php while ($row = $readings->fetch_assoc()):
                  $s   = $row['status'];
                  $rm  = sg_status_meta($s);
                ?>
                  <tr>
                    <td class="mono" data-label="Date &amp; Time"><?= htmlspecialchars($row['created_at']) ?></td>
                    <td data-label="Temp (°C)"><?= htmlspecialchars($row['temperature']) ?></td>
                    <td data-label="Humidity (%)"><?= htmlspecialchars($row['humidity']) ?></td>
                    <td data-label="Soil (%)"><?= htmlspecialchars($row['soil_moisture']) ?></td>
                    <td data-label="Rainfall (mm)"><?= htmlspecialchars($row['rainfall']) ?></td>
                    <td data-label="Status">
                      <span class="badge <?= $rm['badge'] ?>">
                        <svg class="icon icon-sm" aria-hidden="true"><use href="../assets/img/icons/sprite.svg#<?= $rm['icon'] ?>"></use></svg>
                        <?= htmlspecialchars($s) ?>
                      </span>
                    </td>
                  </tr>
                <?php endwhile; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <div class="level-guide">
          <div class="level-item"><div class="level-dot safe" aria-hidden="true"></div> Safe &mdash; soil &lt;55%, rain &lt;7.5 mm</div>
          <div class="level-item"><div class="level-dot caution" aria-hidden="true"></div> Caution &mdash; soil &ge;55%, rain &ge;7.5 mm</div>
          <div class="level-item"><div class="level-dot warning" aria-hidden="true"></div> Warning &mdash; soil &ge;70%, rain &ge;15 mm</div>
          <div class="level-item"><div class="level-dot danger" aria-hidden="true"></div> Danger &mdash; soil &ge;80%, rain &ge;30 mm</div>
        </div>
      </section>

    </main>
  </div>

  <script>
    const NODE_ID = <?= (int)$node ?>;
    const SPRITE  = '../assets/img/icons/sprite.svg';

    const STATUS_META = {
      DANGER:  { cls: 'danger',  card: 'danger-card',  val: 'danger',  badge: 'danger',  icon: 'status-danger',  msg: 'Imminent landslide conditions detected. Evacuate at-risk zones immediately.' },
      WARNING: { cls: 'warning', card: 'warn-card',    val: 'warn',    badge: 'warning', icon: 'status-warning', msg: 'Elevated soil moisture and rainfall detected. Monitor closely.' },
      CAUTION: { cls: 'caution', card: 'caution-card', val: 'caution', badge: 'caution', icon: 'status-caution', msg: 'Moderate moisture or rainfall uptick detected. Stay alert.' },
      SAFE:    { cls: 'normal',  card: 'ok-card',      val: 'ok',      badge: 'normal',  icon: 'status-safe',    msg: 'All sensor readings are within safe thresholds.' },
    };

    function escapeHtml(val) {
      return String(val ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function applyLiveCards(d) {
      if (!d) return;
      const soil   = parseFloat(d.soil_moisture);
      const rain   = parseFloat(d.rainfall);
      const status = d.status || 'SAFE';
      const meta   = STATUS_META[status] || STATUS_META.SAFE;

      document.getElementById('temp').textContent     = parseFloat(d.temperature).toFixed(1);
      document.getElementById('humidity').textContent = parseFloat(d.humidity).toFixed(1);
      document.getElementById('soil').textContent     = d.soil_moisture;
      document.getElementById('rain').textContent     = rain.toFixed(2);
      document.getElementById('risk').textContent     = status;

      /* Update Soil card & value classes (unified firmware thresholds) */
      const soilCard = document.getElementById('soilCard');
      const soilEl   = document.getElementById('soil');
      soilCard.className = 'stat-card ' + (soil >= 80 ? 'danger-card' : soil >= 70 ? 'warn-card' : soil >= 55 ? 'caution-card' : 'ok-card');
      soilEl.className   = 'stat-value ' + (soil >= 80 ? 'danger' : soil >= 70 ? 'warn' : soil >= 55 ? 'caution' : 'ok');

      /* Update Rain card & value classes */
      const rainCard = document.getElementById('rainCard');
      const rainEl   = document.getElementById('rain');
      rainCard.className = 'stat-card ' + (rain >= 30 ? 'danger-card' : rain >= 15 ? 'warn-card' : rain >= 7.5 ? 'caution-card' : 'ok-card');
      rainEl.className   = 'stat-value ' + (rain >= 30 ? 'danger' : rain >= 15 ? 'warn' : rain >= 7.5 ? 'caution' : 'ok');

      /* Update Risk card & icon */
      document.getElementById('riskCard').className = 'stat-card ' + meta.card;
      document.getElementById('riskWrap').className = 'stat-value risk ' + meta.val;
      document.getElementById('riskIcon').setAttribute('href', `${SPRITE}#${meta.icon}`);

      /* Update Alert Banner */
      const banner = document.getElementById('alertBanner');
      banner.className = `alert-banner ${meta.cls}`;
      document.getElementById('alertBannerIcon').setAttribute('href', `${SPRITE}#${meta.icon}`);
      document.getElementById('alertBannerStatus').textContent = status;
      document.getElementById('alertBannerMsg').textContent = meta.msg;
    }

    function updateReadingsTable(history) {
      if (!Array.isArray(history)) return;
      const tbody = document.getElementById('recentReadingsBody');
      if (!tbody) return;
      if (!history.length) {
        tbody.innerHTML = '<tr><td colspan="6"><div class="empty-state"><p>No readings recorded yet for this node.</p></div></td></tr>';
        return;
      }
      const recent10 = history.slice(-10).reverse();
      tbody.innerHTML = recent10.map(r => {
        const s = r.status || 'SAFE';
        const m = STATUS_META[s] || STATUS_META.SAFE;
        return `
          <tr>
            <td class="mono" data-label="Date &amp; Time">${escapeHtml(r.datetime)}</td>
            <td data-label="Temp (°C)">${escapeHtml(r.temperature)}</td>
            <td data-label="Humidity (%)">${escapeHtml(r.humidity)}</td>
            <td data-label="Soil (%)">${escapeHtml(r.soil_moisture)}</td>
            <td data-label="Rainfall (mm)">${escapeHtml(r.rainfall)}</td>
            <td data-label="Status">
              <span class="badge ${m.badge}">
                <svg class="icon icon-sm" aria-hidden="true"><use href="${SPRITE}#${m.icon}"></use></svg>
                ${escapeHtml(s)}
              </span>
            </td>
          </tr>`;
      }).join('');
    }

    /* ── Inline Serial Monitor (batched DOM fragment, zero per-line timers) ── */
    let serialPaused    = false;
    let serialLastId    = 0;
    let serialLineCount = 0;
    let serialRxCount   = 0;
    let serialLogBuffer = [];
    const SERIAL_MAX_LINES = 400;

    function togglePause() {
      serialPaused = !serialPaused;
      document.getElementById('pauseIconUse').setAttribute('href', `${SPRITE}#${serialPaused ? 'action-play' : 'action-pause'}`);
      document.getElementById('pauseBtn').setAttribute('aria-label', serialPaused ? 'Resume serial monitor' : 'Pause serial monitor');
      document.getElementById('liveLabel').textContent = serialPaused ? 'Paused' : 'Live';
      document.getElementById('liveChip').classList.toggle('is-paused', serialPaused);
    }

    function clearMonitor() {
      document.getElementById('ideOutput').innerHTML = '';
      serialLogBuffer = [];
      serialLineCount = 0;
      serialRxCount = 0;
      updateSerialStatus();
    }

    function downloadLog() {
      const a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([serialLogBuffer.join('\n')], { type: 'text/plain' }));
      a.download = 'slopeguard_serial_node' + NODE_ID + '_' + new Date().toISOString().slice(0, 19).replace(/:/g, '-') + '.txt';
      a.click();
      URL.revokeObjectURL(a.href);
    }

    function updateSerialStatus() {
      document.getElementById('lineCountEl').textContent = serialLineCount + ' lines';
      document.getElementById('rxCountEl').textContent = 'RX: ' + serialRxCount;
    }

    function buildSerialLines(row) {
      const t    = parseFloat(row.temperature).toFixed(2);
      const h    = parseFloat(row.humidity).toFixed(2);
      const s    = row.soil_moisture;
      const r    = parseFloat(row.rainfall).toFixed(2);
      const st   = row.status;
      const rssi = (row.rssi !== null && row.rssi !== undefined && row.rssi !== '') ? row.rssi : 'N/A';
      const raw  = row.raw_packet || `${row.node_id},${t},${h},${s},${r},${st}`;
      const stCls = st === 'DANGER' ? 'danger' : (st === 'WARNING' ? 'warn' : (st === 'CAUTION' ? 'caution' : 'safe'));
      return [
        { cls: 'sep',   txt: '--------------------' },
        { cls: 'recv',  txt: `Received : ${raw}` },
        { cls: 'meta',  txt: `RSSI     : ${rssi}` },
        { cls: 'field', txt: `Node ID  : ${row.node_id}` },
        { cls: 'field', txt: `Temp     : ${t} C` },
        { cls: 'field', txt: `Humidity : ${h} %` },
        { cls: 'field', txt: `Soil     : ${s}%` },
        { cls: 'field', txt: `Rain     : ${r} mm` },
        { cls: stCls,   txt: `Status   : ${st}` },
        { cls: 'sys',   txt: 'Sending to server...' },
        { cls: 'ok',    txt: 'HTTP Response : 200' },
        { cls: 'ok',    txt: 'Server reply  : OK' },
      ];
    }

    function appendSerialEntries(entries) {
      if (!entries.length) return;
      const output     = document.getElementById('ideOutput');
      const showTs     = document.getElementById('timestampCheck').checked;
      const autoscroll = document.getElementById('autoscrollCheck').checked;

      output.querySelectorAll('.ide-line.sys').forEach(el => {
        if (el.querySelector('.ide-ts')?.textContent === '--:--:--') el.remove();
      });

      const frag = document.createDocumentFragment();
      entries.forEach(row => {
        const ts = row.time || '--:--:--';
        serialRxCount++;
        buildSerialLines(row).forEach(l => {
          const div = document.createElement('div');
          div.className = `ide-line ${l.cls} new`;
          const tsEl = document.createElement('span');
          tsEl.className = 'ide-ts';
          tsEl.textContent = ts;
          tsEl.style.display = showTs ? '' : 'none';
          const txtEl = document.createElement('span');
          txtEl.className = 'ide-txt';
          txtEl.textContent = l.txt;
          div.appendChild(tsEl);
          div.appendChild(txtEl);
          frag.appendChild(div);
          serialLogBuffer.push((showTs ? `[${ts}]  ` : '') + l.txt);
          serialLineCount++;
        });
      });

      output.appendChild(frag);
      while (output.children.length > SERIAL_MAX_LINES) {
        output.removeChild(output.firstChild);
      }

      document.getElementById('lastRxEl').textContent = 'Last RX: ' + new Date().toTimeString().slice(0, 8);
      updateSerialStatus();
      if (autoscroll && !serialPaused) output.scrollTop = output.scrollHeight;
    }

    document.getElementById('timestampCheck').addEventListener('change', function () {
      document.querySelectorAll('#ideOutput .ide-ts').forEach(el => {
        el.style.display = this.checked ? '' : 'none';
      });
    });

    /* ── Unified Polling (1 request per cycle, paused when tab hidden) ── */
    let pollTimer = null;

    function pollDashboardState(force) {
      if (document.hidden && !force) return;
      fetch(`../api/get_dashboard_state.php?node=${NODE_ID}&after_id=${serialLastId}&history_limit=20`)
        .then(r => r.json())
        .then(state => {
          if (!state || state.error) return;
          if (state.latest) applyLiveCards(state.latest);
          if (Array.isArray(state.history)) {
            updateReadingsTable(state.history);
            if (window.SlopeGuardCharts) {
              window.SlopeGuardCharts.updateFromHistory(state.history);
            }
          }
          if (!serialPaused && Array.isArray(state.serial_rows) && state.serial_rows.length) {
            serialLastId = state.serial_rows[state.serial_rows.length - 1].id || serialLastId;
            appendSerialEntries(state.serial_rows);
          }
        })
        .catch(e => console.error('Dashboard poll error:', e));
    }

    function startPolling() {
      if (pollTimer) clearInterval(pollTimer);
      pollTimer = setInterval(() => pollDashboardState(false), 5000);
    }

    document.addEventListener('DOMContentLoaded', () => {
      pollDashboardState(true);
      startPolling();
    });

    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) pollDashboardState(true);
    });
    window.addEventListener('focus', () => pollDashboardState(true));

    function exportData(format) {
      fetch('../api/get_history.php?node=' + NODE_ID + '&limit=20')
        .then(r => r.json())
        .then(data => {
          const date = new Date().toISOString().slice(0, 10);
          const filename = 'slopeguard_node' + NODE_ID + '_' + date;
          if (format === 'csv') {
            let csv = 'Date & Time,Temperature (°C),Humidity (%),Soil Moisture (%),Rainfall (mm),Status\n';
            data.forEach(r => {
              csv += `"${r.datetime}",${r.temperature},${r.humidity},${r.soil_moisture},${r.rainfall},${r.status}\n`;
            });
            download(csv, filename + '.csv', 'text/csv');
          } else {
            download(JSON.stringify(data, null, 2), filename + '.json', 'application/json');
          }
        });
    }

    function download(content, filename, mime) {
      const a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob([content], { type: mime }));
      a.download = filename;
      a.click();
      URL.revokeObjectURL(a.href);
    }
  </script>
</body>

</html>

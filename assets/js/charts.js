let tempChart, rainChart, soilChart;
let lastRainData = [];
let lastHistoryStatuses = [];

function tok(name, fallback) {
  const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  return v || fallback;
}

function getRiskMeta() {
  return window.SLOPEGUARD_RISK_META || {
    levels: {},
    by_code: {},
    thresholds: {
      soil: { caution: 55, warning: 70, danger: 80 },
      rain: { caution: 7.5, warning: 15, danger: 30 }
    }
  };
}

function levelInfoForCode(code) {
  const meta = getRiskMeta();
  const key = String(code || 'SAFE').toUpperCase();
  return (meta.by_code && meta.by_code[key]) || (meta.levels && meta.levels[1]) || {
    level: 1, label: 'Low', short_label: 'Low', badge_label: 'Level 1 · Low', accent_token: '--ok-accent'
  };
}

function getChartTheme() {
  return {
    font:      tok('--font-sans', "'DM Sans', sans-serif"),
    tick:      tok('--chart-tick', '#356c6d'),
    grid:      tok('--chart-grid', 'rgba(14,159,160,0.09)'),
    border:    tok('--border', 'rgba(14,159,160,0.18)'),
    tipBg:     tok('--chart-tip-bg', 'rgba(5,20,20,0.94)'),
    tipTitle:  tok('--t100', '#a8ede6'),
    tipBody:   tok('--chart-tip-txt', '#e0f7f7'),
    temp:      tok('--chart-temp', '#dc2626'),
    tempBg:    tok('--chart-temp-bg', 'rgba(220,38,38,0.08)'),
    hum:       tok('--chart-hum', '#13aaee'),
    humBg:     tok('--chart-hum-bg', 'rgba(19,170,238,0.08)'),
    rain:      tok('--chart-rain', '#0b7b92'),
    soil:      tok('--chart-soil', '#0e9fa0'),
    soilBg:    tok('--chart-soil-bg', 'rgba(14,159,160,0.10)'),
    caution:   tok('--caution-accent', '#eab308'),
    warn:      tok('--warn-accent', '#f97316'),
    danger:    tok('--danger-accent', '#dc2626'),
  };
}

/* Lightweight Chart.js plugin to draw firmware threshold annotations */
const thresholdLinesPlugin = {
  id: 'sgThresholdLines',
  afterDatasetsDraw(chart) {
    const lines = chart.options.plugins?.sgThresholds?.lines;
    if (!Array.isArray(lines) || !lines.length) return;
    const { ctx, chartArea, scales } = chart;
    if (!chartArea || !scales.y) return;

    ctx.save();
    ctx.font = `500 10px ${tok('--font-mono', 'monospace')}`;
    ctx.textAlign = 'right';
    ctx.textBaseline = 'bottom';

    lines.forEach(line => {
      const yPos = scales.y.getPixelForValue(line.value);
      if (yPos < chartArea.top || yPos > chartArea.bottom) return;

      const color = tok(line.token, line.fallback);
      ctx.strokeStyle = color;
      ctx.lineWidth = 1.25;
      ctx.setLineDash([5, 4]);
      ctx.beginPath();
      ctx.moveTo(chartArea.left, yPos);
      ctx.lineTo(chartArea.right, yPos);
      ctx.stroke();

      ctx.setLineDash([]);
      ctx.fillStyle = color;
      ctx.fillText(line.label, chartArea.right - 4, yPos - 2);
    });
    ctx.restore();
  }
};

function makeBaseOpts(t) {
  return {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: {
        position: 'top',
        labels: {
          color: t.tick,
          font: { size: 11, weight: '500', family: t.font },
          usePointStyle: true,
          pointStyleWidth: 7,
          padding: 14
        }
      },
      tooltip: {
        backgroundColor: t.tipBg,
        titleColor: t.tipTitle,
        bodyColor: t.tipBody,
        borderColor: t.border,
        borderWidth: 1,
        padding: 10,
        cornerRadius: 8,
        callbacks: {
          afterBody(items) {
            if (!items || !items.length) return '';
            const idx = items[0].dataIndex;
            const st = lastHistoryStatuses[idx];
            if (!st) return '';
            const info = levelInfoForCode(st);
            return `Risk: ${info.badge_label} (${st})`;
          }
        }
      }
    },
    scales: {
      x: {
        grid: { color: t.grid },
        ticks: { font: { size: 10, family: t.font }, color: t.tick },
        border: { color: t.border }
      },
      y: {
        grid: { color: t.grid },
        ticks: { font: { size: 10, family: t.font }, color: t.tick },
        border: { color: t.border },
        beginAtZero: false
      }
    }
  };
}

function getRainBarColor(v, t) {
  const th = getRiskMeta().thresholds.rain;
  if (v >= th.danger)  return t.danger;
  if (v >= th.warning) return t.warn;
  if (v >= th.caution) return t.caution;
  return t.rain;
}

function initCharts() {
  const tempEl = document.getElementById('tempChart');
  const rainEl = document.getElementById('rainChart');
  const soilEl = document.getElementById('soilChart');
  if (!tempEl || !rainEl || !soilEl || typeof Chart === 'undefined') return;

  const t  = getChartTheme();
  const th = getRiskMeta().thresholds;
  Chart.defaults.font.family = t.font;
  Chart.defaults.color = t.tick;

  const baseOpts = makeBaseOpts(t);
  const el = Array(10).fill('--'), ed = Array(10).fill(null);

  tempChart = new Chart(tempEl, {
    type: 'line',
    data: {
      labels: [...el],
      datasets: [
        { label: 'Temperature (°C)', data: [...ed], borderColor: t.temp, backgroundColor: t.tempBg, borderWidth: 2.5, pointRadius: 3, tension: 0.4, fill: true, yAxisID: 'y' },
        { label: 'Humidity (%)',      data: [...ed], borderColor: t.hum,  backgroundColor: t.humBg,  borderWidth: 2.5, pointRadius: 3, tension: 0.4, fill: true, yAxisID: 'y1' }
      ]
    },
    options: {
      ...baseOpts,
      scales: {
        ...baseOpts.scales,
        y:  { ...baseOpts.scales.y, position: 'left',  title: { display: true, text: '°C', color: t.tick, font: { size: 10 } } },
        y1: { ...baseOpts.scales.y, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: '%', color: t.tick, font: { size: 10 } } }
      }
    }
  });

  rainChart = new Chart(rainEl, {
    type: 'bar',
    plugins: [thresholdLinesPlugin],
    data: {
      labels: [...el],
      datasets: [{ label: 'Rainfall (mm/hr)', data: [...ed], backgroundColor: t.rain, borderColor: t.rain, borderWidth: 1, borderRadius: 4 }]
    },
    options: {
      ...baseOpts,
      scales: {
        ...baseOpts.scales,
        y: { ...baseOpts.scales.y, beginAtZero: true, suggestedMax: th.rain.danger + 5 }
      },
      plugins: {
        ...baseOpts.plugins,
        sgThresholds: {
          lines: [
            { value: th.rain.caution, token: '--caution-accent', fallback: '#eab308', label: `L2 ${th.rain.caution}mm` },
            { value: th.rain.warning, token: '--warn-accent',    fallback: '#f97316', label: `L3 ${th.rain.warning}mm` },
            { value: th.rain.danger,  token: '--danger-accent',  fallback: '#dc2626', label: `L4 ${th.rain.danger}mm` },
          ]
        }
      }
    }
  });

  soilChart = new Chart(soilEl, {
    type: 'line',
    plugins: [thresholdLinesPlugin],
    data: {
      labels: [...el],
      datasets: [{ label: 'Soil Moisture (%)', data: [...ed], borderColor: t.soil, backgroundColor: t.soilBg, borderWidth: 2.5, pointRadius: 3, tension: 0.4, fill: true }]
    },
    options: {
      ...baseOpts,
      scales: {
        ...baseOpts.scales,
        y: { ...baseOpts.scales.y, beginAtZero: true, suggestedMax: 100 }
      },
      plugins: {
        ...baseOpts.plugins,
        sgThresholds: {
          lines: [
            { value: th.soil.caution, token: '--caution-accent', fallback: '#eab308', label: `L2 ${th.soil.caution}%` },
            { value: th.soil.warning, token: '--warn-accent',    fallback: '#f97316', label: `L3 ${th.soil.warning}%` },
            { value: th.soil.danger,  token: '--danger-accent',  fallback: '#dc2626', label: `L4 ${th.soil.danger}%` },
          ]
        }
      }
    }
  });
}

function updateChartsFromHistory(data) {
  if (!tempChart || !rainChart || !soilChart || !Array.isArray(data)) return;
  const t = getChartTheme();
  const labels = data.map(d => d.datetime ? d.datetime.slice(11, 19) : d.time);
  const tData  = data.map(d => parseFloat(d.temperature));
  const hData  = data.map(d => parseFloat(d.humidity));
  const rData  = data.map(d => parseFloat(d.rainfall));
  const sData  = data.map(d => parseFloat(d.soil_moisture));
  lastRainData = rData;
  lastHistoryStatuses = data.map(d => d.status || 'SAFE');

  tempChart.data.labels = labels;
  tempChart.data.datasets[0].data = tData;
  tempChart.data.datasets[1].data = hData;

  rainChart.data.labels = labels;
  rainChart.data.datasets[0].data = rData;
  const barColors = rData.map(v => getRainBarColor(v, t));
  rainChart.data.datasets[0].backgroundColor = barColors;
  rainChart.data.datasets[0].borderColor = barColors;

  soilChart.data.labels = labels;
  soilChart.data.datasets[0].data = sData;

  tempChart.update('none');
  rainChart.update('none');
  soilChart.update('none');
}

function applyChartTheme() {
  if (!tempChart || !rainChart || !soilChart) return;
  const t = getChartTheme();
  Chart.defaults.color = t.tick;

  tempChart.data.datasets[0].borderColor = t.temp;
  tempChart.data.datasets[0].backgroundColor = t.tempBg;
  tempChart.data.datasets[1].borderColor = t.hum;
  tempChart.data.datasets[1].backgroundColor = t.humBg;

  soilChart.data.datasets[0].borderColor = t.soil;
  soilChart.data.datasets[0].backgroundColor = t.soilBg;

  if (lastRainData.length) {
    const colors = lastRainData.map(v => getRainBarColor(v, t));
    rainChart.data.datasets[0].backgroundColor = colors;
    rainChart.data.datasets[0].borderColor = colors;
  } else {
    rainChart.data.datasets[0].backgroundColor = t.rain;
    rainChart.data.datasets[0].borderColor = t.rain;
  }

  [tempChart, rainChart, soilChart].forEach(ch => {
    ch.options.plugins.legend.labels.color = t.tick;
    ch.options.plugins.tooltip.backgroundColor = t.tipBg;
    ch.options.plugins.tooltip.titleColor = t.tipTitle;
    ch.options.plugins.tooltip.bodyColor = t.tipBody;
    ch.options.plugins.tooltip.borderColor = t.border;
    ['x', 'y', 'y1'].forEach(ax => {
      if (!ch.options.scales[ax]) return;
      if (ch.options.scales[ax].grid) ch.options.scales[ax].grid.color = t.grid;
      if (ch.options.scales[ax].ticks) ch.options.scales[ax].ticks.color = t.tick;
      if (ch.options.scales[ax].border) ch.options.scales[ax].border.color = t.border;
      if (ch.options.scales[ax].title) ch.options.scales[ax].title.color = t.tick;
    });
    ch.update('none');
  });
}

window.SlopeGuardCharts = {
  updateFromHistory: updateChartsFromHistory,
  refreshTheme: applyChartTheme,
};

document.addEventListener('DOMContentLoaded', () => {
  initCharts();
  window.addEventListener('sg-theme-change', applyChartTheme);
});

let tempChart, rainChart, soilChart;
let lastRainData = [];

function tok(name, fallback) {
  const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
  return v || fallback;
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
        cornerRadius: 8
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

/* Unified with sensor node firmware thresholds (7.5 / 15 / 30 mm) */
function getRainBarColor(v, t) {
  if (v >= 30)  return t.danger;
  if (v >= 15)  return t.warn;
  if (v >= 7.5) return t.caution;
  return t.rain;
}

function initCharts() {
  const tempEl = document.getElementById('tempChart');
  const rainEl = document.getElementById('rainChart');
  const soilEl = document.getElementById('soilChart');
  if (!tempEl || !rainEl || !soilEl || typeof Chart === 'undefined') return;

  const t = getChartTheme();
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
    data: {
      labels: [...el],
      datasets: [{ label: 'Rainfall (mm)', data: [...ed], backgroundColor: t.rain, borderColor: t.rain, borderWidth: 1, borderRadius: 4 }]
    },
    options: { ...baseOpts }
  });

  soilChart = new Chart(soilEl, {
    type: 'line',
    data: {
      labels: [...el],
      datasets: [{ label: 'Soil Moisture (%)', data: [...ed], borderColor: t.soil, backgroundColor: t.soilBg, borderWidth: 2.5, pointRadius: 3, tension: 0.4, fill: true }]
    },
    options: { ...baseOpts }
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

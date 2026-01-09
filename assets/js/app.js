(() => {
  const chartRegistry = {};
  const LOG_LEVELS = {
    DEBUG: 10,
    INFO: 20,
    WARN: 30,
    ERROR: 40,
    FATAL: 50,
  };
  const LOG_SENSITIVE_KEYS = ['password', 'passwd', 'token', 'secret', 'api_key', 'apikey', 'authorization'];
  if (typeof Chart !== 'undefined') {
    Chart.defaults.color = '#e6e9f2';
    if (Chart.defaults.plugins && Chart.defaults.plugins.legend && Chart.defaults.plugins.legend.labels) {
      Chart.defaults.plugins.legend.labels.color = '#e6e9f2';
    }
  }
  const env = (() => {
    const host = window.location.hostname;
    if (host === 'localhost' || host === '127.0.0.1' || host === '::1') {
      return 'development';
    }
    return 'production';
  })();
  const MIN_LOG_LEVEL = env === 'production' ? LOG_LEVELS.INFO : LOG_LEVELS.DEBUG;
  const MAX_CONTEXT_LENGTH = 240;
  const API_BASE = (() => {
    const path = window.location.pathname || '';
    const lower = path.toLowerCase();
    const marker = '/frontend/';
    const idx = lower.indexOf(marker);
    if (idx >= 0) {
      return path.slice(0, idx);
    }
    if (lower.endsWith('/frontend')) {
      return path.slice(0, -'/frontend'.length);
    }
    return '';
  })();
  const normalizeBase = (base) => {
    if (base === '/' || base === '') {
      return '';
    }
    return base.endsWith('/') ? base.slice(0, -1) : base;
  };
  const BASE_PATH = normalizeBase(API_BASE);
  const resolveApiUrl = (url) => {
    if (typeof url !== 'string') {
      return url;
    }
    if (url.startsWith('/api/')) {
      return `${BASE_PATH}${url}`;
    }
    return url;
  };
  const LOG_ENDPOINT = resolveApiUrl('/api/logs/frontend.php');
  const LOGGING_DISABLED_KEY = 'disable_tracking_logs';

  const readCookieValue = (name) => {
    if (!document.cookie) {
      return '';
    }
    const cookies = document.cookie.split(';');
    for (const cookie of cookies) {
      const [rawName, ...rest] = cookie.trim().split('=');
      if (rawName === name) {
        return decodeURIComponent(rest.join('='));
      }
    }
    return '';
  };

  const writeLoggingCookie = (disabled) => {
    try {
      const value = disabled ? 'true' : 'false';
      const maxAge = disabled ? 31536000 : 0;
      document.cookie = `${LOGGING_DISABLED_KEY}=${value}; Max-Age=${maxAge}; Path=/; SameSite=Lax`;
    } catch (err) {
      // Ignore cookie write failures.
    }
  };

  const readLoggingDisabled = () => {
    try {
      if (window.localStorage) {
        const stored = window.localStorage.getItem(LOGGING_DISABLED_KEY);
        if (stored === 'true') {
          return true;
        }
      }
    } catch (err) {
      // Ignore storage failures.
    }

    return readCookieValue(LOGGING_DISABLED_KEY) === 'true';
  };

  let loggingDisabled = readLoggingDisabled();
  writeLoggingCookie(loggingDisabled);

  const setLoggingDisabled = (disabled) => {
    loggingDisabled = Boolean(disabled);
    try {
      if (window.localStorage) {
        window.localStorage.setItem(LOGGING_DISABLED_KEY, loggingDisabled ? 'true' : 'false');
      }
    } catch (err) {
      // Ignore storage failures.
    }
    writeLoggingCookie(loggingDisabled);
  };

  const formatLogValue = (value) => {
    if (value === null || value === undefined) {
      return '';
    }
    if (typeof value === 'boolean') {
      return value ? 'true' : 'false';
    }
    if (typeof value === 'number') {
      return String(value);
    }
    if (typeof value === 'object') {
      try {
        return JSON.stringify(value).slice(0, MAX_CONTEXT_LENGTH);
      } catch (err) {
        return '[unserializable]';
      }
    }

    return String(value).replace(/[\r\n\t]+/g, ' ').slice(0, MAX_CONTEXT_LENGTH);
  };

  const sanitizeContext = (context = {}) => {
    const sanitized = {};
    Object.entries(context).forEach(([key, value]) => {
      if (value === null || value === undefined || value === '') {
        return;
      }

      const lowerKey = key.toLowerCase();
      if (LOG_SENSITIVE_KEYS.some((needle) => lowerKey.includes(needle))) {
        sanitized[key] = '***';
        return;
      }

      sanitized[key] = formatLogValue(value);
    });

    return sanitized;
  };

  const formatContext = (context = {}, alreadySanitized = false) => {
    const sanitized = alreadySanitized ? context : sanitizeContext(context);
    return Object.entries(sanitized)
      .map(([key, value]) => `${key}=${value}`)
      .join(' ');
  };

  const sendLogToServer = (entry) => {
    if (!LOG_ENDPOINT) {
      return;
    }

    try {
      const payload = JSON.stringify(entry);
      if (!payload) {
        return;
      }

      if (navigator.sendBeacon) {
        const blob = new Blob([payload], { type: 'application/json' });
        navigator.sendBeacon(LOG_ENDPOINT, blob);
        return;
      }

      fetch(LOG_ENDPOINT, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: payload,
        keepalive: true,
      }).catch(() => {});
    } catch (err) {
      // Ignore logging transport failures.
    }
  };

  const writeLog = (level, module, action, message, context = {}) => {
    if (loggingDisabled) {
      return;
    }
    if (LOG_LEVELS[level] < MIN_LOG_LEVEL) {
      return;
    }

    const timestamp = new Date().toISOString();
    const sanitizedContext = sanitizeContext(context);
    const contextText = formatContext(sanitizedContext, true);
    let line = `[${timestamp}] [${level}] [FRONTEND] [${module}] [${action}] - ${message}`;
    if (contextText) {
      line += ` | ${contextText}`;
    }

    if (level === 'ERROR' || level === 'FATAL') {
      console.error(line);
    } else if (level === 'WARN') {
      console.warn(line);
    } else {
      console.log(line);
    }

    const page = document.body && document.body.dataset ? document.body.dataset.page : undefined;
    const correlationId = sanitizedContext.correlation_id || sanitizedContext.request_id;
    sendLogToServer({
      timestamp,
      level,
      module,
      action,
      message,
      context: sanitizedContext,
      page,
      env,
      correlation_id: correlationId,
    });
  };

  const logDebug = (module, action, message, context) => {
    writeLog('DEBUG', module, action, message, context);
  };
  const logInfo = (module, action, message, context) => {
    writeLog('INFO', module, action, message, context);
  };
  const logWarn = (module, action, message, context) => {
    writeLog('WARN', module, action, message, context);
  };
  const logError = (module, action, message, context) => {
    writeLog('ERROR', module, action, message, context);
  };

  const createRequestId = () => {
    if (window.crypto && window.crypto.getRandomValues) {
      const bytes = new Uint8Array(8);
      window.crypto.getRandomValues(bytes);
      return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    }

    return `req_${Math.random().toString(16).slice(2)}`;
  };

  const formatNumber = (value) => {
    const num = Number(value || 0);
    return num.toLocaleString('en-US');
  };

  const DISPLAY_DATE_FORMATTER = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  });

  const DISPLAY_MONTH_FORMATTER = new Intl.DateTimeFormat('en-GB', {
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  });

  const formatDisplayDate = (value) => {
    if (!value) {
      return '';
    }

    const text = String(value).trim();
    const parts = text.split('-');
    if (parts.length === 3) {
      const year = Number(parts[0]);
      const month = Number(parts[1]);
      const day = Number(parts[2]);
      if (Number.isFinite(year) && Number.isFinite(month) && Number.isFinite(day)) {
        return DISPLAY_DATE_FORMATTER.format(new Date(Date.UTC(year, month - 1, day)));
      }
    }

    const parsed = new Date(text);
    if (Number.isNaN(parsed.getTime())) {
      return text;
    }

    return DISPLAY_DATE_FORMATTER.format(parsed);
  };

  const formatDisplayMonth = (value) => {
    if (!value) {
      return '';
    }

    const text = String(value).trim();
    const parts = text.split('-');
    if (parts.length >= 2) {
      const year = Number(parts[0]);
      const month = Number(parts[1]);
      if (Number.isFinite(year) && Number.isFinite(month)) {
        return DISPLAY_MONTH_FORMATTER.format(new Date(Date.UTC(year, month - 1, 1)));
      }
    }

    return text;
  };

  const formatDateRange = (range) => {
    if (!range) {
      return '--';
    }

    const start = formatDisplayDate(range.min);
    const end = formatDisplayDate(range.max);
    if (start && end) {
      return `${start} - ${end}`;
    }
    return start || end || '--';
  };

  const formatCount = (value) => {
    if (value === null || value === undefined || value === '') {
      return '--';
    }
    return formatNumber(value);
  };

  const formatCurrency = (value) => {
    const num = Number(value || 0);
    return num.toLocaleString('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 2 });
  };

  const formatPercent = (value) => {
    const num = Number(value || 0);
    return `${num.toFixed(2)}%`;
  };

  const formatCpl = (value) => {
    if (value === null || value === undefined) {
      return 'n/a';
    }
    return formatCurrency(value);
  };

  const escapeHtml = (value) => {
    const safeValue = value === null || value === undefined ? '' : value;
    return String(safeValue)
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;')
      .replaceAll("'", '&#39;');
  };

  const renderCurrency = (value, type) => {
    if (type === 'sort' || type === 'type') {
      return Number(value || 0);
    }
    return formatCurrency(value);
  };

  const renderNumber = (value, type) => {
    if (type === 'sort' || type === 'type') {
      return Number(value || 0);
    }
    return formatNumber(value);
  };

  const renderPercent = (value, type) => {
    if (type === 'sort' || type === 'type') {
      return Number(value || 0);
    }
    return formatPercent(value);
  };

  const renderCpl = (value, type) => {
    if (type === 'sort' || type === 'type') {
      return value === null || value === undefined ? -1 : Number(value);
    }
    return formatCpl(value);
  };

  const hasDataTables = () => {
    return !!(
      window.jQuery &&
      window.jQuery.fn &&
      (window.jQuery.fn.dataTable || window.jQuery.fn.DataTable)
    );
  };

  const safeIsDataTable = ($table) => {
    try {
      const $ = window.jQuery;
      if ($ && $.fn && $.fn.dataTable && typeof $.fn.dataTable.isDataTable === 'function') {
        return $.fn.dataTable.isDataTable($table[0]);
      }
      if (typeof window.DataTable !== 'undefined' && typeof window.DataTable.isDataTable === 'function') {
        return window.DataTable.isDataTable($table[0]);
      }
      return false;
    } catch (err) {
      return false;
    }
  };

  const initDataTable = (tableId, options = {}) => {
    if (!hasDataTables()) {
      return;
    }

    const $ = window.jQuery;
    const $table = $('#' + tableId);
    if (!$table.length) {
      return;
    }

    if (safeIsDataTable($table)) {
      try {
        $table.DataTable().clear().destroy();
      } catch (err) {
        return;
      }
    }

    $table.DataTable({
      pageLength: 10,
      scrollX: true,
      scrollCollapse: true,
      autoWidth: false,
      fixedHeader: false,
      order: [[3, 'desc']],
      columnDefs: [
        { targets: 0, width: '240px', className: 'dt-body-left dt-head-left' },
        { targets: '_all', className: 'dt-body-left dt-head-left' },
      ],
      drawCallback: function () {
        const api = this.api();
        $(api.table().header()).find('th').css({
          'white-space': 'nowrap',
          'word-break': 'normal',
          height: 'auto',
        });
      },
      ...options,
    });
  };

  const renderCampaignIdLink = (value, type, row) => {
    const rawValue = value === null || value === undefined ? '' : String(value).trim();
    const rowValue = row && row.campaign_id !== null && row.campaign_id !== undefined
      ? String(row.campaign_id).trim()
      : '';
    const campaignId = rawValue !== '' ? rawValue : rowValue;
    if (type === 'sort' || type === 'type' || type === 'filter') {
      return campaignId || '';
    }
    if (!campaignId) {
      return '--';
    }
    const url = `Creative_Performance_Report.html?campaign_id=${encodeURIComponent(campaignId)}`;
    return `<a href="${url}">${escapeHtml(campaignId)}</a>`;
  };

  const fetchJson = async (url, options = {}) => {
    const requestId = createRequestId();
    const method = (options.method || 'GET').toUpperCase();
    const headers = new Headers(options.headers || {});
    headers.set('X-Correlation-Id', requestId);
    if (loggingDisabled) {
      headers.set('X-Disable-Logging', 'true');
    }
    const resolvedUrl = resolveApiUrl(url);

    const requestOptions = {
      ...options,
      headers,
    };

    const start = performance.now();
    logInfo('ApiClient', 'RequestStart', 'API request started.', {
      request_id: requestId,
      method,
      url: resolvedUrl,
    });

    try {
      const response = await fetch(resolvedUrl, requestOptions);
      const durationMs = Math.round(performance.now() - start);
      const correlationId = response.headers.get('X-Correlation-Id');

      if (response.ok) {
        logInfo('ApiClient', 'RequestEnd', 'API request completed.', {
          request_id: requestId,
          status: response.status,
          duration_ms: durationMs,
          correlation_id: correlationId || undefined,
        });
      } else {
        logWarn('ApiClient', 'RequestEnd', 'API request failed.', {
          request_id: requestId,
          status: response.status,
          duration_ms: durationMs,
          correlation_id: correlationId || undefined,
        });
      }

      try {
        return await response.json();
      } catch (error) {
        logError('ApiClient', 'ParseError', 'Failed to parse JSON response.', {
          request_id: requestId,
          status: response.status,
          duration_ms: durationMs,
        });
        throw error;
      }
    } catch (error) {
      const durationMs = Math.round(performance.now() - start);
      logError('ApiClient', 'RequestError', 'API request errored.', {
        request_id: requestId,
        method,
        url: resolvedUrl,
        duration_ms: durationMs,
      });
      throw error;
    }
  };

  const setText = (selector, text) => {
    const el = document.querySelector(selector);
    if (el) {
      el.textContent = text;
    }
  };

  const setHtml = (selector, html) => {
    const el = document.querySelector(selector);
    if (el) {
      el.innerHTML = html;
    }
  };

  const getQueryParam = (key) => {
    if (!window.location || !window.location.search) {
      return '';
    }
    const params = new URLSearchParams(window.location.search);
    const value = params.get(key);
    return value ? value.trim() : '';
  };

  const renderLineChart = (canvasId, labels, data, label, options = {}) => {
    const ctx = document.getElementById(canvasId);
    if (!ctx) {
      return;
    }

    if (typeof Chart === 'undefined') {
      return;
    }

    if (chartRegistry[canvasId]) {
      chartRegistry[canvasId].destroy();
    }

    const color = options.color || '#4fd1c5';
    const fill = options.fill !== undefined ? options.fill : true;
    const backgroundColor = options.backgroundColor || (fill ? 'rgba(79, 209, 197, 0.15)' : color);
    const tickFormatter = options.tickFormatter;
    const tooltipFormatter = options.tooltipFormatter;
    const yTicks = { color: '#97a3b9' };

    if (typeof tickFormatter === 'function') {
      yTicks.callback = (value) => tickFormatter(value);
    }

    const tooltipConfig = tooltipFormatter
      ? {
          callbacks: {
            label: (context) => {
              const value = context.parsed.y;
              return `${label}: ${tooltipFormatter(value)}`;
            },
          },
        }
      : undefined;

    chartRegistry[canvasId] = new Chart(ctx, {
      type: 'line',
      data: {
        labels,
        datasets: [
          {
            label,
            data,
            borderColor: color,
            backgroundColor,
            tension: 0.3,
            fill,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            labels: { color: '#e6e9f2' },
          },
          ...(tooltipConfig ? { tooltip: tooltipConfig } : {}),
        },
        scales: {
          x: {
            ticks: { color: '#97a3b9' },
            grid: { color: 'rgba(36, 50, 79, 0.4)' },
          },
          y: {
            ticks: yTicks,
            grid: { color: 'rgba(36, 50, 79, 0.4)' },
          },
        },
      },
    });
  };

  const renderBarChart = (canvasId, labels, data, label) => {
    const ctx = document.getElementById(canvasId);
    if (!ctx) {
      return;
    }

    if (typeof Chart === 'undefined') {
      return;
    }

    if (chartRegistry[canvasId]) {
      chartRegistry[canvasId].destroy();
    }

    chartRegistry[canvasId] = new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          {
            label,
            data,
            backgroundColor: '#60a5fa',
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            labels: { color: '#e6e9f2' },
          },
        },
        scales: {
          x: {
            ticks: { color: '#97a3b9' },
            grid: { color: 'rgba(36, 50, 79, 0.4)' },
          },
          y: {
            ticks: { color: '#97a3b9' },
            grid: { color: 'rgba(36, 50, 79, 0.4)' },
          },
        },
      },
    });
  };

  const renderHorizontalBarChart = (canvasId, labels, data, label, options = {}) => {
    const ctx = document.getElementById(canvasId);
    if (!ctx) {
      return;
    }

    if (typeof Chart === 'undefined') {
      return;
    }

    if (chartRegistry[canvasId]) {
      chartRegistry[canvasId].destroy();
    }

    const color = options.color || '#4fd1c5';
    const tickFormatter = options.tickFormatter;
    const precision = typeof options.precision === 'number' ? options.precision : 0;
    const tickConfig = { color: '#97a3b9', precision };
    if (typeof tickFormatter === 'function') {
      tickConfig.callback = tickFormatter;
    }

    chartRegistry[canvasId] = new Chart(ctx, {
      type: 'bar',
      data: {
        labels,
        datasets: [
          {
            label,
            data,
            backgroundColor: color,
          },
        ],
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        animation: false,
        plugins: {
          legend: {
            display: false,
          },
        },
        scales: {
          x: {
            ticks: tickConfig,
            grid: { color: 'rgba(36, 50, 79, 0.4)' },
          },
          y: {
            ticks: { color: '#97a3b9' },
            grid: { color: 'rgba(36, 50, 79, 0.4)' },
          },
        },
      },
    });
  };

  const renderFunnelChart = (canvasId, labels, data, label, options = {}) => {
    const ctx = document.getElementById(canvasId);
    if (!ctx) {
      return;
    }

    if (typeof Chart === 'undefined') {
      return;
    }

    let hasFunnelController = false;
    try {
      if (Chart.registry && Chart.registry.getController) {
        hasFunnelController = !!Chart.registry.getController('funnel');
      } else {
        hasFunnelController = !!(Chart.controllers && Chart.controllers.funnel);
      }
    } catch (err) {
      hasFunnelController = false;
    }
    if (!hasFunnelController) {
      const fallbackOptions = {
        ...options,
        color: options.colors || options.color,
      };
      renderHorizontalBarChart(canvasId, labels, data, label, fallbackOptions);
      return;
    }

    if (chartRegistry[canvasId]) {
      chartRegistry[canvasId].destroy();
    }

    const colors = options.colors || options.color || ['#60a5fa', '#4fd1c5', '#f59e0b'];
    const legendTextColor = options.legendTextColor || '#e6e9f2';
    const tooltipFormatter = options.tooltipFormatter || ((value) => formatNumber(value));

    const indexAxis = options.indexAxis || 'y';

    chartRegistry[canvasId] = new Chart(ctx, {
      type: 'funnel',
      data: {
        labels,
        datasets: [
          {
            label,
            data,
            backgroundColor: colors,
            borderWidth: 0,
          },
        ],
      },
      options: {
        indexAxis,
        color: legendTextColor,
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            display: true,
            position: 'top',
            labels: {
              color: legendTextColor,
              generateLabels: (chart) => {
                const labels = chart.data.labels || [];
                const dataset = chart.data.datasets && chart.data.datasets[0] ? chart.data.datasets[0] : {};
                const bg = dataset.backgroundColor || [];
                const border = dataset.borderColor || [];
                const meta = chart.getDatasetMeta(0);

                return labels.map((label, index) => {
                  const fillStyle = Array.isArray(bg) ? bg[index] : bg;
                  const strokeStyle = Array.isArray(border) ? border[index] : border;
                  const visible = typeof chart.getDataVisibility === 'function'
                    ? chart.getDataVisibility(index)
                    : !(meta && meta.data && meta.data[index] ? meta.data[index].hidden : false);
                  return {
                    text: label,
                    fillStyle: fillStyle || '#4fd1c5',
                    strokeStyle: strokeStyle || 'transparent',
                    lineWidth: dataset.borderWidth || 0,
                    hidden: !visible,
                    fontColor: legendTextColor,
                    color: legendTextColor,
                    index,
                    datasetIndex: 0,
                  };
                });
              },
            },
            onClick: (event, legendItem, legend) => {
              const chart = legend.chart;
              const index = legendItem.index;
              if (typeof chart.toggleDataVisibility === 'function') {
                chart.toggleDataVisibility(index);
              } else {
                const meta = chart.getDatasetMeta(0);
                if (meta && meta.data && meta.data[index]) {
                  meta.data[index].hidden = !meta.data[index].hidden;
                }
              }
              chart.update();
            },
          },
          tooltip: {
            callbacks: {
              label: (context) => {
                const raw = context.raw;
                const value = typeof raw === 'number'
                  ? raw
                  : raw && typeof raw.value === 'number'
                    ? raw.value
                    : context.parsed && typeof context.parsed === 'object' && typeof context.parsed.value === 'number'
                      ? context.parsed.value
                      : context.parsed;
                return `${context.label}: ${tooltipFormatter(value)}`;
              },
            },
          },
        },
      },
    });
  };

  const renderScatterChart = (canvasId, points, label, options = {}) => {
    const ctx = document.getElementById(canvasId);
    if (!ctx) {
      return;
    }

    if (typeof Chart === 'undefined') {
      return;
    }

    if (chartRegistry[canvasId]) {
      chartRegistry[canvasId].destroy();
    }

    const color = options.color || '#60a5fa';
    const formatX = options.formatX;
    const formatY = options.formatY;
    const xTitle = options.xTitle || '';
    const yTitle = options.yTitle || '';
    const xTicks = { color: '#97a3b9' };
    const yTicks = { color: '#97a3b9' };

    if (typeof formatX === 'function') {
      xTicks.callback = (value) => formatX(value);
    }

    if (typeof formatY === 'function') {
      yTicks.callback = (value) => formatY(value);
    }

    chartRegistry[canvasId] = new Chart(ctx, {
      type: 'scatter',
      data: {
        datasets: [
          {
            label,
            data: points,
            backgroundColor: color,
            borderColor: color,
            pointRadius: 5,
            pointHoverRadius: 7,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            labels: { color: '#e6e9f2' },
          },
          tooltip: {
            callbacks: {
              label: (context) => {
                const raw = context.raw || {};
                const name = raw.label ? `${raw.label}: ` : '';
                const xValue = typeof formatX === 'function' ? formatX(raw.x) : raw.x;
                const yValue = typeof formatY === 'function' ? formatY(raw.y) : raw.y;
                return `${name}${xValue} / ${yValue}`;
              },
            },
          },
        },
        scales: {
          x: {
            ticks: xTicks,
            grid: { color: 'rgba(36, 50, 79, 0.4)' },
            title: {
              display: xTitle !== '',
              text: xTitle,
              color: '#97a3b9',
            },
          },
          y: {
            ticks: yTicks,
            grid: { color: 'rgba(36, 50, 79, 0.4)' },
            title: {
              display: yTitle !== '',
              text: yTitle,
              color: '#97a3b9',
            },
          },
        },
      },
    });
  };

  const buildScatterPoints = (rows, xKey, yKey, labelKey) => {
    const points = [];
    (rows || []).forEach((row) => {
      const xValue = Number(row[xKey] || 0);
      const yValue = Number(row[yKey] || 0);
      if (!Number.isFinite(xValue) || !Number.isFinite(yValue)) {
        return;
      }
      const label = row[labelKey] || 'Campaign';
      points.push({ x: xValue, y: yValue, label });
    });

    return points;
  };

  const buildTopSpendCampaigns = (rows, limit) => {
    const safeRows = Array.isArray(rows) ? rows : [];
    const top = safeRows
      .map((row) => ({
        name: row.campaign || 'Campaign',
        spend: Number(row.spend || 0),
      }))
      .sort((a, b) => b.spend - a.spend)
      .slice(0, limit);

    return {
      labels: top.map((row) => row.name),
      values: top.map((row) => Number(row.spend.toFixed(2))),
    };
  };

  const buildMonthlyTrend = (labels, spend, leads) => {
    const monthly = {};
    const safeLabels = Array.isArray(labels) ? labels : [];
    const safeSpend = Array.isArray(spend) ? spend : [];
    const safeLeads = Array.isArray(leads) ? leads : [];

    safeLabels.forEach((label, index) => {
      if (!label) {
        return;
      }
      const monthKey = String(label).slice(0, 7);
      if (!monthKey) {
        return;
      }
      if (!monthly[monthKey]) {
        monthly[monthKey] = { spend: 0, leads: 0 };
      }
      monthly[monthKey].spend += Number(safeSpend[index] || 0);
      monthly[monthKey].leads += Number(safeLeads[index] || 0);
    });

    const keys = Object.keys(monthly).sort();
    return {
      labels: keys.map((key) => formatDisplayMonth(key)),
      spend: keys.map((key) => Number(monthly[key].spend.toFixed(2))),
      leads: keys.map((key) => monthly[key].leads),
    };
  };

  const buildObjectiveOutcomeMatrix = (rows) => {
    const map = {};
    (rows || []).forEach((row) => {
      const objective = row.objective || 'Unspecified';
      if (!map[objective]) {
        map[objective] = { spend: 0, leads: 0 };
      }
      map[objective].spend += Number(row.spend || 0);
      map[objective].leads += Number(row.leads || 0);
    });

    return Object.entries(map).map(([objective, values]) => ({
      x: Number(values.spend.toFixed(2)),
      y: values.leads,
      label: objective,
    }));
  };

  const buildCplTrend = (trend = {}) => {
    if (Array.isArray(trend.cpl)) {
      return trend.cpl;
    }
    if (!Array.isArray(trend.spend) || !Array.isArray(trend.leads)) {
      return [];
    }
    return trend.leads.map((lead, index) => {
      const leads = Number(lead || 0);
      if (leads <= 0) {
        return null;
      }
      const spend = Number(trend.spend[index] || 0);
      return Number((spend / leads).toFixed(2));
    });
  };

  const buildConversionRateTrend = (trend = {}) => {
    if (Array.isArray(trend.conversion_rate)) {
      return trend.conversion_rate;
    }
    if (!Array.isArray(trend.leads) || !Array.isArray(trend.clicks)) {
      return [];
    }
    return trend.leads.map((lead, index) => {
      const clicks = Number(trend.clicks[index] || 0);
      if (clicks <= 0) {
        return 0;
      }
      return Number(((Number(lead || 0) / clicks) * 100).toFixed(2));
    });
  };

  const formatNullableCurrency = (value) => {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
      return 'n/a';
    }
    return formatCurrency(value);
  };

  const formatNullablePercent = (value) => {
    if (value === null || value === undefined || Number.isNaN(Number(value))) {
      return 'n/a';
    }
    return formatPercent(value);
  };

  const fillKpis = (data) => {
    if (!data) {
      return;
    }

    document.querySelectorAll('[data-kpi]').forEach((el) => {
      const key = el.dataset.kpi;
      let value = data[key];
      if (key === 'spend' || key === 'cpc' || key === 'cpl') {
        el.textContent = key === 'cpl' ? formatCpl(value) : formatCurrency(value);
        return;
      }
      if (key === 'ctr' || key === 'conversion_rate' || key === 'lead_rate') {
        el.textContent = formatPercent(value);
        return;
      }
      el.textContent = formatNumber(value);
    });
  };

  const setRoiValue = (summary) => {
    const roiValueEl = document.getElementById('roiValue');
    if (!roiValueEl) {
      return;
    }

    const roiMetric = summary && summary.roi;
    if (roiMetric !== null && roiMetric !== undefined && Number.isFinite(Number(roiMetric))) {
      roiValueEl.textContent = `${Number(roiMetric).toFixed(2)}x`;
      return;
    }

    const leadCount = Number(summary && summary.leads ? summary.leads : 0);
    roiValueEl.textContent = leadCount > 0 ? 'Needs revenue input' : 'Not measurable';
  };

  const setCountValue = (selector, value) => {
    const el = document.querySelector(selector);
    if (!el) {
      return;
    }
    el.textContent = formatCount(value);
  };

  const setKpiValue = (key, text) => {
    const el = document.querySelector(`[data-kpi="${key}"]`);
    if (el) {
      el.textContent = text;
    }
  };

  let overviewSummaryPromise = null;

  const getOverviewSummary = async () => {
    if (overviewSummaryPromise) {
      return overviewSummaryPromise;
    }

    overviewSummaryPromise = (async () => {
      try {
        const res = await fetchJson('/api/reports/overview.php');
        const data = res && res.data ? res.data : null;
        if (!data || !data.available) {
          return null;
        }
        return {
          summary: data.summary || {},
          counts: data.counts || {},
        };
      } catch (err) {
        logWarn('Overview', 'SummaryFetchFailed', 'Failed to load overview summary.', {
          error: err ? formatLogValue(err) : 'unknown',
        });
        return null;
      }
    })();

    return overviewSummaryPromise;
  };

  const applyOverviewCounts = (counts = {}) => {
    setCountValue('#totalCampaigns', counts.campaigns);
    setCountValue('#totalCreatives', counts.creatives);
  };

  const applyOverviewSummary = (summary, counts) => {
    if (summary) {
      fillKpis(summary);
      setRoiValue(summary);
    }
    if (counts) {
      applyOverviewCounts(counts);
    }
  };

  const initOverview = async () => {
    const res = await fetchJson('/api/reports/overview.php');
    const data = res.data;

    logInfo('Overview', 'DataLoaded', 'Overview data loaded.', {
      available: data && data.available,
    });

    if (!data.available) {
      logWarn('Overview', 'DataUnavailable', 'Overview data unavailable.', {
        message: data.message,
      });
      setHtml('#dataStatus', `<div class="alert-panel">${data.message}</div>`);
      setText('#executiveInsight', 'Upload campaign data to unlock the executive insight summary.');
      return;
    }

    fillKpis(data.summary);
    const reportingRange = data.reporting_period || data.date_range;
    if (reportingRange && (reportingRange.min || reportingRange.max)) {
      setText('#dateRange', formatDateRange(reportingRange));
    }
    const counts = data.counts || {};
    setText('#totalCampaigns', formatCount(counts.campaigns));
    setText('#totalCreatives', formatCount(counts.creatives));

    const rows = Array.isArray(data.rows) ? data.rows : [];
    const summary = data.summary || {};
    setRoiValue(summary);
    const trend = data.trend || { labels: [], spend: [], leads: [], roi: [] };
    const topSpend = buildTopSpendCampaigns(rows, 5);
    const spendLeadPoints = buildScatterPoints(rows, 'spend', 'leads', 'campaign');
    const spendClickPoints = buildScatterPoints(rows, 'spend', 'clicks', 'campaign');
    const ctrCpcPoints = buildScatterPoints(rows, 'cpc', 'ctr', 'campaign');
    const monthlyTrend = buildMonthlyTrend(trend.labels, trend.spend, trend.leads);
    const conversionRateTrend = buildConversionRateTrend(trend);
    const cplTrend = buildCplTrend(trend);
    const objectiveOutcomePoints = buildObjectiveOutcomeMatrix(rows);
    const roiTrend = Array.isArray(trend.roi) ? trend.roi : [];

    renderBarChart('objectiveChart', data.objectives.labels, data.objectives.values, 'Spend by Objective');
    renderScatterChart('spendLeadsChart', spendLeadPoints, 'Spend vs Leads', {
      xTitle: 'Spend',
      yTitle: 'Leads',
      formatX: formatCurrency,
      formatY: formatNumber,
      color: '#4fd1c5',
    });
    renderScatterChart('spendClicksChart', spendClickPoints, 'Spend vs Clicks', {
      xTitle: 'Spend',
      yTitle: 'Clicks',
      formatX: formatCurrency,
      formatY: formatNumber,
      color: '#f59e0b',
    });
    renderScatterChart('ctrCpcChart', ctrCpcPoints, 'CTR vs CPC', {
      xTitle: 'CPC',
      yTitle: 'CTR',
      formatX: formatCurrency,
      formatY: formatPercent,
      color: '#60a5fa',
    });
    renderLineChart('roiTrendChart', trend.labels, roiTrend, 'ROI', {
      color: '#f59e0b',
      fill: false,
      tickFormatter: (value) => `${Number(value).toFixed(2)}x`,
      tooltipFormatter: (value) => `${Number(value).toFixed(2)}x`,
    });
    renderLineChart('conversionRateTrendChart', trend.labels, conversionRateTrend, 'Conversion Rate', {
      color: '#22c55e',
      fill: false,
      tickFormatter: (value) => formatPercent(value),
      tooltipFormatter: (value) => formatNullablePercent(value),
    });
    renderFunnelChart(
      'funnelChart',
      ['Impressions', 'Clicks', 'Leads'],
      [summary.impressions || 0, summary.clicks || 0, summary.leads || 0],
      'Click Lead Funnel',
      {
        colors: ['#60a5fa', '#4fd1c5', '#f59e0b'],
        tooltipFormatter: (value) => formatNumber(value),
      }
    );
    renderLineChart('cplTrendChart', trend.labels, cplTrend, 'CPL', {
      color: '#38bdf8',
      fill: false,
      tickFormatter: (value) => formatCurrency(value),
      tooltipFormatter: (value) => formatNullableCurrency(value),
    });
    renderHorizontalBarChart(
      'topSpendCampaignsChart',
      topSpend.labels,
      topSpend.values,
      'Top Spend Campaigns',
      {
        color: '#60a5fa',
        tickFormatter: (value) => formatCurrency(value),
        precision: 2,
      }
    );
    renderLineChart('monthlyTrendChart', monthlyTrend.labels, monthlyTrend.spend, 'Spend');
    renderScatterChart('objectiveOutcomeMatrixChart', objectiveOutcomePoints, 'Objective vs Outcome', {
      xTitle: 'Spend',
      yTitle: 'Leads',
      formatX: formatCurrency,
      formatY: formatNumber,
      color: '#a3e635',
    });

    const status = data.status || {};
    if (status.creative && !status.creative.available) {
      setHtml('#creativeStatus', '<span class="status-pill off">Creative CSV missing</span>');
    }
    if (status.demographics && !status.demographics.available) {
      setHtml('#demographicStatus', '<span class="status-pill off">Demographics CSV missing</span>');
    }

    if (status.creative && status.creative.available) {
      try {
        const creativeRes = await fetchJson('/api/reports/creative.php');
        const creativeData = creativeRes.data;
        if (creativeData && creativeData.available) {
          const creativeRows = Array.isArray(creativeData.rows) ? creativeData.rows : [];
          const creativePoints = buildScatterPoints(creativeRows, 'ctr', 'conversion_rate', 'creative');
          renderScatterChart('ctrConversionCreativeChart', creativePoints, 'CTR vs Conversion Rate', {
            xTitle: 'CTR',
            yTitle: 'Conversion Rate',
            formatX: formatPercent,
            formatY: formatPercent,
            color: '#f97316',
          });
        }
      } catch (err) {
        logWarn('Overview', 'CreativeChartFailed', 'Failed to load creative conversion chart.', {
          error: err ? formatLogValue(err) : 'unknown',
        });
      }
    }

    const insight = await fetchJson('/api/reports/executive_insight.php');
    if (insight.data) {
      setText('#executiveInsight', insight.data.insight);
      if (insight.data.note) {
        setText('#insightNote', insight.data.note);
      }
      logInfo('Overview', 'InsightLoaded', 'Executive insight loaded.', {
        source: insight.data.source || 'system',
      });
    }
  };

  const initCampaign = async () => {
    const res = await fetchJson('/api/reports/campaign.php');
    const data = res.data;

    logInfo('Campaign', 'DataLoaded', 'Campaign data loaded.', {
      available: data && data.available,
    });

    if (!data.available) {
      logWarn('Campaign', 'DataUnavailable', 'Campaign data unavailable.', {
        message: data.message,
      });
      setHtml('#dataStatus', `<div class="alert-panel">${data.message}</div>`);
      return;
    }

    const summary = data.summary || {};
    fillKpis(summary);
    if (data.date_range && (data.date_range.min || data.date_range.max)) {
      setText('#dateRange', formatDateRange(data.date_range));
    }

    setRoiValue(summary);
    setCountValue('#totalCampaigns', Array.isArray(data.rows) ? data.rows.length : null);

    const overviewSummary = await getOverviewSummary();
    if (overviewSummary && overviewSummary.counts) {
      applyOverviewCounts(overviewSummary.counts);
    }

    const tableEl = $('#campaignTable');
    if (tableEl.length) {
      tableEl.DataTable({
        data: data.rows,
        destroy: true,
        pageLength: 10,
        scrollX: true,
        scrollCollapse: true,
        autoWidth: false,
        order: [[6, 'desc']],
        columns: [
          { data: 'campaign' },
          { data: 'campaign_id', render: renderCampaignIdLink },
          { data: 'objective' },
          { data: 'status' },
          { data: 'start_date' },
          { data: 'end_date' },
          { data: 'spend', render: renderCurrency },
          { data: 'impressions', render: renderNumber },
          { data: 'clicks', render: renderNumber },
          { data: 'ctr', render: renderPercent },
          { data: 'cpc', render: renderCurrency },
          { data: 'leads', render: renderNumber },
          { data: 'cpl', render: renderCpl },
          { data: 'roi' },
          { data: 'assessment' },
        ],
      });
    }
  };

  const initCreative = async () => {
    const campaignId = getQueryParam('campaign_id') || getQueryParam('campaignId');
    const endpoint = campaignId
      ? `/api/reports/creative.php?campaign_id=${encodeURIComponent(campaignId)}`
      : '/api/reports/creative.php';
    const res = await fetchJson(endpoint);
    const data = res.data;

    logInfo('Creative', 'DataLoaded', 'Creative data loaded.', {
      available: data && data.available,
    });

    if (!data.available) {
      logWarn('Creative', 'DataUnavailable', 'Creative data unavailable.', {
        message: data.message,
      });
      setHtml('#dataStatus', `<div class="alert-panel">${data.message}</div>`);
      return;
    }

    const summary = data.summary || {};
    fillKpis(summary);
    setRoiValue(summary);
    setCountValue('#totalCreatives', summary.creatives);

    const overviewSummary = await getOverviewSummary();
    if (overviewSummary && overviewSummary.counts) {
      applyOverviewCounts(overviewSummary.counts);
    }

    const tableEl = $('#creativeTable');
    if (tableEl.length) {
      tableEl.DataTable({
        data: data.rows,
        destroy: true,
        pageLength: 10,
        scrollX: true,
        scrollCollapse: true,
        autoWidth: false,
        order: [[2, 'desc']],
        columns: [
          { data: 'creative' },
          { data: 'headline' },
          { data: 'spend', render: renderCurrency },
          { data: 'impressions', render: renderNumber },
          { data: 'clicks', render: renderNumber },
          { data: 'ctr', render: renderPercent },
        ],
      });
    }

    if (campaignId) {
      setHtml('#dataStatus', `<span class="status-pill">Filtered to Campaign ID ${escapeHtml(campaignId)}</span>`);
    }
  };

  const initDemographics = async () => {
    const statusEl = document.getElementById('dataStatus');
    const tabButtons = Array.from(document.querySelectorAll('.demographics-tab'));
    const tabPanels = Array.from(document.querySelectorAll('.tab-panel'));
    const chartIdsByTab = {
      company: ['companyNameChart', 'companyIndustryChart'],
      audience: ['seniorityChart', 'jobTitleChart', 'jobFunctionChart'],
      geo: ['geoChart', 'locationChart', 'countyChart', 'dmaChart'],
    };

    const escapeHtml = (value) => {
      const safeValue = value === null || value === undefined ? '' : value;
      return String(safeValue)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
    };

    const setStatus = (message, tone, note) => {
      if (!statusEl) {
        return;
      }

      if (!message && !note) {
        statusEl.innerHTML = '';
        return;
      }

      const baseClass = tone === 'error' ? 'alert-panel' : 'status-pill';
      const messageHtml = message ? `<div class="${baseClass}">${escapeHtml(message)}</div>` : '';
      const noteHtml = note ? `<div class="text-muted small mt-2">${escapeHtml(note)}</div>` : '';
      statusEl.innerHTML = `${messageHtml}${noteHtml}`;
    };

    const num = (value) => {
      if (value === null || value === undefined) {
        return 0;
      }
      const cleaned = String(value).replace(/,/g, '').replace(/%/g, '').trim();
      const parsed = Number(cleaned);
      return Number.isFinite(parsed) ? parsed : 0;
    };

    const cleanLabel = (value) => {
      const safeValue = value === null || value === undefined ? '' : value;
      const text = String(safeValue).trim();
      if (!text) {
        return '';
      }
      if (text.startsWith('"') && text.endsWith('"')) {
        return text.slice(1, -1).trim();
      }
      return text;
    };

    const emptyTable = (tbody, message) => {
      tbody.innerHTML = `<tr><td colspan="14">${escapeHtml(message)}</td></tr>`;
    };

    const parseLinkedInDemographics = (text) => {
      const lines = String(text || '').split(/\r?\n/);
      const sections = {};
      let current = null;

      lines.forEach((rawLine) => {
        const line = rawLine.replace(/^\uFEFF/, '');
        if (!line.trim()) {
          return;
        }

        if (/Segment\tImpressions/i.test(line)) {
          const parts = line.split('\t');
          const name = cleanLabel(parts[0]);
          current = { name, columns: parts, rows: [] };
          if (name) {
            sections[name] = current;
          }
          return;
        }

        if (!current) {
          return;
        }

        current.rows.push(line.split('\t'));
      });

      return sections;
    };

    const aggregate = (rows) => {
      const map = {};

      (rows || []).forEach((row) => {
        const label = cleanLabel(row[0]);
        if (!label) {
          return;
        }

        const entry = {
          imp: num(row[1]),
          impPct: row[2] || '',
          clk: num(row[3]),
          clkPct: row[4] || '',
          ctr: row[5] || '',
          conv: num(row[6]),
          convPct: row[7] || '',
          convRate: row[8] || '',
          sends: num(row[9]),
          sendsPct: row[10] || '',
          opens: num(row[11]),
          opensPct: row[12] || '',
          openRate: row[13] || '',
        };

        if (!map[label]) {
          map[label] = { ...entry };
          return;
        }

        map[label].imp += entry.imp;
        map[label].clk += entry.clk;
        map[label].conv += entry.conv;
        map[label].sends += entry.sends;
        map[label].opens += entry.opens;

        map[label].impPct = entry.impPct;
        map[label].clkPct = entry.clkPct;
        map[label].ctr = entry.ctr;
        map[label].convPct = entry.convPct;
        map[label].convRate = entry.convRate;
        map[label].sendsPct = entry.sendsPct;
        map[label].opensPct = entry.opensPct;
        map[label].openRate = entry.openRate;
      });

      return map;
    };

    const fillTable = (tbodyId, map, limit) => {
      const tbody = document.getElementById(tbodyId);
      if (!tbody) {
        return;
      }

      const entries = Object.entries(map || {})
        .sort((a, b) => (b[1].clk - a[1].clk) || (b[1].imp - a[1].imp))
        .slice(0, limit);

      if (!entries.length) {
        emptyTable(tbody, 'No data found for this segment in the uploaded data.');
        return;
      }

      const numberCell = (value) => `<td data-order="${value}">${formatNumber(value)}</td>`;
      const textCell = (value) => `<td>${escapeHtml(value || '')}</td>`;

      tbody.innerHTML = entries
        .map(([label, values]) => `
          <tr>
            <td>${escapeHtml(label)}</td>
            ${numberCell(values.imp)}
            ${textCell(values.impPct)}
            ${numberCell(values.clk)}
            ${textCell(values.clkPct)}
            ${textCell(values.ctr)}
            ${numberCell(values.conv)}
            ${textCell(values.convPct)}
            ${textCell(values.convRate)}
            ${numberCell(values.sends)}
            ${textCell(values.sendsPct)}
            ${numberCell(values.opens)}
            ${textCell(values.opensPct)}
            ${textCell(values.openRate)}
          </tr>
        `)
        .join('');
    };

    const renderSegmentChart = (canvasId, map, topN) => {
      const entries = Object.entries(map || {})
        .sort((a, b) => (b[1].clk - a[1].clk) || (b[1].imp - a[1].imp))
        .slice(0, topN);

      if (!entries.length) {
        if (chartRegistry[canvasId]) {
          chartRegistry[canvasId].destroy();
          delete chartRegistry[canvasId];
        }
        return;
      }

      const labels = entries.map(([label]) => label);
      const values = entries.map(([, value]) => value.clk);
      renderHorizontalBarChart(canvasId, labels, values, 'Clicks');
    };

    const renderAll = (maps) => {
      fillTable('tblCompany', maps.company, 300);
      fillTable('tblCompanyIndustry', maps.companyIndustry, 300);
      fillTable('tblSeniority', maps.seniority, 200);
      fillTable('tblJobTitle', maps.jobTitle, 300);
      fillTable('tblJobFunction', maps.jobFunction, 200);
      fillTable('tblGeo', maps.geo, 300);
      fillTable('tblLocation', maps.location, 300);
      fillTable('tblCounty', maps.county, 300);
      fillTable('tblDMA', maps.dma, 300);

      initDataTable('dtCompany');
      initDataTable('dtCompanyIndustry');
      initDataTable('dtSeniority');
      initDataTable('dtJobTitle');
      initDataTable('dtJobFunction');
      initDataTable('dtGeo');
      initDataTable('dtLocation');
      initDataTable('dtCounty');
      initDataTable('dtDMA');

      renderSegmentChart('companyNameChart', maps.company, 10);
      renderSegmentChart('companyIndustryChart', maps.companyIndustry, 15);
      renderSegmentChart('seniorityChart', maps.seniority, 10);
      renderSegmentChart('jobTitleChart', maps.jobTitle, 10);
      renderSegmentChart('jobFunctionChart', maps.jobFunction, 15);
      renderSegmentChart('geoChart', maps.geo, 10);
      renderSegmentChart('locationChart', maps.location, 10);
      renderSegmentChart('countyChart', maps.county, 10);
      renderSegmentChart('dmaChart', maps.dma, 15);
    };

    const updateKpis = (companyMap, hasConversions) => {
      let impressions = 0;
      let clicks = 0;
      let conversions = 0;

      Object.values(companyMap || {}).forEach((value) => {
        impressions += value.imp || 0;
        clicks += value.clk || 0;
        conversions += value.conv || 0;
      });

      setKpiValue('impressions', formatNumber(impressions));
      setKpiValue('clicks', formatNumber(clicks));
      setKpiValue('ctr', impressions ? formatPercent((clicks / impressions) * 100) : '--');
      setKpiValue('engagements', 'n/a');
      setKpiValue('spend', 'n/a');
      setKpiValue('cpc', 'n/a');
      setKpiValue('cpl', 'n/a');
      setKpiValue('leads', hasConversions ? formatNumber(conversions) : 'n/a');
      setText('#roiValue', 'n/a');
    };

    const pickSection = (sections, names) => {
      const keys = Object.keys(sections);
      for (const name of names) {
        if (sections[name]) {
          return sections[name];
        }
        const match = keys.find((key) => key.toLowerCase() === name.toLowerCase());
        if (match) {
          return sections[match];
        }
      }
      return null;
    };

    const showTab = (tabKey) => {
      tabButtons.forEach((btn) => {
        btn.classList.toggle('active', btn.dataset.tab === tabKey);
      });

      tabPanels.forEach((panel) => {
        panel.classList.toggle('active', panel.id === `tab-${tabKey}`);
      });

      const panel = document.getElementById(`tab-${tabKey}`);
      if (panel && hasDataTables()) {
        const $ = window.jQuery;
        panel.querySelectorAll('table').forEach((table) => {
          const $table = $(table);
          if (safeIsDataTable($table)) {
            $table.DataTable().columns.adjust();
          }
        });
      }

      (chartIdsByTab[tabKey] || []).forEach((chartId) => {
        const chart = chartRegistry[chartId];
        if (chart && typeof chart.resize === 'function') {
          try {
            chart.resize();
          } catch (err) {
            // no-op
          }
        }
      });
    };

    tabButtons.forEach((btn) => {
      btn.addEventListener('click', () => showTab(btn.dataset.tab));
    });

    let response;
    try {
      response = await fetchJson('/api/reports/demographics.php');
    } catch (err) {
      logError('Demographics', 'RequestFailed', 'Failed to fetch demographics data.', {
        error: err ? formatLogValue(err) : 'unknown',
      });
      setStatus('Unable to load demographics data.', 'error', 'Check the LinkedIn Source Data Upload.');
      return;
    }

    const data = response && response.data ? response.data : {};
    logInfo('Demographics', 'DataLoaded', 'Demographics data loaded.', {
      available: data && data.available,
    });

    if (!data || !data.available) {
      logWarn('Demographics', 'DataUnavailable', 'Demographics data unavailable.', {
        message: data ? data.message : 'No response.',
      });
      setStatus(data && data.message ? data.message : 'Demographics CSV not uploaded yet.', 'error');
      return;
    }

    if (!data.raw) {
      logWarn('Demographics', 'DataMissing', 'Demographics raw content missing.', {});
      setStatus('Demographics CSV content missing.', 'error');
      return;
    }

    let sections;
    try {
      sections = parseLinkedInDemographics(data.raw);
    } catch (err) {
      const message = err && err.message ? err.message : 'Unknown parsing error.';
      logError('Demographics', 'ParseFailed', 'Failed to parse demographics data.', {
        error: message,
      });
      setStatus('Failed to parse demographics data.', 'error', message);
      return;
    }

    const sectionKeys = Object.keys(sections);
    if (!sectionKeys.length) {
      setStatus('Demographics data is empty.', 'error');
      return;
    }

    const companySection = pickSection(sections, ['Company Name Segment']);
    const industrySection = pickSection(sections, ['Company Industry Segment']);
    const senioritySection = pickSection(sections, ['Job Seniority Segment']);
    const jobTitleSection = pickSection(sections, ['Job Title Segment']);
    const jobFunctionSection = pickSection(sections, ['Job Function Segment']);
    const geoSection = pickSection(sections, ['Contextual Country/Region Segment', 'Contextual Country / Region Segment']);
    const locationSection = pickSection(sections, ['Location Segment']);
    const countySection = pickSection(sections, ['County Segment']);
    const dmaSection = pickSection(sections, [
      'Designated Market Area (DMA) Segment',
      'Designated Market Area Segment',
    ]);

    const maps = {
      company: aggregate(companySection ? companySection.rows : []),
      companyIndustry: aggregate(industrySection ? industrySection.rows : []),
      seniority: aggregate(senioritySection ? senioritySection.rows : []),
      jobTitle: aggregate(jobTitleSection ? jobTitleSection.rows : []),
      jobFunction: aggregate(jobFunctionSection ? jobFunctionSection.rows : []),
      geo: aggregate(geoSection ? geoSection.rows : []),
      location: aggregate(locationSection ? locationSection.rows : []),
      county: aggregate(countySection ? countySection.rows : []),
      dma: aggregate(dmaSection ? dmaSection.rows : []),
    };

    const hasConversions = companySection && Array.isArray(companySection.columns)
      ? companySection.columns.some((col) => /Conversions/i.test(String(col)))
      : false;

    renderAll(maps);

    const overviewSummary = await getOverviewSummary();
    if (overviewSummary && overviewSummary.summary) {
      applyOverviewSummary(overviewSummary.summary, overviewSummary.counts);
    } else {
      updateKpis(maps.company, hasConversions);
    }

    const warnings = [];
    if (!hasDataTables()) {
      warnings.push('DataTables not available. Tables remain basic.');
    }
    if (typeof Chart === 'undefined') {
      warnings.push('Chart.js not available. Charts are disabled.');
    }

    const meta = data.meta || {};
    const statusMessage = meta.last_modified
      ? null
      : 'Demographics data loaded.';
    setStatus(statusMessage, 'ok', warnings.join(' '));
    showTab('company');
  };

  const initUploads = async () => {
    const form = document.getElementById('bundleUploadForm');
    const campaignInput = document.getElementById('bundleCampaignFile');
    const creativeInput = document.getElementById('bundleCreativeFile');
    const demographicsInput = document.getElementById('bundleDemographicsFile');
    const submitButton = document.getElementById('bundleUploadButton');
    const statusEl = document.getElementById('bundleUploadStatus');
    const activeBadge = document.getElementById('activeBundleStatus');
    const tableBody = document.getElementById('bundleHistoryBody');
    const tableId = 'bundleHistoryTable';

    const updateButtonState = () => {
      const ready = !!(
        campaignInput &&
        creativeInput &&
        demographicsInput &&
        campaignInput.files.length &&
        creativeInput.files.length &&
        demographicsInput.files.length
      );
      if (submitButton) {
        submitButton.disabled = !ready;
      }
    };

    const setStatusMessage = (message, tone = 'info') => {
      if (!statusEl) {
        return;
      }
      if (!message) {
        statusEl.innerHTML = '';
        return;
      }
      const classes = tone === 'error'
        ? 'alert-panel'
        : tone === 'ok'
          ? 'status-pill'
          : 'status-pill pending';
      statusEl.innerHTML = `<div class="${classes}">${escapeHtml(message)}</div>`;
    };

    const setActiveBadge = (bundleId) => {
      if (!activeBadge) {
        return;
      }
      if (bundleId) {
        activeBadge.textContent = `Active ${bundleId}`;
        activeBadge.className = 'status-pill';
      } else {
        activeBadge.textContent = 'No active bundle';
        activeBadge.className = 'status-pill pending';
      }
    };

    const renderBundles = (bundles) => {
      if (!tableBody) {
        return;
      }

      if (!Array.isArray(bundles) || bundles.length === 0) {
        if (!hasDataTables()) {
          tableBody.innerHTML = `
            <tr>
              <td class="text-muted">No bundles uploaded yet.</td>
              <td></td>
              <td></td>
              <td></td>
              <td></td>
              <td></td>
              <td></td>
            </tr>
          `;
          return;
        }
        tableBody.innerHTML = '';
        return;
      }

      tableBody.innerHTML = bundles.map((bundle) => {
        const bundleId = bundle.bundle_id || '';
        const createdAt = bundle.created_at || '';
        const files = bundle.files || {};
        const campaignName = files.campaign || '--';
        const creativeName = files.creative || '--';
        const demographicsName = files.demographics || '--';
        const status = String(bundle.status || 'active').toLowerCase();
        const statusLabel = status === 'deleted' ? 'Disabled' : 'Active';
        const statusClass = status === 'deleted' ? 'status-pill pending' : 'status-pill';
        const restoreDisabled = status === 'active' ? 'disabled' : '';
        const safeId = escapeHtml(bundleId);

        return `
          <tr>
            <td>${safeId}</td>
            <td>${escapeHtml(createdAt)}</td>
            <td>${escapeHtml(campaignName)}</td>
            <td>${escapeHtml(creativeName)}</td>
            <td>${escapeHtml(demographicsName)}</td>
            <td><span class="${statusClass}">${statusLabel}</span></td>
            <td>
              <div class="d-flex gap-2">
                <button class="btn btn-sm btn-danger" data-action="delete" data-bundle-id="${safeId}">Delete</button>
                <button class="btn btn-sm btn-outline-light" data-action="restore" data-bundle-id="${safeId}" ${restoreDisabled}>Restore</button>
              </div>
            </td>
          </tr>
        `;
      }).join('');
    };

    const refreshBundles = async () => {
      let payload;
      try {
        payload = await fetchJson('/api/bundles/list/');
      } catch (err) {
        logError('Uploads', 'ListFailed', 'Failed to load bundle history.', {
          error: err ? formatLogValue(err) : 'unknown',
        });
        setStatusMessage('Unable to load bundle history.', 'error');
        return;
      }

      if (!payload.success) {
        setStatusMessage(payload.message || 'Unable to load bundle history.', 'error');
        return;
      }

      const data = payload.data || {};
      const bundles = Array.isArray(data.bundles) ? data.bundles : [];

      if (hasDataTables()) {
        const $ = window.jQuery;
        const $table = $('#' + tableId);
        if ($table.length && safeIsDataTable($table)) {
          try {
            $table.DataTable().clear().destroy();
          } catch (err) {
            // no-op
          }
        }
      }

      renderBundles(bundles);
      initDataTable(tableId, {
        order: [[1, 'desc']],
        language: {
          emptyTable: 'No bundles uploaded yet.',
        },
        columnDefs: [
          { targets: 0, width: '240px', className: 'dt-body-left dt-head-left' },
          { targets: 6, orderable: false },
          { targets: '_all', className: 'dt-body-left dt-head-left' },
        ],
      });

      const activeId = data.latest_active_bundle_id
        || (bundles.find((bundle) => String(bundle.status || '').toLowerCase() === 'active') || {}).bundle_id
        || null;
      setActiveBadge(activeId);
    };

    const callAction = async (endpoint, bundleId) => {
      let payload;
      try {
        payload = await fetchJson(endpoint, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ bundle_id: bundleId }),
        });
      } catch (err) {
        logError('Uploads', 'ActionFailed', 'Bundle action failed.', {
          endpoint,
          bundle_id: bundleId,
          error: err ? formatLogValue(err) : 'unknown',
        });
        setStatusMessage('Bundle action failed.', 'error');
        return;
      }

      if (!payload.success) {
        setStatusMessage(payload.message || 'Bundle action failed.', 'error');
        return;
      }

      await refreshBundles();
    };

    if (campaignInput) {
      campaignInput.addEventListener('change', updateButtonState);
    }
    if (creativeInput) {
      creativeInput.addEventListener('change', updateButtonState);
    }
    if (demographicsInput) {
      demographicsInput.addEventListener('change', updateButtonState);
    }

    if (form) {
      form.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!campaignInput || !creativeInput || !demographicsInput) {
          setStatusMessage('Upload inputs are missing.', 'error');
          return;
        }

        if (!campaignInput.files.length || !creativeInput.files.length || !demographicsInput.files.length) {
          setStatusMessage('Select all three CSV files before uploading.', 'error');
          return;
        }

        const formData = new FormData();
        formData.append('campaign', campaignInput.files[0]);
        formData.append('creative', creativeInput.files[0]);
        formData.append('demographics', demographicsInput.files[0]);

        logInfo('Uploads', 'BundleUploadStart', 'Bundle upload started.', {
          campaign_size: campaignInput.files[0].size,
          creative_size: creativeInput.files[0].size,
          demographics_size: demographicsInput.files[0].size,
        });

        let payload;
        try {
          payload = await fetchJson('/api/bundles/upload/', {
            method: 'POST',
            body: formData,
          });
        } catch (err) {
          logError('Uploads', 'BundleUploadFailed', 'Bundle upload failed.', {
            error: err ? formatLogValue(err) : 'unknown',
          });
          setStatusMessage('Bundle upload failed.', 'error');
          return;
        }

        if (!payload.success) {
          setStatusMessage(payload.message || 'Bundle upload failed.', 'error');
          return;
        }

        const bundleId = payload.data && payload.data.bundle_id ? payload.data.bundle_id : 'Bundle';
        setStatusMessage(`${bundleId} uploaded successfully.`, 'ok');
        form.reset();
        updateButtonState();
        await refreshBundles();
      });
    }

    const table = document.getElementById(tableId);
    if (table) {
      table.addEventListener('click', async (event) => {
        const target = event.target.closest('button[data-action]');
        if (!target) {
          return;
        }

        const action = target.dataset.action;
        const bundleId = target.dataset.bundleId;
        if (!bundleId) {
          return;
        }

        if (action === 'delete') {
          const confirmed = window.confirm(`Permanently delete bundle ${bundleId}? This cannot be undone.`);
          if (!confirmed) {
            return;
          }
          await callAction('/api/bundles/delete/', bundleId);
          return;
        }

        if (action === 'restore') {
          await callAction('/api/bundles/restore/', bundleId);
        }
      });
    }

    updateButtonState();
    await refreshBundles();
  };

  const initSettings = async () => {
    const statusRes = await fetchJson('/api/settings/status.php');
    const data = statusRes.data || {};
    let hasStoredKey = Boolean(data.has_key);
    const enabledToggle = document.getElementById('enableGemini');
    const statusEl = document.getElementById('geminiStatus');
    const apiKeyInput = document.getElementById('geminiKey');
    const testButton = document.getElementById('geminiTestButton');
    const testStatus = document.getElementById('geminiTestStatus');
    const loggingToggle = document.getElementById('disableLogging');
    const loggingStatus = document.getElementById('loggingStatus');

    const syncLoggingState = (disabled) => {
      if (loggingToggle) {
        loggingToggle.checked = disabled;
      }
      if (loggingStatus) {
        loggingStatus.textContent = disabled
          ? 'Tracking logs are disabled for this browser.'
          : 'Tracking logs are enabled for this browser.';
      }
    };

    syncLoggingState(loggingDisabled);

    if (loggingToggle) {
      loggingToggle.addEventListener('change', () => {
        const disabled = loggingToggle.checked;
        setLoggingDisabled(disabled);
        syncLoggingState(disabled);
      });
    }

    logInfo('Settings', 'StatusLoaded', 'Settings status loaded.', {
      enabled: data.enabled,
      has_key: data.has_key,
    });

    if (enabledToggle) {
      enabledToggle.checked = Boolean(data.enabled);
    }

    if (statusEl) {
      statusEl.innerHTML = data.has_key
        ? '<span class="status-pill">Key configured</span>'
        : '<span class="status-pill off">No key</span>';
    }

    const setTestStatus = (message, tone = 'pending') => {
      if (!testStatus) {
        return;
      }
      if (!message) {
        testStatus.innerHTML = '';
        return;
      }
      const safeMessage = escapeHtml(message);
      const className = tone === 'error'
        ? 'alert-panel'
        : tone === 'ok'
          ? 'status-pill'
          : 'status-pill pending';
      testStatus.innerHTML = `<div class="${className}">${safeMessage}</div>`;
    };

    if (testStatus) {
      setTestStatus('Awaiting test.', 'pending');
    }

    if (testButton) {
      testButton.addEventListener('click', async () => {
        const apiKey = apiKeyInput ? apiKeyInput.value.trim() : '';
        if (!apiKey && !hasStoredKey) {
          setTestStatus('Add or save a Gemini API key before testing.', 'error');
          return;
        }

        testButton.disabled = true;
        setTestStatus('Testing Gemini API...', 'pending');
        let payload;
        try {
          payload = await fetchJson('/api/settings/test_gemini.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(apiKey ? { api_key: apiKey } : {}),
          });
        } catch (err) {
          logError('Settings', 'TestError', 'Gemini API test request failed.', {
            error: err ? formatLogValue(err) : 'unknown',
          });
          setTestStatus('Unable to reach the test service.', 'error');
          testButton.disabled = false;
          return;
        }

        testButton.disabled = false;

        if (!payload || !payload.success) {
          const message = payload && payload.message ? payload.message : 'Gemini API test failed.';
          logWarn('Settings', 'TestFailed', 'Gemini API test failed.', {
            message,
          });
          setTestStatus(message, 'error');
          return;
        }

        const testData = payload.data || {};
        const notes = [];
        const durationMs = Number(testData.duration_ms);
        if (Number.isFinite(durationMs)) {
          notes.push(`~${Math.round(durationMs)} ms`);
        }
        if (testData.enabled === false) {
          notes.push('AI disabled');
        }

        const metaText = notes.length ? ` (${notes.join(', ')})` : '';
        const responseText = testData.response_excerpt ? ` ${testData.response_excerpt}` : '';
        setTestStatus(`Gemini API reachable${metaText}.${responseText}`, 'ok');
        logInfo('Settings', 'TestComplete', 'Gemini API test succeeded.', {
          duration_ms: testData.duration_ms,
          used_saved_key: testData.used_saved_key,
        });
      });
    }

    const form = document.getElementById('geminiForm');
    if (!form) {
      return;
    }

    form.addEventListener('submit', async (event) => {
      event.preventDefault();

      const apiKey = document.getElementById('geminiKey').value.trim();
      const enabled = Boolean(enabledToggle && enabledToggle.checked);

      logInfo('Settings', 'SaveStart', 'Saving settings.', {
        enabled,
        has_key: apiKey !== '',
      });

      const payload = await fetchJson('/api/settings/save_gemini_key.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ api_key: apiKey, enabled }),
      });

      if (!payload.success) {
        logWarn('Settings', 'SaveFailed', 'Settings save failed.', {
          message: payload.message,
        });
        alert(payload.message || 'Failed to save settings.');
        return;
      }

      const updated = await fetchJson('/api/settings/status.php');
      hasStoredKey = Boolean(updated.data && updated.data.has_key);
      if (statusEl) {
        statusEl.innerHTML = updated.data.has_key
          ? '<span class="status-pill">Key configured</span>'
          : '<span class="status-pill off">No key</span>';
      }

      logInfo('Settings', 'SaveComplete', 'Settings saved.', {
        enabled: updated.data.enabled,
        has_key: updated.data.has_key,
      });

      alert('Settings saved.');
    });
  };

  const initTooltips = () => {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.forEach((tooltipTriggerEl) => {
      new bootstrap.Tooltip(tooltipTriggerEl);
    });
  };

  window.addEventListener('error', (event) => {
    logError('Window', 'RuntimeError', event.message || 'Runtime error.', {
      filename: event.filename,
      lineno: event.lineno,
      colno: event.colno,
    });
  });

  window.addEventListener('unhandledrejection', (event) => {
    logError('Window', 'UnhandledRejection', 'Unhandled promise rejection.', {
      reason: event.reason ? formatLogValue(event.reason) : 'unknown',
    });
  });

  document.addEventListener('DOMContentLoaded', () => {
    initTooltips();
    const page = document.body.dataset.page;
    logInfo('App', 'Init', 'Page initialized.', {
      page,
      env,
    });
    if (page === 'overview') {
      initOverview();
    }
    if (page === 'campaign') {
      initCampaign();
    }
    if (page === 'creative') {
      initCreative();
    }
    if (page === 'demographics') {
      initDemographics();
    }
    if (page === 'upload') {
      initUploads();
    }
    if (page === 'settings') {
      initSettings();
    }
  });
})();

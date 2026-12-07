/**
 * ============================================================================
 * ARCHIVO: assets/js/app.js
 * PROPÓSITO: Controlador lógico del cliente para AgroPulse IoT.
 *            Gestiona hidratación de topbar, gráfica histórica en Canvas,
 *            consola de eventos/MQTT (Real vs Demo), calibración ADC y
 *            cálculos biofísicos (VPD / Punto de Rocío).
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT
 * ============================================================================
 */

const AgroPulseState = {
    operationMode: (window.AgroPulseAPI && window.AgroPulseAPI.getMode()) || 'real',
    telemetryIntervalMs: 5000,
    autoRefreshActive: true,
    telemetry: {
        tempAir: null,
        humAir: null,
        humSoil: null,
        lux: null,
        tankLevel: null,
        vpd: null,
        dewPoint: null
    },
    actuators: {
        bomba_riego: { active: false, statusText: 'En espera', remaining: null }
    }
};

function getInitials(name) {
    if (!name || typeof name !== 'string') return 'OP';
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return 'OP';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}

window.logoutAgroPulse = function logoutAgroPulse() {
    if (window.AgroPulseAPI) {
        window.AgroPulseAPI.clearSession();
    }
    window.location.href = 'index.php';
};

async function hydrateTopbar() {
    const api = window.AgroPulseAPI;
    if (!api) return;

    const userNameEl = document.getElementById('topbar-user-name');
    const userRoleEl = document.getElementById('topbar-user-role');
    const userAvatarEl = document.getElementById('topbar-user-avatar');

    if (userNameEl || userRoleEl || userAvatarEl) {
        const session = api.getSession();
        const displayName = session && session.name ? session.name : 'Operador';
        const displayRole = session && session.role ? session.role : 'Sesión Equipo';
        if (userNameEl) userNameEl.textContent = displayName;
        if (userRoleEl) userRoleEl.textContent = displayRole;
        if (userAvatarEl) userAvatarEl.textContent = getInitials(displayName);
    }

    const linkDot = document.getElementById('topbar-link-dot');
    const linkText = document.getElementById('topbar-link-text');
    const latencyEl = document.getElementById('topbar-latency-text');
    const mqttTextEl = document.getElementById('topbar-mqtt-text');
    const mqttIconEl = document.getElementById('topbar-mqtt-icon');
    const alertBadgeEl = document.getElementById('topbar-alert-badge');

    if (!linkDot && !linkText && !latencyEl && !mqttTextEl) return;

    if (api.getMode() === 'demo') {
        if (linkDot) linkDot.className = 'w-2 h-2 rounded-full bg-amber-500';
        if (linkText) linkText.textContent = 'Modo Demo';
        if (latencyEl) latencyEl.textContent = '--';
        if (mqttTextEl) {
            mqttTextEl.textContent = 'Simulado';
            mqttTextEl.className = 'text-amber-700';
        }
        return;
    }

    const t0 = performance.now();
    try {
        const health = await api.request('/health');
        const roundTripMs = Math.max(1, Math.round(performance.now() - t0));
        const dbLatency = health && health.db && health.db.latencyMs != null
            ? health.db.latencyMs
            : roundTripMs;

        if (linkDot) linkDot.className = 'w-2 h-2 rounded-full bg-emerald-500 beacon-active';
        if (linkText) linkText.textContent = 'En línea';
        if (latencyEl) latencyEl.textContent = dbLatency + 'ms';

        const mqtt = health && health.mqtt ? health.mqtt : null;
        if (mqttTextEl) {
            if (mqtt && mqtt.conectado) {
                mqttTextEl.textContent = 'Conectado';
                mqttTextEl.className = 'text-emerald-700';
                if (mqttIconEl) mqttIconEl.className = 'w-3 h-3 text-emerald-600';
            } else if (mqtt && mqtt.habilitado) {
                mqttTextEl.textContent = 'Desconectado';
                mqttTextEl.className = 'text-amber-700';
                if (mqttIconEl) mqttIconEl.className = 'w-3 h-3 text-amber-500';
            } else {
                mqttTextEl.textContent = 'Deshabilitado';
                mqttTextEl.className = 'text-slate-500';
                if (mqttIconEl) mqttIconEl.className = 'w-3 h-3 text-slate-400';
            }
        }
    } catch (_err) {
        if (linkDot) linkDot.className = 'w-2 h-2 rounded-full bg-rose-500';
        if (linkText) linkText.textContent = 'Sin conexión';
        if (latencyEl) latencyEl.textContent = '--';
        if (mqttTextEl) {
            mqttTextEl.textContent = 'Offline';
            mqttTextEl.className = 'text-rose-600';
        }
    }

    if (alertBadgeEl) {
        try {
            const alerts = await api.request('/alertas');
            if (Array.isArray(alerts)) {
                // Excluir alertas del sensor DS18B20 / SENS-TEMP-S01 del contador superior.
                const unread = alerts.filter((a) => {
                    if (!a || a.read) return false;
                    const txt = [a.sensorId, a.title, a.body, a.footer].map((v) => String(v || '').toUpperCase()).join(' ');
                    return !txt.includes('SENS-TEMP-S01') && !txt.includes('DS18B20');
                }).length;
                if (unread > 0) {
                    alertBadgeEl.textContent = String(unread > 99 ? '99+' : unread);
                    alertBadgeEl.classList.remove('hidden');
                } else {
                    alertBadgeEl.classList.add('hidden');
                }
            }
        } catch (_err) {
            // Mantener badge oculto si no se pudieron consultar alertas
        }
    }
}

/**
 * Calcula el Déficit de Presión de Vapor (VPD) en kiloPascales (kPa).
 */
function calculateVPD(tempC, humPct) {
    const vpsat = 0.61078 * Math.exp((17.27 * tempC) / (tempC + 237.3));
    const vpair = vpsat * (humPct / 100.0);
    const vpd = vpsat - vpair;
    return Math.max(0, parseFloat(vpd.toFixed(2)));
}

/**
 * Calcula el Punto de Rocío (Dew Point) en grados Celsius.
 */
function calculateDewPoint(tempC, humPct) {
    if (humPct <= 0) return 0;
    const a = 17.27;
    const b = 237.7;
    const alpha = ((a * tempC) / (b + tempC)) + Math.log(humPct / 100.0);
    const dew = (b * alpha) / (a - alpha);
    return parseFloat(dew.toFixed(1));
}

/**
 * ============================================================================
 * SECCIÓN: CONSOLA DE EVENTOS / MQTT (En conectividad.php)
 * ============================================================================
 */

let mqttStreamTimer = null;
let autoScrollConsole = true;

function toggleAutoScroll(enabled) {
    autoScrollConsole = Boolean(enabled);
}

function clearMqttConsole() {
    const consoleBox = document.getElementById('mqtt-console-output');
    if (consoleBox) {
        consoleBox.innerHTML = '<div class="text-slate-500 py-1">// Consola reiniciada. Esperando nuevas entradas...</div>';
    }
}

async function fetchRealConsoleLogs() {
    const consoleBox = document.getElementById('mqtt-console-output');
    const api = window.AgroPulseAPI;
    if (!consoleBox || !api || api.getMode() !== 'real') return;

    try {
        const res = await api.request('/api/v1/audit/logs?per_page=20');
        const rows = res && Array.isArray(res.data) ? res.data : [];

        if (rows.length === 0) {
            consoleBox.innerHTML = '<div class="text-slate-400 py-2">// Sin eventos recientes registrados en /api/v1/audit/logs.</div>';
            return;
        }

        const html = rows.map((row) => {
            const ts = api.escapeHtml(row.timestamp || '--');
            const device = api.escapeHtml(row.device || '--');
            const evt = api.escapeHtml(row.event_type || 'EVENT');
            const val = api.escapeHtml(row.parameter_value || '--');
            const trigger = api.escapeHtml(row.trigger || '--');
            const state = api.escapeHtml(row.state || '--');

            return '<div class="py-0.5 leading-relaxed font-mono text-[11px] hover:bg-slate-800/60 px-1 rounded">' +
                '<span class="text-slate-500">[' + ts + ']</span> ' +
                '<span class="text-amber-400 font-semibold">[' + evt + ']</span> ' +
                '<span class="text-cyan-400">' + device + '</span> ' +
                '<span class="text-slate-400">(' + trigger + ')</span>' +
                '<div class="text-emerald-400 pl-4 break-all">' + val + ' — Estado: ' + state + '</div>' +
                '</div>';
        }).join('');

        consoleBox.innerHTML = html;
        if (autoScrollConsole) {
            consoleBox.scrollTop = consoleBox.scrollHeight;
        }
    } catch (err) {
        const msg = api.escapeHtml((err && err.message) || 'Error de conexión con backend');
        consoleBox.innerHTML = '<div class="text-rose-400 py-2">// Error al consultar /api/v1/audit/logs: ' + msg + '</div>';
    }
}

function startDemoMqttStream() {
    const consoleBox = document.getElementById('mqtt-console-output');
    const api = window.AgroPulseAPI;
    if (!consoleBox || !api) return;

    consoleBox.innerHTML = '<div class="text-amber-400 py-1">// MODO DEMO ACTIVO: Generando tramas simuladas en el navegador...</div>';

    mqttStreamTimer = setInterval(() => {
        if (api.getMode() !== 'demo') return;
        const now = new Date();
        const timeStr = now.toTimeString().split(' ')[0] + '.' + String(now.getMilliseconds()).padStart(3, '0');

        const samplePackets = [
            {
                topic: 'invernadero/zona1/esp32_clima/telemetry',
                payload: {
                    sensor: 'SENS-ENV-01',
                    temp_c: parseFloat((24.0 + (Math.random() * 0.6 - 0.3)).toFixed(1)),
                    hum_pct: parseFloat((62.0 + (Math.random() * 0.8 - 0.4)).toFixed(1))
                }
            },
            {
                topic: 'invernadero/zona1/esp32_riego/sensors',
                payload: {
                    sensor: 'SENS-SOIL-01',
                    hum_soil_pct: parseFloat((58.0 + (Math.random() * 0.4 - 0.2)).toFixed(1))
                }
            }
        ];

        const pkt = samplePackets[Math.floor(Math.random() * samplePackets.length)];
        const line = document.createElement('div');
        line.className = 'py-0.5 leading-relaxed font-mono text-[11px] hover:bg-slate-800/60 px-1 rounded';
        line.innerHTML =
            '<span class="text-slate-500">[' + api.escapeHtml(timeStr) + ']</span> ' +
            '<span class="text-amber-400 font-semibold">[DEMO MQTT]</span> ' +
            '<span class="text-cyan-400">topic: ' + api.escapeHtml(pkt.topic) + '</span>' +
            '<div class="text-emerald-400 pl-4 break-all">' + api.escapeHtml(JSON.stringify(pkt.payload)) + '</div>';

        consoleBox.appendChild(line);
        if (consoleBox.childNodes.length > 60) {
            consoleBox.removeChild(consoleBox.firstChild);
        }
        if (autoScrollConsole) {
            consoleBox.scrollTop = consoleBox.scrollHeight;
        }
    }, 2400);
}

function initMqttConsoleStream() {
    const consoleBox = document.getElementById('mqtt-console-output');
    if (!consoleBox) return;

    if (mqttStreamTimer) {
        clearInterval(mqttStreamTimer);
        mqttStreamTimer = null;
    }

    const mode = window.AgroPulseAPI ? window.AgroPulseAPI.getMode() : 'real';
    if (mode === 'demo') {
        startDemoMqttStream();
    } else {
        fetchRealConsoleLogs();
        mqttStreamTimer = setInterval(fetchRealConsoleLogs, 5000);
    }
}

/**
 * ============================================================================
 * SECCIÓN: CALIBRADOR ANALÓGICO ADC (En sensores.php)
 * ============================================================================
 */

function updateCalibrationOutput(rawAdc) {
    const rawVal = parseInt(rawAdc, 10) || 0;
    const offsetInput = document.getElementById('cal-offset-input');
    const dryInput = document.getElementById('cal-raw-dry');
    const wetInput = document.getElementById('cal-raw-wet');

    const offset = offsetInput ? (parseFloat(offsetInput.value) || 0) : 0;
    const dryPoint = dryInput ? (parseFloat(dryInput.value) || 3140) : 3140;
    const wetPoint = wetInput ? (parseFloat(wetInput.value) || 1280) : 1280;

    let converted = 0;
    if (dryPoint !== wetPoint) {
        const slope = -100 / (dryPoint - wetPoint);
        const intercept = 100 - slope * wetPoint;
        converted = slope * rawVal + intercept + offset;
        const eqLabel = document.getElementById('cal-equation-display');
        if (eqLabel) {
            eqLabel.textContent = 'Curva: y = ' + slope.toFixed(4) + 'x + ' + intercept.toFixed(1) + ' (offset ' + offset.toFixed(1) + ')';
        }
    }
    converted = Math.max(0, Math.min(100, converted));

    const rawLabel = document.getElementById('cal-raw-display');
    const convLabel = document.getElementById('cal-converted-display');
    const slider = document.getElementById('cal-adc-slider');

    if (rawLabel) rawLabel.textContent = rawVal + ' / 4095';
    if (convLabel) convLabel.textContent = converted.toFixed(1) + ' %';
    if (slider && slider.value !== String(rawVal)) slider.value = String(rawVal);
}

/**
 * ============================================================================
 * SECCIÓN: RENDERIZADOR DE GRÁFICA HISTÓRICA CANVAS (En dashboard.php)
 * ============================================================================
 */

let lastChartPayload = null;

function drawEmptyChartMessage(ctx, width, height, message) {
    ctx.fillStyle = '#f8fafc';
    ctx.fillRect(0, 0, width, height);
    ctx.strokeStyle = '#e2e8f0';
    ctx.strokeRect(1, 1, width - 2, height - 2);

    ctx.fillStyle = '#64748b';
    ctx.font = '600 13px Inter, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(message || 'Esperando lecturas históricas...', width / 2, height / 2);
}

function renderHistoryChart(canvasId, payload) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;

    if (payload !== undefined) {
        lastChartPayload = payload;
    }

    const ctx = canvas.getContext('2d');
    const width = (canvas.parentElement && canvas.parentElement.clientWidth) || 640;
    const height = 280;
    const dpr = window.devicePixelRatio || 1;

    canvas.width = width * dpr;
    canvas.height = height * dpr;
    canvas.style.width = width + 'px';
    canvas.style.height = height + 'px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, width, height);

    const data = lastChartPayload;
    const rawPoints = data && Array.isArray(data.points) ? data.points : [];
    const validPoints = rawPoints.filter((p) => p && p.value !== null && p.value !== undefined && !Number.isNaN(Number(p.value)));

    if (validPoints.length < 2) {
        drawEmptyChartMessage(ctx, width, height, 'Esperando lecturas históricas...');
        return;
    }

    const padLeft = 48;
    const padRight = 22;
    const padTop = 26;
    const padBottom = 32;
    const graphW = Math.max(80, width - padLeft - padRight);
    const graphH = Math.max(80, height - padTop - padBottom);

    const values = validPoints.map((p) => Number(p.value));
    const comfortMin = data.comfortMin !== null && data.comfortMin !== undefined ? Number(data.comfortMin) : null;
    const comfortMax = data.comfortMax !== null && data.comfortMax !== undefined ? Number(data.comfortMax) : null;

    let minVal = Math.min.apply(null, values);
    let maxVal = Math.max.apply(null, values);
    if (comfortMin !== null && !Number.isNaN(comfortMin)) minVal = Math.min(minVal, comfortMin);
    if (comfortMax !== null && !Number.isNaN(comfortMax)) maxVal = Math.max(maxVal, comfortMax);

    if (minVal === maxVal) {
        minVal -= 2;
        maxVal += 2;
    } else {
        const margin = (maxVal - minVal) * 0.12;
        minVal -= margin;
        maxVal += margin;
    }

    function valueToY(v) {
        const norm = (v - minVal) / (maxVal - minVal);
        return padTop + graphH * (1 - norm);
    }

    // Rejilla horizontal + etiquetas eje Y
    ctx.strokeStyle = '#e2e8f0';
    ctx.lineWidth = 1;
    ctx.setLineDash([4, 4]);
    ctx.fillStyle = '#64748b';
    ctx.font = '10px "JetBrains Mono", monospace';
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';

    for (let i = 0; i <= 4; i++) {
        const y = padTop + (graphH / 4) * i;
        const tickVal = maxVal - ((maxVal - minVal) / 4) * i;
        ctx.beginPath();
        ctx.moveTo(padLeft, y);
        ctx.lineTo(width - padRight, y);
        ctx.stroke();
        ctx.fillText(tickVal.toFixed(1), padLeft - 6, y);
    }
    ctx.setLineDash([]);

    // Bandas de confort
    if (comfortMax !== null && !Number.isNaN(comfortMax)) {
        const yMax = valueToY(comfortMax);
        ctx.strokeStyle = '#f43f5e';
        ctx.lineWidth = 1;
        ctx.setLineDash([6, 3]);
        ctx.beginPath();
        ctx.moveTo(padLeft, yMax);
        ctx.lineTo(width - padRight, yMax);
        ctx.stroke();
        ctx.fillStyle = '#f43f5e';
        ctx.textAlign = 'right';
        ctx.fillText('Máx ' + comfortMax + (data.unit ? ' ' + data.unit : ''), width - padRight, yMax - 8);
    }

    if (comfortMin !== null && !Number.isNaN(comfortMin)) {
        const yMin = valueToY(comfortMin);
        ctx.strokeStyle = '#f59e0b';
        ctx.lineWidth = 1;
        ctx.setLineDash([6, 3]);
        ctx.beginPath();
        ctx.moveTo(padLeft, yMin);
        ctx.lineTo(width - padRight, yMin);
        ctx.stroke();
        ctx.fillStyle = '#d97706';
        ctx.textAlign = 'right';
        ctx.fillText('Mín ' + comfortMin + (data.unit ? ' ' + data.unit : ''), width - padRight, yMin - 8);
    }
    ctx.setLineDash([]);

    const colorMap = {
        temperatura: '#0284c7',
        humedad: '#059669',
        suelo: '#d97706',
        luz: '#eab308',
        tanque: '#0284c7'
    };
    const strokeColor = colorMap[data.variable] || '#059669';

    // Área suave bajo la curva
    const stepX = graphW / (validPoints.length - 1);
    ctx.beginPath();
    validPoints.forEach((pt, idx) => {
        const x = padLeft + stepX * idx;
        const y = valueToY(Number(pt.value));
        if (idx === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
    });
    ctx.strokeStyle = strokeColor;
    ctx.lineWidth = 2.5;
    ctx.stroke();

    // Puntos
    validPoints.forEach((pt, idx) => {
        const x = padLeft + stepX * idx;
        const y = valueToY(Number(pt.value));

        ctx.fillStyle = '#ffffff';
        ctx.beginPath();
        ctx.arc(x, y, 4, 0, Math.PI * 2);
        ctx.fill();

        ctx.fillStyle = strokeColor;
        ctx.beginPath();
        ctx.arc(x, y, 2.5, 0, Math.PI * 2);
        ctx.fill();
    });

    // Etiquetas eje X (máximo 6 para evitar solapamiento)
    const xLabels = (Array.isArray(data.xLabels) && data.xLabels.length === validPoints.length)
        ? data.xLabels
        : validPoints.map((p) => p.label || '');

    ctx.fillStyle = '#64748b';
    ctx.font = '10px Inter, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'alphabetic';

    const maxTicks = Math.min(6, xLabels.length);
    for (let i = 0; i < maxTicks; i++) {
        const idx = maxTicks === 1 ? 0 : Math.round((i * (xLabels.length - 1)) / (maxTicks - 1));
        const x = padLeft + stepX * idx;
        ctx.fillText(String(xLabels[idx] || ''), x, height - 8);
    }
}

function renderMultivariableChart(canvasId) {
    renderHistoryChart(canvasId);
}

/**
 * Inicializador global al cargar cualquier vista.
 */
document.addEventListener('DOMContentLoaded', () => {
    hydrateTopbar();

    if (document.getElementById('mqtt-console-output')) {
        initMqttConsoleStream();
    }

    if (document.getElementById('telemetryHistoryChart')) {
        renderHistoryChart('telemetryHistoryChart', null);
        window.addEventListener('resize', () => renderHistoryChart('telemetryHistoryChart'));
    }
});

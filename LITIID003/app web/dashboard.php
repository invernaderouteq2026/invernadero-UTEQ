<?php
/**
 * ============================================================================
 * ARCHIVO: dashboard.php
 * PROPÓSITO: Tablero principal de Monitoreo en Tiempo Real para microclima y sustrato.
 *            Conecta las tarjetas de telemetría atómica, gráfica histórica,
 *            recomendación IA, alertas recientes y control rápido de bomba_riego
 *            con el backend REST de AgroPulse.
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT
 * ============================================================================
 */

$pageTitle = 'Dashboard de Monitoreo en Tiempo Real';

require_once __DIR__ . '/includes/header.php';
?>

<!-- Contenedor Maestro con Layout Dividido (Sidebar + Área de Contenido Principal) -->
<div class="flex h-screen overflow-hidden bg-slate-50">

    <!-- Barra Lateral de Navegación -->
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <!-- Área de Trabajo Principal con Scroll Independiente -->
    <div class="flex-1 flex flex-col min-w-0 overflow-y-auto">

        <!-- Barra Superior de Diagnóstico y Estado en Vivo -->
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <!-- Contenido Específico del Tablero -->
        <main class="p-6 space-y-6">

            <!-- Franja de Control Superior: Título de Zona y Acciones de Telemetría -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div>
                    <h2 class="text-base font-bold text-slate-800 flex items-center gap-2">
                        <i data-lucide="gauge" class="w-4 h-4 text-emerald-600"></i>
                        <span>Monitoreo en Tiempo Real • Invernadero Albahaca 01</span>
                    </h2>
                    <div class="flex items-center gap-2 mt-1 text-xs text-slate-500 font-mono">
                        <span class="inline-flex items-center gap-1.5 text-emerald-700 font-semibold">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 beacon-active"></span>
                            <span id="telemetry-mode-badge">Modo Real</span>
                        </span>
                        <span>|</span>
                        <span>Última actualización: <strong id="last-update-text" class="text-slate-700">--</strong></span>
                        <span>|</span>
                        <span>Polling: <strong class="text-slate-700">5s</strong></span>
                    </div>
                </div>

                <!-- Botonera de Exportación y Refresco Operativo -->
                <div class="flex items-center gap-3">
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600 cursor-pointer">
                        <input type="checkbox" id="auto-refresh-toggle" checked onchange="toggleAutoRefresh(this.checked)" class="rounded text-emerald-600 focus:ring-emerald-500 border-slate-300">
                        <span>Auto-refresco (5s)</span>
                    </label>

                    <button type="button" onclick="refreshTelemetryManual(true)" class="px-3 py-1.5 text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg border border-slate-200 flex items-center gap-1.5 transition-colors">
                        <i data-lucide="rotate-cw" class="w-3.5 h-3.5"></i>
                        <span>Refrescar</span>
                    </button>

                    <button type="button" onclick="window.location.href='historico.php';" class="px-3 py-1.5 text-xs font-semibold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg shadow-sm flex items-center gap-1.5 transition-colors">
                        <i data-lucide="download" class="w-3.5 h-3.5"></i>
                        <span>Exportar Telemetría</span>
                    </button>
                </div>
            </div>

            <!-- Fila de Tarjetas de Telemetría Atómica (5 Métricas Físicas Clave) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">

                <!-- 1. TEMPERATURA DEL AIRE -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-slate-500 text-xs">
                        <span class="font-bold uppercase tracking-wider text-[11px] flex items-center gap-1">
                            <i data-lucide="thermometer" class="w-3.5 h-3.5 text-cyan-600"></i>
                            Temp. Aire
                        </span>
                        <span id="badge-temp-air" class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">--</span>
                    </div>
                    <div class="my-3">
                        <span id="metric-temp-air" class="text-3xl font-extrabold text-slate-800 font-mono tracking-tight">--</span>
                        <span class="text-sm font-semibold text-slate-500 font-mono">°C</span>
                    </div>
                    <div class="space-y-1 text-[11px] border-t border-slate-100 pt-2 text-slate-500 font-mono">
                        <div class="flex justify-between">
                            <span>Sensor: SENS-ENV-01</span>
                        </div>
                    </div>
                </div>

                <!-- 2. HUMEDAD DEL AIRE (RELATIVA) -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-slate-500 text-xs">
                        <span class="font-bold uppercase tracking-wider text-[11px] flex items-center gap-1">
                            <i data-lucide="droplets" class="w-3.5 h-3.5 text-emerald-600"></i>
                            Hum. Aire
                        </span>
                        <span id="badge-hum-air" class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">--</span>
                    </div>
                    <div class="my-3">
                        <span id="metric-hum-air" class="text-3xl font-extrabold text-slate-800 font-mono tracking-tight">--</span>
                        <span class="text-sm font-semibold text-slate-500 font-mono">%</span>
                    </div>
                    <div class="space-y-1 text-[11px] border-t border-slate-100 pt-2 text-slate-500 font-mono">
                        <div class="flex justify-between">
                            <span>Sensor: SENS-HUM-01</span>
                        </div>
                    </div>
                </div>

                <!-- 3. HUMEDAD DEL SUELO (CAPACITIVA) -->
                <div id="card-hum-soil" class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-slate-500 text-xs">
                        <span class="font-bold uppercase tracking-wider text-[11px] flex items-center gap-1 text-slate-700">
                            <i data-lucide="sprout" class="w-3.5 h-3.5 text-amber-600"></i>
                            Hum. Suelo
                        </span>
                        <span id="badge-hum-soil" class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">--</span>
                    </div>
                    <div class="my-3">
                        <span id="metric-hum-soil" class="text-3xl font-extrabold text-slate-800 font-mono tracking-tight">--</span>
                        <span class="text-sm font-semibold text-slate-500 font-mono">%</span>
                    </div>
                    <div class="space-y-1 text-[11px] border-t border-slate-100 pt-2 text-slate-600 font-mono">
                        <div class="flex items-center justify-between pt-1">
                            <span class="text-[10px] text-slate-500">SENS-SOIL-01..03</span>
                            <button type="button" onclick="triggerQuickWatering()" class="px-2 py-0.5 text-[10px] font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded transition-colors">
                                Regar 5m
                            </button>
                        </div>
                    </div>
                </div>

                <!-- 4. RADIACIÓN SOLAR / ILUMINACIÓN -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-slate-500 text-xs">
                        <span class="font-bold uppercase tracking-wider text-[11px] flex items-center gap-1">
                            <i data-lucide="sun" class="w-3.5 h-3.5 text-amber-500"></i>
                            Radiación / Lux
                        </span>
                        <span id="badge-lux" class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">--</span>
                    </div>
                    <div class="my-3">
                        <span id="metric-lux" class="text-3xl font-extrabold text-slate-800 font-mono tracking-tight">--</span>
                        <span class="text-sm font-semibold text-slate-500 font-mono">lux</span>
                    </div>
                    <div class="space-y-1 text-[11px] border-t border-slate-100 pt-2 text-slate-500 font-mono">
                        <div class="flex justify-between">
                            <span>Sensor: SENS-LUX-01</span>
                        </div>
                    </div>
                </div>

                <!-- 5. TEMPERATURA DEL SUSTRATO (RADICULAR) -->
                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-slate-500 text-xs">
                        <span class="font-bold uppercase tracking-wider text-[11px] flex items-center gap-1">
                            <i data-lucide="layers" class="w-3.5 h-3.5 text-teal-600"></i>
                            Temp. Sustrato
                        </span>
                        <span id="badge-temp-sub" class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">--</span>
                    </div>
                    <div class="my-3">
                        <span id="metric-temp-sub" class="text-3xl font-extrabold text-slate-800 font-mono tracking-tight">--</span>
                        <span class="text-sm font-semibold text-slate-500 font-mono">°C</span>
                    </div>
                    <div class="space-y-1 text-[11px] border-t border-slate-100 pt-2 text-slate-500 font-mono">
                        <div class="flex justify-between">
                            <span>Sensor: SENS-TEMP-S01</span>
                        </div>
                    </div>
                </div>

            </div>

            <!-- Sección Media: Gráfica Histórica + Acciones Rápidas, IA & Alertas -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                <!-- Columna Izquierda (2/3 de ancho): Curva Histórica y Parámetros Biofísicos -->
                <div class="lg:col-span-2 space-y-6">

                    <!-- Tarjeta del Lienzo de Gráfica Histórica -->
                    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                            <div>
                                <h3 class="text-sm font-bold text-slate-800">Curva Histórica de Telemetría</h3>
                                <p id="chart-sensor-subtitle" class="text-xs text-slate-500">Consultando serie histórica del backend...</p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <!-- Selector de Variable -->
                                <div class="flex items-center gap-1 bg-slate-100 p-1 rounded-lg text-xs font-semibold" id="chart-var-buttons">
                                    <button type="button" data-var="temperatura" onclick="selectChartVariable('temperatura', this)" class="px-2.5 py-1 rounded bg-white text-emerald-800 shadow-xs">Temp</button>
                                    <button type="button" data-var="humedad" onclick="selectChartVariable('humedad', this)" class="px-2.5 py-1 rounded text-slate-600 hover:text-slate-900">Humedad</button>
                                    <button type="button" data-var="luz" onclick="selectChartVariable('luz', this)" class="px-2.5 py-1 rounded text-slate-600 hover:text-slate-900">Luz</button>
                                </div>

                                <!-- Selectores de Ventana Temporal -->
                                <div class="flex items-center gap-1 bg-slate-100 p-1 rounded-lg text-xs font-semibold" id="chart-range-buttons">
                                    <button type="button" data-range="1h" onclick="selectChartRange('1h', this)" class="px-2.5 py-1 rounded text-slate-600 hover:text-slate-900">1h</button>
                                    <button type="button" data-range="6h" onclick="selectChartRange('6h', this)" class="px-2.5 py-1 rounded text-slate-600 hover:text-slate-900">6h</button>
                                    <button type="button" data-range="24h" onclick="selectChartRange('24h', this)" class="px-2.5 py-1 rounded bg-white text-emerald-800 shadow-xs">24h</button>
                                    <button type="button" data-range="7d" onclick="selectChartRange('7d', this)" class="px-2.5 py-1 rounded text-slate-600 hover:text-slate-900">7d</button>
                                </div>
                            </div>
                        </div>

                        <!-- Leyenda dinámica -->
                        <div class="flex flex-wrap items-center gap-4 text-xs font-medium text-slate-600 mb-3 border-b border-slate-100 pb-2">
                            <div class="flex items-center gap-1.5">
                                <span id="chart-legend-dot" class="w-3 h-3 rounded-full bg-cyan-600"></span>
                                <span id="chart-legend-label">Temperatura (°C)</span>
                            </div>
                            <div class="flex items-center gap-1.5 ml-auto text-rose-500 font-mono text-[11px]">
                                <span class="w-3 h-0.5 border-t-2 border-dashed border-rose-500"></span>
                                <span id="chart-comfort-range">Banda confort: --</span>
                            </div>
                        </div>

                        <!-- Lienzo Interactivo HTML5 Canvas -->
                        <div class="w-full relative h-[280px]">
                            <canvas id="telemetryHistoryChart" class="w-full h-full block"></canvas>
                        </div>
                    </div>

                    <!-- Fila de Cálculos Agronómicos Derivados (VPD, Rocío, EC, CO2) -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">

                        <!-- Déficit de Presión de Vapor (VPD) -->
                        <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Déficit Presión Vapor (VPD)</span>
                            <div class="my-1.5">
                                <span id="calc-vpd" class="text-xl font-extrabold text-emerald-800 font-mono">--</span>
                                <span class="text-xs text-slate-500 font-mono">kPa</span>
                            </div>
                            <span id="calc-vpd-note" class="text-[11px] text-slate-500 font-semibold block">Cálculo psicrométrico</span>
                        </div>

                        <!-- Punto de Rocío (Dew Point) -->
                        <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Punto de Rocío (Dew)</span>
                            <div class="my-1.5">
                                <span id="calc-dew" class="text-xl font-extrabold text-slate-800 font-mono">--</span>
                                <span class="text-xs text-slate-500 font-mono">°C</span>
                            </div>
                            <span id="calc-dew-note" class="text-[11px] text-slate-500 block">Condensación foliar</span>
                        </div>

                        <!-- Conductividad Eléctrica (EC) -->
                        <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Conductividad Eléc. (EC)</span>
                            <div class="my-1.5">
                                <span id="calc-ec" class="text-xl font-extrabold text-slate-800 font-mono">--</span>
                                <span class="text-xs text-slate-500 font-mono">mS/cm</span>
                            </div>
                            <span id="calc-ec-note" class="text-[11px] text-amber-600 font-medium block">Sin sensor físico</span>
                        </div>

                        <!-- CO2 Fotosintético -->
                        <div class="bg-white p-3.5 rounded-xl border border-slate-200 shadow-xs">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">CO₂ Fotosintético</span>
                            <div class="my-1.5">
                                <span id="calc-co2" class="text-xl font-extrabold text-slate-800 font-mono">--</span>
                                <span class="text-xs text-slate-500 font-mono">ppm</span>
                            </div>
                            <span id="calc-co2-note" class="text-[11px] text-amber-600 font-medium block">Sin sensor físico</span>
                        </div>

                    </div>

                    <!-- Tarjeta: Última Recomendación / Análisis IA -->
                    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-3">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                                <i data-lucide="sparkles" class="w-4 h-4 text-emerald-600"></i>
                                <span>Recomendación IA Reciente</span>
                            </h3>
                            <span id="ai-latest-meta" class="text-[10px] font-mono text-slate-400">--</span>
                        </div>
                        <div id="ai-latest-body" class="text-xs text-slate-600 leading-relaxed">
                            Consultando módulo de análisis IA...
                        </div>
                    </div>

                </div>

                <!-- Columna Derecha (1/3 de ancho): Acciones Rápidas y Alertas Recientes -->
                <div class="space-y-6">

                    <!-- Tarjeta: Acciones Rápidas de Zona -->
                    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-4">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                                <i data-lucide="sliders" class="w-4 h-4 text-emerald-600"></i>
                                Acciones Rápidas
                            </h3>
                            <span id="quick-actuators-badge" class="px-2 py-0.5 text-[9px] font-mono font-bold bg-emerald-100 text-emerald-800 rounded">
                                HARDWARE REAL
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500">Intervención manual directa sobre actuadores físicos conectados.</p>

                        <!-- Control 1: Bomba de Riego (bomba_riego) -->
                        <div class="p-3 bg-slate-50 rounded-lg border border-slate-200 flex items-center justify-between gap-2">
                            <div>
                                <p id="quick-valve-title" class="text-xs font-bold text-slate-800">Bomba de Riego</p>
                                <p id="quick-valve-sub" class="text-[11px] text-slate-500">Consultando estado...</p>
                            </div>
                            <button id="quick-valve-btn" type="button" onclick="toggleQuickValve()" class="px-3 py-1.5 text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg transition-colors shrink-0">
                                Activar 5m
                            </button>
                        </div>

                        <!-- Controles sin hardware físico instalado -->
                        <div class="p-3 bg-slate-50/70 rounded-lg border border-dashed border-slate-200 flex items-center justify-between opacity-75">
                            <div>
                                <p class="text-xs font-bold text-slate-700">Extractores Techo</p>
                                <p class="text-[10px] text-slate-500">No instalado en hardware</p>
                            </div>
                            <span class="px-2 py-0.5 text-[10px] font-mono bg-slate-200 text-slate-600 rounded">N/D</span>
                        </div>

                        <div class="p-3 bg-slate-50/70 rounded-lg border border-dashed border-slate-200 flex items-center justify-between opacity-75">
                            <div>
                                <p class="text-xs font-bold text-slate-700">Nebulizador Humedad</p>
                                <p class="text-[10px] text-slate-500">No instalado en hardware</p>
                            </div>
                            <span class="px-2 py-0.5 text-[10px] font-mono bg-slate-200 text-slate-600 rounded">N/D</span>
                        </div>

                        <div class="p-3 bg-slate-50/70 rounded-lg border border-dashed border-slate-200 flex items-center justify-between opacity-75">
                            <div>
                                <p class="text-xs font-bold text-slate-700">Cortina de Sombreo</p>
                                <p class="text-[10px] text-slate-500">No instalado en hardware</p>
                            </div>
                            <span class="px-2 py-0.5 text-[10px] font-mono bg-slate-200 text-slate-600 rounded">N/D</span>
                        </div>

                        <a href="actuadores.php" class="block text-center text-xs font-semibold text-emerald-700 hover:text-emerald-800 hover:underline pt-1">
                            Ir a Tablero de Actuadores Completo &rarr;
                        </a>
                    </div>

                    <!-- Tarjeta: Flujo de Alertas Recientes -->
                    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-3">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                                <i data-lucide="bell" class="w-4 h-4 text-rose-500"></i>
                                Alertas Recientes
                            </h3>
                            <span id="alerts-indicator-dot" class="w-2 h-2 rounded-full bg-slate-300"></span>
                        </div>

                        <div id="alerts-list" class="space-y-3 pt-1">
                            <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-500">
                                Cargando alertas del sistema...
                            </div>
                        </div>

                        <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-[11px]">
                            <span id="alerts-count-text" class="text-slate-400 font-mono">-- alertas</span>
                            <a href="historico.php?filtro=alertas" class="text-emerald-700 font-bold hover:underline">
                                Ver registro completo &rarr;
                            </a>
                        </div>
                    </div>

                </div>

            </div>

        </main>
    </div>
</div>

<!-- Lógica del Dashboard conectada al Backend REST -->
<script>
    let refreshTimer = null;
    let currentChartVariable = 'temperatura';
    let currentChartRange = '24h';
    let pumpIsOn = false;

    function formatLuxDisplay(val) {
        if (val === null || val === undefined || val === '') return '--';
        const num = Number(val);
        if (Number.isNaN(num)) return '--';
        if (num >= 1000) return (num / 1000).toFixed(1) + 'k';
        return String(Math.round(num));
    }

    function formatTimeLabel(isoStr) {
        if (!isoStr) return '--';
        const d = new Date(isoStr);
        if (Number.isNaN(d.getTime())) return String(isoStr);
        return d.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }

    function setBadgeState(id, hasValue, label, tone) {
        const el = document.getElementById(id);
        if (!el) return;
        if (!hasValue) {
            el.textContent = '--';
            el.className = 'px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-500';
            return;
        }
        el.textContent = label;
        if (tone === 'warn') {
            el.className = 'px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-800';
        } else if (tone === 'ok') {
            el.className = 'px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800';
        } else {
            el.className = 'px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700';
        }
    }

    function updateTelemetryCards(payload) {
        const api = window.AgroPulseAPI;
        const d = (payload && payload.data) || {};

        document.getElementById('metric-temp-air').textContent = api.fmt(d.temp_air_c, 1);
        document.getElementById('metric-hum-air').textContent = api.fmt(d.hum_air_pct, 1);
        document.getElementById('metric-hum-soil').textContent = api.fmt(d.hum_soil_pct, 1);
        document.getElementById('metric-lux').textContent = formatLuxDisplay(d.radiation_lux);
        document.getElementById('metric-temp-sub').textContent = api.fmt(d.temp_substrate_c, 1);

        setBadgeState('badge-temp-air', d.temp_air_c != null, 'Activo', 'ok');
        setBadgeState('badge-hum-air', d.hum_air_pct != null, 'Activo', 'ok');
        setBadgeState(
            'badge-hum-soil',
            d.hum_soil_pct != null,
            d.hum_soil_pct != null && Number(d.hum_soil_pct) < 60 ? 'Bajo Umbral' : 'Óptimo',
            d.hum_soil_pct != null && Number(d.hum_soil_pct) < 60 ? 'warn' : 'ok'
        );
        setBadgeState('badge-lux', d.radiation_lux != null, 'Activo', 'ok');
        setBadgeState('badge-temp-sub', d.temp_substrate_c != null, 'Activo', 'ok');

        let vpdText = '--';
        if (d.vpd_kpa !== null && d.vpd_kpa !== undefined) {
            vpdText = api.fmt(d.vpd_kpa, 2);
        } else if (d.temp_air_c != null && d.hum_air_pct != null) {
            vpdText = calculateVPD(Number(d.temp_air_c), Number(d.hum_air_pct)).toFixed(2);
        }
        document.getElementById('calc-vpd').textContent = vpdText;

        let dewText = '--';
        if (d.dew_point_c !== null && d.dew_point_c !== undefined) {
            dewText = api.fmt(d.dew_point_c, 1);
        } else if (d.temp_air_c != null && d.hum_air_pct != null) {
            dewText = calculateDewPoint(Number(d.temp_air_c), Number(d.hum_air_pct)).toFixed(1);
        }
        document.getElementById('calc-dew').textContent = dewText;

        const ecEl = document.getElementById('calc-ec');
        const ecNoteEl = document.getElementById('calc-ec-note');
        if (d.ec_ms_cm === null || d.ec_ms_cm === undefined) {
            ecEl.textContent = '--';
            ecNoteEl.textContent = 'Sin sensor físico';
        } else {
            ecEl.textContent = api.fmt(d.ec_ms_cm, 2);
            ecNoteEl.textContent = 'Lectura activa';
        }

        const co2El = document.getElementById('calc-co2');
        const co2NoteEl = document.getElementById('calc-co2-note');
        if (d.co2_ppm === null || d.co2_ppm === undefined) {
            co2El.textContent = '--';
            co2NoteEl.textContent = 'Sin sensor físico';
        } else {
            co2El.textContent = api.fmt(d.co2_ppm, 0);
            co2NoteEl.textContent = 'Lectura activa';
        }

        const tsLabel = payload && payload.timestamp ? formatTimeLabel(payload.timestamp) : formatTimeLabel(new Date().toISOString());
        document.getElementById('last-update-text').textContent = tsLabel;
    }

    async function loadHistoryChartData() {
        const api = window.AgroPulseAPI;
        const subtitleEl = document.getElementById('chart-sensor-subtitle');
        const legendLabelEl = document.getElementById('chart-legend-label');
        const legendDotEl = document.getElementById('chart-legend-dot');
        const comfortEl = document.getElementById('chart-comfort-range');

        if (api.getMode() === 'demo') {
            const demoPayload = {
                variable: currentChartVariable,
                unit: currentChartVariable === 'temperatura' ? '°C' : (currentChartVariable === 'humedad' ? '%' : 'lux'),
                comfortMin: currentChartVariable === 'temperatura' ? 20 : (currentChartVariable === 'humedad' ? 50 : 10000),
                comfortMax: currentChartVariable === 'temperatura' ? 28 : (currentChartVariable === 'humedad' ? 80 : 35000),
                xLabels: ['10:00', '10:30', '11:00', '11:30', '12:00', '12:30'],
                points: [
                    { label: '10:00', value: currentChartVariable === 'temperatura' ? 23.1 : (currentChartVariable === 'humedad' ? 64 : 15200) },
                    { label: '10:30', value: currentChartVariable === 'temperatura' ? 23.8 : (currentChartVariable === 'humedad' ? 62 : 16800) },
                    { label: '11:00', value: currentChartVariable === 'temperatura' ? 24.2 : (currentChartVariable === 'humedad' ? 61 : 18500) },
                    { label: '11:30', value: currentChartVariable === 'temperatura' ? 24.5 : (currentChartVariable === 'humedad' ? 60 : 19100) },
                    { label: '12:00', value: currentChartVariable === 'temperatura' ? 24.1 : (currentChartVariable === 'humedad' ? 62 : 18400) },
                    { label: '12:30', value: currentChartVariable === 'temperatura' ? 24.0 : (currentChartVariable === 'humedad' ? 63 : 17900) }
                ],
                sensorName: 'Simulación Demo'
            };
            renderHistoryChart('telemetryHistoryChart', demoPayload);
            return;
        }

        const labelNames = {
            temperatura: 'Temperatura',
            humedad: 'Humedad',
            luz: 'Radiación Lumínica'
        };
        const dotColors = {
            temperatura: 'w-3 h-3 rounded-full bg-cyan-600',
            humedad: 'w-3 h-3 rounded-full bg-emerald-600',
            luz: 'w-3 h-3 rounded-full bg-amber-500'
        };

        try {
            const data = await api.request('/mediciones/historico?variable=' + encodeURIComponent(currentChartVariable) + '&rango=' + encodeURIComponent(currentChartRange));
            if (subtitleEl) {
                subtitleEl.textContent = (data.sensorName || 'Sensor') + ' • Ventana ' + currentChartRange;
            }
            if (legendLabelEl) {
                legendLabelEl.textContent = (labelNames[currentChartVariable] || currentChartVariable) + (data.unit ? ' (' + data.unit + ')' : '');
            }
            if (legendDotEl) {
                legendDotEl.className = dotColors[currentChartVariable] || 'w-3 h-3 rounded-full bg-emerald-600';
            }
            if (comfortEl) {
                const minTxt = data.comfortMin != null ? data.comfortMin : '--';
                const maxTxt = data.comfortMax != null ? data.comfortMax : '--';
                comfortEl.textContent = 'Banda confort: ' + minTxt + ' - ' + maxTxt + (data.unit ? ' ' + data.unit : '');
            }
            renderHistoryChart('telemetryHistoryChart', data);
        } catch (err) {
            if (subtitleEl) subtitleEl.textContent = 'Sin datos históricos disponibles';
            renderHistoryChart('telemetryHistoryChart', { points: [] });
        }
    }

    function selectChartVariable(variable, btn) {
        currentChartVariable = variable;
        const buttons = document.querySelectorAll('#chart-var-buttons button');
        buttons.forEach((b) => {
            b.className = 'px-2.5 py-1 rounded text-slate-600 hover:text-slate-900';
        });
        if (btn) btn.className = 'px-2.5 py-1 rounded bg-white text-emerald-800 shadow-xs';
        loadHistoryChartData();
    }

    function selectChartRange(range, btn) {
        currentChartRange = range;
        const buttons = document.querySelectorAll('#chart-range-buttons button');
        buttons.forEach((b) => {
            b.className = 'px-2.5 py-1 rounded text-slate-600 hover:text-slate-900';
        });
        if (btn) btn.className = 'px-2.5 py-1 rounded bg-white text-emerald-800 shadow-xs';
        loadHistoryChartData();
    }

    async function loadAlertsAndAi() {
        const api = window.AgroPulseAPI;
        const alertsList = document.getElementById('alerts-list');
        const alertsCount = document.getElementById('alerts-count-text');
        const alertsDot = document.getElementById('alerts-indicator-dot');
        const aiBody = document.getElementById('ai-latest-body');
        const aiMeta = document.getElementById('ai-latest-meta');

        try {
            const alerts = await api.request('/alertas');
            if (Array.isArray(alerts) && alerts.length > 0) {
                const slice = alerts.slice(0, 4);
                alertsList.innerHTML = slice.map((a) => {
                    const kind = String(a.kind || '').toLowerCase();
                    const boxClass = kind === 'critical' || kind === 'error'
                        ? 'p-3 rounded-lg bg-rose-50/70 border-l-4 border-rose-500 text-xs text-rose-900'
                        : (kind === 'warning' || kind === 'warn'
                            ? 'p-3 rounded-lg bg-amber-50/70 border-l-4 border-amber-500 text-xs text-amber-900'
                            : 'p-3 rounded-lg bg-emerald-50/70 border-l-4 border-emerald-500 text-xs text-emerald-900');

                    return '<div class="' + boxClass + '">' +
                        '<div class="flex items-center justify-between font-bold gap-2">' +
                        '<span>' + api.escapeHtml(a.title || a.tag || 'Alerta') + '</span>' +
                        '<span class="text-[10px] font-mono opacity-80 shrink-0">' + api.escapeHtml(a.time || '') + '</span>' +
                        '</div>' +
                        '<p class="text-[11px] mt-1 leading-snug opacity-90">' + api.escapeHtml(a.body || a.detail || '') + '</p>' +
                        '</div>';
                }).join('');

                if (alertsCount) alertsCount.textContent = alerts.length + ' alerta(s)';
                if (alertsDot) alertsDot.className = 'w-2 h-2 rounded-full bg-rose-500';
            } else {
                alertsList.innerHTML = '<div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-500">Sin alertas activas en este momento.</div>';
                if (alertsCount) alertsCount.textContent = '0 alertas';
                if (alertsDot) alertsDot.className = 'w-2 h-2 rounded-full bg-emerald-500';
            }
        } catch (_err) {
            alertsList.innerHTML = '<div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-500">No se pudieron cargar las alertas.</div>';
        }

        try {
            const aiRes = await api.request('/api/v1/ai/latest');
            const rows = aiRes && Array.isArray(aiRes.data) ? aiRes.data : [];
            if (rows.length > 0) {
                const item = rows[0];
                const conf = item.confianza != null ? ' • Confianza: ' + api.escapeHtml(item.confianza) : '';
                if (aiMeta) {
                    aiMeta.textContent = api.escapeHtml(item.modelo || 'IA') + ' • ' + api.escapeHtml(item.generado_en || '') + conf;
                }
                if (aiBody) {
                    const detalle = item.detalle != null ? (typeof item.detalle === 'string' ? item.detalle : JSON.stringify(item.detalle)) : '--';
                    aiBody.innerHTML =
                        '<div class="flex flex-wrap items-center gap-2 mb-1">' +
                        '<span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px] uppercase">' + api.escapeHtml(item.tipo || 'Predicción') + '</span>' +
                        '<span class="font-mono font-bold text-slate-800">Valor: ' + api.escapeHtml(item.valor != null ? item.valor : '--') + '</span>' +
                        '</div>' +
                        '<p class="text-slate-600">' + api.escapeHtml(detalle) + '</p>';
                }
            } else {
                if (aiMeta) aiMeta.textContent = 'Sin registros';
                if (aiBody) aiBody.textContent = 'Sin recomendaciones IA generadas aún.';
            }
        } catch (_err) {
            if (aiMeta) aiMeta.textContent = '--';
            if (aiBody) aiBody.textContent = 'Módulo IA no disponible temporalmente.';
        }
    }

    async function syncQuickActuatorState() {
        const api = window.AgroPulseAPI;
        const btn = document.getElementById('quick-valve-btn');
        const sub = document.getElementById('quick-valve-sub');
        const title = document.getElementById('quick-valve-title');
        if (!btn) return;

        try {
            const res = await api.request('/actuadores');
            const list = res && Array.isArray(res.actuators) ? res.actuators : [];
            const pump = list.find((a) => a && a.id === 'bomba_riego') || list[0];

            if (!pump) {
                if (sub) sub.textContent = 'Sin datos de bomba_riego';
                return;
            }

            pumpIsOn = Boolean(pump.on);
            if (title) title.textContent = pump.name || 'Bomba de Riego';
            if (sub) {
                const extra = pump.remaining ? ' (' + pump.remaining + ')' : '';
                sub.textContent = (pump.statusText || (pumpIsOn ? 'Activo' : 'Inactivo')) + extra;
            }

            if (pumpIsOn) {
                btn.textContent = 'Detener';
                btn.className = 'px-3 py-1.5 text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white rounded-lg transition-colors shrink-0';
            } else {
                btn.textContent = 'Activar 5m';
                btn.className = 'px-3 py-1.5 text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg transition-colors shrink-0';
            }
        } catch (_err) {
            if (sub) sub.textContent = 'Sin conexión con /actuadores';
        }
    }

    async function refreshTelemetryManual(notifyUser) {
        const api = window.AgroPulseAPI;
        const modeBadge = document.getElementById('telemetry-mode-badge');

        if (api.getMode() === 'demo') {
            if (modeBadge) modeBadge.textContent = 'Modo Demo Simulado';
            const t = parseFloat((24.0 + (Math.random() * 0.4 - 0.2)).toFixed(1));
            const h = parseFloat((62.0 + (Math.random() * 0.8 - 0.4)).toFixed(1));
            const s = parseFloat((58.0 + (Math.random() * 0.4 - 0.2)).toFixed(1));
            updateTelemetryCards({
                timestamp: new Date().toISOString(),
                data: {
                    temp_air_c: t,
                    hum_air_pct: h,
                    hum_soil_pct: s,
                    radiation_lux: 18500,
                    temp_substrate_c: 22.1,
                    vpd_kpa: calculateVPD(t, h),
                    dew_point_c: calculateDewPoint(t, h),
                    ec_ms_cm: null,
                    co2_ppm: null
                }
            });
            await loadHistoryChartData();
            if (notifyUser) showNotification('Telemetría demo actualizada', 'info');
            return;
        }

        if (modeBadge) modeBadge.textContent = 'Modo Real (API)';

        try {
            const live = await api.request('/api/v1/telemetry/live');
            updateTelemetryCards(live);
            if (notifyUser) {
                showNotification('Telemetría actualizada desde backend', 'success');
            }
        } catch (err) {
            if (notifyUser) {
                showNotification((err && err.message) || 'Error al obtener telemetría en vivo', 'error');
            }
        }

        await Promise.all([
            loadHistoryChartData(),
            loadAlertsAndAi(),
            syncQuickActuatorState()
        ]);
    }

    async function sendPumpCommand(action, durationMinutes) {
        const api = window.AgroPulseAPI;
        const btn = document.getElementById('quick-valve-btn');

        if (api.getMode() === 'demo') {
            pumpIsOn = action === 'START';
            showNotification('Modo Demo: bomba_riego ' + action, 'info');
            return;
        }

        if (btn) btn.disabled = true;
        try {
            await api.request('/api/v1/actuators/command', {
                method: 'POST',
                body: {
                    actuator_code: 'bomba_riego',
                    action: action,
                    parameters: { duration_minutes: durationMinutes || 5 }
                }
            });
            showNotification(
                action === 'START'
                    ? 'Comando START enviado a bomba_riego (' + (durationMinutes || 5) + ' min)'
                    : 'Comando STOP enviado a bomba_riego',
                'success'
            );
            await syncQuickActuatorState();
        } catch (err) {
            showNotification((err && err.message) || 'Error al enviar comando a bomba_riego', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function triggerQuickWatering() {
        return sendPumpCommand('START', 5);
    }

    function toggleQuickValve() {
        return sendPumpCommand(pumpIsOn ? 'STOP' : 'START', 5);
    }

    function toggleAutoRefresh(active) {
        if (refreshTimer) {
            clearInterval(refreshTimer);
            refreshTimer = null;
        }
        if (active) {
            refreshTimer = setInterval(() => refreshTelemetryManual(false), 5000);
            showNotification('Auto-refresco activado (5s)', 'info');
        } else {
            showNotification('Auto-refresco pausado', 'warning');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        refreshTelemetryManual(false);
        refreshTimer = setInterval(() => refreshTelemetryManual(false), 5000);
    });
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>

<?php
/**
 * ============================================================================
 * ARCHIVO: conectividad.php
 * PROPÓSITO: Panel de Administración de Conectividad, Hardware y Gateway IoT.
 *            Conecta la URL del backend REST, prueba de latencia en vivo (GET /),
 *            diagnóstico completo (GET /health y GET /red/estado), y consola
 *            de eventos reales o modo demo explícito.
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT
 * ============================================================================
 */

$pageTitle = 'Conectividad, Hardware y Gateway IoT';

require_once __DIR__ . '/includes/header.php';
?>

<!-- Contenedor Maestro con Layout Dividido (Sidebar Drawer en móvil + Fijo en escritorio) -->
<div class="flex min-h-screen lg:h-screen lg:overflow-hidden bg-slate-50">

    <!-- Barra Lateral de Navegación -->
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <!-- Área de Trabajo Principal con Scroll Independiente -->
    <div class="flex-1 flex flex-col min-w-0 overflow-x-hidden lg:overflow-y-auto">

        <!-- Barra Superior de Diagnóstico y Estado en Vivo -->
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <!-- Contenido Específico del Módulo de Hardware -->
        <main class="p-3 sm:p-6 space-y-4 sm:space-y-6">

            <!-- Franja Superior de Estado -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div>
                    <div class="flex items-center gap-2 text-xs font-mono font-bold text-emerald-700">
                        <span class="px-2 py-0.5 rounded bg-emerald-100 uppercase">INFRAESTRUCTURA &amp; GATEWAY</span>
                        <span id="conn-service-name">Backend AgroPulse</span>
                    </div>
                    <h2 class="text-base font-bold text-slate-800 mt-1">Conectividad, Hardware y Gateway IoT</h2>
                    <p class="text-xs text-slate-500">Configuración de endpoint REST, diagnóstico de base de datos, broker MQTT y nodos físicos.</p>
                </div>

                <div class="flex items-center gap-6 text-xs font-mono">
                    <div class="text-right">
                        <span class="text-slate-400 block text-[10px]">Nodos Saludables</span>
                        <span id="conn-nodes-summary" class="text-emerald-700 font-bold flex items-center gap-1 justify-end">
                            <i data-lucide="cpu" class="w-3.5 h-3.5"></i>
                            <span>-- / --</span>
                        </span>
                    </div>
                    <div class="text-right">
                        <span class="text-slate-400 block text-[10px]">Uptime Backend</span>
                        <span id="conn-uptime-summary" class="text-slate-700 font-bold flex items-center gap-1 justify-end">
                            <i data-lucide="clock" class="w-3.5 h-3.5 text-amber-500"></i>
                            <span>--</span>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Selector de Modo de Operación del Bus -->
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <i data-lucide="git-branch" class="w-4 h-4 text-emerald-600"></i>
                        <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Modo de Operación del Bus</h3>
                        <span id="conn-mode-badge" class="px-2 py-0.5 text-[10px] font-mono font-bold bg-emerald-100 text-emerald-800 rounded">
                            • Real
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5">Modo Real consume el backend REST; Modo Demo activa simulación local en el navegador.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="btn-mode-real" onclick="setBusMode('real')" class="px-3.5 py-2 text-xs font-semibold rounded-lg border flex items-center gap-1.5 transition-all bg-emerald-700 text-white border-emerald-700 shadow-xs">
                        <i data-lucide="radio" class="w-3.5 h-3.5"></i>
                        <span>Modo Real (API / MQTT)</span>
                    </button>
                    <button type="button" id="btn-mode-demo" onclick="setBusMode('demo')" class="px-3.5 py-2 text-xs font-semibold rounded-lg border flex items-center gap-1.5 transition-all bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200">
                        <i data-lucide="sliders" class="w-3.5 h-3.5 text-slate-500"></i>
                        <span>Modo Demo Simulado</span>
                    </button>
                </div>
            </div>

            <!-- Fila: Configuración del Servidor Central & Métricas de Red -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                <!-- Parámetros del Servidor y Broker MQTT (2/3 de ancho) -->
                <div class="lg:col-span-2 bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <i data-lucide="server" class="w-4 h-4 text-emerald-600"></i>
                            <div>
                                <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Servidor Central &amp; Broker MQTT</h3>
                                <p class="text-[11px] text-slate-500">URL del backend REST y parámetros reportados por /health y /red/estado</p>
                            </div>
                        </div>
                        <span id="conn-sync-badge" class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-slate-100 text-slate-700 border border-slate-200">
                            --
                        </span>
                    </div>

                    <!-- Input: URL Base de la API REST -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1" for="api-base-url">URL Base de la API REST</label>
                        <div class="flex flex-col sm:flex-row gap-2">
                            <input type="text" id="api-base-url" placeholder="http://localhost:3000" class="flex-1 min-w-0 px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none bg-slate-50">
                            <button type="button" onclick="testApiEndpoint()" class="px-4 py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold rounded-lg shadow-sm flex items-center justify-center gap-1.5 transition-colors shrink-0">
                                <i data-lucide="check" class="w-3.5 h-3.5"></i>
                                <span>Guardar &amp; Probar</span>
                            </button>
                        </div>
                    </div>

                    <!-- Grid de Parámetros MQTT y Gateway -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                        <div class="p-3 bg-slate-50 rounded-lg border border-slate-200">
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Broker MQTT</span>
                            <div id="conn-mqtt-status" class="font-mono text-xs font-bold text-slate-800 my-1">--</div>
                            <span id="conn-mqtt-topics" class="text-[10px] font-mono text-slate-500 block break-all">--</span>
                        </div>

                        <div class="p-3 bg-slate-50 rounded-lg border border-slate-200">
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Estado ESP32 &amp; Buffer</span>
                            <div id="conn-esp32-state" class="font-mono text-xs font-bold text-emerald-700 my-1">--</div>
                            <span id="conn-mqtt-last" class="text-[10px] font-mono text-slate-500 block">--</span>
                        </div>

                        <div class="p-3 bg-slate-50 rounded-lg border border-slate-200">
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Ping HTTP / Latencia API</span>
                            <div class="flex items-center justify-between my-1">
                                <span id="conn-ping-status" class="text-xs font-bold text-slate-800">--</span>
                                <span id="conn-ping-ms" class="text-[10px] font-mono text-slate-500">--</span>
                            </div>
                            <button type="button" onclick="executePingDiagnostic()" class="text-[10px] font-bold text-emerald-700 hover:underline flex items-center gap-1 pt-1">
                                <i data-lucide="activity" class="w-3 h-3"></i>
                                <span>Ejecutar Ping de Diagnóstico</span>
                            </button>
                        </div>

                        <div class="p-3 bg-slate-50 rounded-lg border border-slate-200">
                            <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Gateway Red</span>
                            <div id="conn-gateway-info" class="font-mono text-xs font-bold text-slate-800 my-1">--</div>
                            <span id="conn-gateway-extra" class="text-[10px] font-mono text-slate-500 block">--</span>
                        </div>
                    </div>
                </div>

                <!-- Estado Base de Datos Supabase / Postgres (1/3 de ancho) -->
                <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-4 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between text-xs border-b border-slate-100 pb-2">
                            <span class="font-bold uppercase tracking-wider text-slate-500 text-[10px]">Base de Datos (Supabase / PG)</span>
                            <span id="conn-db-badge" class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700">--</span>
                        </div>

                        <div class="my-4">
                            <span id="conn-db-latency" class="text-3xl font-extrabold text-slate-800 font-mono tracking-tight">--</span>
                            <span class="text-xs font-semibold text-slate-500 font-mono">ms</span>
                            <p id="conn-schema-text" class="text-[11px] text-slate-500 mt-1 leading-snug">Esquema: --</p>
                        </div>
                    </div>

                    <div class="p-3 bg-slate-50 rounded-lg border border-slate-200 text-[11px] font-mono space-y-1">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Cloud Sync:</span>
                            <strong id="conn-cloud-sync" class="text-slate-800">--</strong>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Pendientes Buffer:</span>
                            <strong id="conn-buffer-pending" class="text-slate-800">--</strong>
                        </div>
                        <div id="conn-mqtt-error" class="text-[10px] text-rose-600 hidden pt-1 break-all"></div>
                    </div>
                </div>

            </div>

            <!-- Fila: Nodos de Hardware / Red -->
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                        <i data-lucide="cpu" class="w-4 h-4 text-emerald-600"></i>
                        <span>Estado de Nodos y Servicios (GET /red/estado)</span>
                    </h3>
                    <button type="button" onclick="refreshConnectivityState()" class="px-3 py-1.5 text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-lg shadow-xs flex items-center gap-1.5 transition-colors">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-slate-500"></i>
                        <span>Refrescar Estado</span>
                    </button>
                </div>

                <div id="nodes-grid" class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="bg-white p-5 rounded-xl border border-slate-200 text-xs text-slate-500">
                        Consultando /red/estado...
                    </div>
                </div>
            </div>

            <!-- Fila: Consola de Eventos / Tráfico MQTT -->
            <div id="mqtt-terminal-card" class="bg-slate-950 text-slate-200 rounded-xl border border-slate-800 shadow-md p-5 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-800 pb-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <i data-lucide="terminal" class="w-4 h-4 text-emerald-400"></i>
                            <h3 class="text-xs font-bold text-white uppercase tracking-wider font-mono">Consola de Eventos y Telemetría</h3>
                        </div>
                        <p id="console-subtitle" class="text-[11px] text-slate-400 mt-0.5">Modo Real: últimos eventos de /api/v1/audit/logs?per_page=20</p>
                    </div>

                    <div class="flex items-center gap-4 text-xs font-mono">
                        <label class="flex items-center gap-1.5 text-slate-300 cursor-pointer text-[11px]">
                            <input type="checkbox" checked onchange="toggleAutoScroll(this.checked)" class="rounded text-emerald-500 bg-slate-800 border-slate-700">
                            <span>Auto-Scroll</span>
                        </label>
                        <button type="button" onclick="clearMqttConsole()" class="px-2.5 py-1 text-[11px] bg-slate-800 hover:bg-slate-700 text-slate-300 rounded border border-slate-700 transition-colors">
                            Limpiar
                        </button>
                    </div>
                </div>

                <div id="mqtt-console-output" class="h-64 overflow-y-auto font-mono text-[11px] space-y-1 p-2 bg-black/40 rounded-lg border border-slate-900">
                    <div class="text-slate-500 py-1">// Cargando eventos desde el backend...</div>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- Lógica de Conectividad conectada al Backend REST -->
<script>
    function applyModeButtonsUI(mode) {
        const btnReal = document.getElementById('btn-mode-real');
        const btnDemo = document.getElementById('btn-mode-demo');
        const modeBadge = document.getElementById('conn-mode-badge');
        const consoleSub = document.getElementById('console-subtitle');

        if (mode === 'real') {
            btnReal.className = 'px-3.5 py-2 text-xs font-semibold rounded-lg border flex items-center gap-1.5 transition-all bg-emerald-700 text-white border-emerald-700 shadow-xs';
            btnDemo.className = 'px-3.5 py-2 text-xs font-semibold rounded-lg border flex items-center gap-1.5 transition-all bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200';
            if (modeBadge) {
                modeBadge.textContent = '• Real';
                modeBadge.className = 'px-2 py-0.5 text-[10px] font-mono font-bold bg-emerald-100 text-emerald-800 rounded';
            }
            if (consoleSub) {
                consoleSub.textContent = 'Modo Real: últimos eventos de /api/v1/audit/logs?per_page=20';
            }
        } else {
            btnDemo.className = 'px-3.5 py-2 text-xs font-semibold rounded-lg border flex items-center gap-1.5 transition-all bg-emerald-700 text-white border-emerald-700 shadow-xs';
            btnReal.className = 'px-3.5 py-2 text-xs font-semibold rounded-lg border flex items-center gap-1.5 transition-all bg-slate-100 text-slate-700 border-slate-200 hover:bg-slate-200';
            if (modeBadge) {
                modeBadge.textContent = '• Demo Simulado';
                modeBadge.className = 'px-2 py-0.5 text-[10px] font-mono font-bold bg-amber-100 text-amber-800 rounded';
            }
            if (consoleSub) {
                consoleSub.textContent = 'Modo Demo: simulación local de paquetes MQTT en el navegador';
            }
        }
    }

    function setBusMode(mode) {
        const api = window.AgroPulseAPI;
        const selected = api.setMode(mode);
        AgroPulseState.operationMode = selected;
        applyModeButtonsUI(selected);
        initMqttConsoleStream();
        if (typeof hydrateTopbar === 'function') hydrateTopbar();
        showNotification(
            selected === 'real' ? 'Modo Real activado (Backend REST)' : 'Modo Demo Simulado activado',
            selected === 'real' ? 'success' : 'warning'
        );
    }

    function formatUptime(secs) {
        const n = Number(secs);
        if (Number.isNaN(n)) return '--';
        const h = Math.floor(n / 3600);
        const m = Math.floor((n % 3600) / 60);
        const s = Math.floor(n % 60);
        if (h > 0) return h + 'h ' + m + 'm';
        if (m > 0) return m + 'm ' + s + 's';
        return s + 's';
    }

    async function executePingDiagnostic() {
        const api = window.AgroPulseAPI;
        const pingStatus = document.getElementById('conn-ping-status');
        const pingMs = document.getElementById('conn-ping-ms');
        const t0 = performance.now();

        try {
            const rootRes = await api.request('/');
            const latency = Math.max(1, Math.round(performance.now() - t0));
            const ok = Boolean(rootRes && rootRes.ok);
            if (pingStatus) pingStatus.textContent = ok ? 'HTTP 200 OK' : 'Respuesta inesperada';
            if (pingMs) pingMs.textContent = latency + ' ms';
            showNotification('Ping a GET / exitoso: ' + latency + ' ms', 'success');
            return latency;
        } catch (err) {
            if (pingStatus) pingStatus.textContent = 'Sin conexión';
            if (pingMs) pingMs.textContent = '--';
            showNotification((err && err.message) || 'Error en ping a GET /', 'error');
            return null;
        }
    }

    async function testApiEndpoint() {
        const api = window.AgroPulseAPI;
        const urlInput = document.getElementById('api-base-url');
        const saved = api.setBaseUrl(urlInput.value);
        urlInput.value = saved;

        await executePingDiagnostic();
        await refreshConnectivityState();
        if (typeof hydrateTopbar === 'function') hydrateTopbar();
        initMqttConsoleStream();
    }

    function renderNodes(nodes) {
        const api = window.AgroPulseAPI;
        const grid = document.getElementById('nodes-grid');
        if (!grid) return;

        if (!Array.isArray(nodes) || nodes.length === 0) {
            grid.innerHTML = '<div class="bg-white p-5 rounded-xl border border-slate-200 text-xs text-slate-500">Sin nodos reportados por /red/estado.</div>';
            return;
        }

        grid.innerHTML = nodes.map((n) => {
            const healthy = Boolean(n.healthy);
            const toneClass = healthy
                ? 'bg-emerald-100 text-emerald-800'
                : 'bg-amber-100 text-amber-800';
            const dotClass = healthy ? 'bg-emerald-500' : 'bg-amber-500';

            return '<div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-3 flex flex-col justify-between">' +
                '<div class="flex items-center justify-between border-b border-slate-100 pb-2">' +
                '<div class="flex items-center gap-2">' +
                '<span class="w-2.5 h-2.5 rounded-full ' + dotClass + '"></span>' +
                '<div>' +
                '<h4 class="text-xs font-bold text-slate-800">' + api.escapeHtml(n.name || n.id || 'Nodo') + '</h4>' +
                '<p class="text-[10px] font-mono text-slate-400">' + api.escapeHtml(n.id || '') + '</p>' +
                '</div>' +
                '</div>' +
                '<span class="px-2 py-0.5 text-[9px] font-mono font-bold rounded ' + toneClass + '">' + api.escapeHtml(n.badge || (healthy ? 'Online' : 'Offline')) + '</span>' +
                '</div>' +
                '<p class="text-xs text-slate-600 leading-relaxed">' + api.escapeHtml(n.detail || '--') + '</p>' +
                '</div>';
        }).join('');
    }

    async function refreshConnectivityState() {
        const api = window.AgroPulseAPI;

        try {
            const [health, red] = await Promise.all([
                api.request('/health'),
                api.request('/red/estado').catch(() => null)
            ]);

            const mqtt = (health && health.mqtt) || {};
            const db = (health && health.db) || {};

            document.getElementById('conn-service-name').textContent = (health && health.service) || 'AgroPulse Backend';
            document.getElementById('conn-uptime-summary').querySelector('span').textContent = formatUptime(health && health.uptime_s);

            const dbBadge = document.getElementById('conn-db-badge');
            dbBadge.textContent = db.ok ? 'Conectada' : 'Error';
            dbBadge.className = db.ok
                ? 'px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800'
                : 'px-2 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-800';

            document.getElementById('conn-db-latency').textContent = db.latencyMs != null ? String(db.latencyMs) : '--';
            document.getElementById('conn-schema-text').textContent = 'Esquema: ' + ((health && health.schema) || '--');

            document.getElementById('conn-mqtt-status').textContent = mqtt.conectado
                ? 'Conectado'
                : (mqtt.habilitado ? 'Habilitado (Desconectado)' : 'Deshabilitado');
            document.getElementById('conn-mqtt-topics').textContent =
                'Telemetría: ' + (mqtt.topicTelemetria || '--') + ' | Estado: ' + (mqtt.topicEstado || '--');

            document.getElementById('conn-esp32-state').textContent = 'ESP32: ' + (mqtt.esp32Estado || '--');
            document.getElementById('conn-mqtt-last').textContent = 'Último mensaje: ' + (mqtt.ultimoMensajeEn || '--');
            document.getElementById('conn-buffer-pending').textContent = mqtt.pendientesBuffer != null ? String(mqtt.pendientesBuffer) : '0';

            const errEl = document.getElementById('conn-mqtt-error');
            if (mqtt.ultimoError) {
                errEl.textContent = 'Último error MQTT: ' + mqtt.ultimoError;
                errEl.classList.remove('hidden');
            } else {
                errEl.classList.add('hidden');
            }

            if (red) {
                const gw = red.gateway || {};
                const nodes = Array.isArray(red.nodes) ? red.nodes : [];
                const healthyCount = nodes.filter((n) => n && n.healthy).length;

                document.getElementById('conn-nodes-summary').querySelector('span').textContent = healthyCount + ' / ' + nodes.length;
                document.getElementById('conn-sync-badge').textContent = red.synced ? 'Sincronizado' : 'Pendiente';
                document.getElementById('conn-gateway-info').textContent = (gw.ip || '--') + (gw.port ? ':' + gw.port : '');
                document.getElementById('conn-gateway-extra').textContent = 'MAC: ' + (gw.mac || '--') + ' • Latencia: ' + (gw.latencyMs != null ? gw.latencyMs + 'ms' : '--');
                document.getElementById('conn-cloud-sync').textContent = red.cloudSync ? String(red.cloudSync) : (red.synced ? 'Activo' : 'Inactivo');

                renderNodes(nodes);
            }
        } catch (err) {
            showNotification((err && err.message) || 'Error al consultar /health y /red/estado', 'error');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const api = window.AgroPulseAPI;
        const urlInput = document.getElementById('api-base-url');
        if (urlInput) {
            urlInput.value = api.getBaseUrl();
        }
        applyModeButtonsUI(api.getMode());
        executePingDiagnostic();
        refreshConnectivityState();
    });
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>

<?php
/**
 * ============================================================================
 * ARCHIVO: historico.php
 * PROPÓSITO: Módulo de Trazabilidad, Auditoría Agronómica y Exportación CSV.
 *            Consulta GET /api/v1/audit/logs con filtros por dispositivo real,
 *            severidad, rango de fechas y paginación.
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT
 * ============================================================================
 */

$pageTitle = 'Histórico de Registros y Auditoría';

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

        <!-- Contenido Específico de Auditoría e Históricos -->
        <main class="p-3 sm:p-6 space-y-4 sm:space-y-6">

            <!-- Franja Superior -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div>
                    <div class="flex items-center gap-2 text-xs font-mono font-bold text-emerald-700">
                        <span class="px-2 py-0.5 rounded bg-emerald-100 uppercase">AUDITORÍA AGRONÓMICA</span>
                        <span>BITÁCORA CENTRAL</span>
                    </div>
                    <h2 class="text-base font-bold text-slate-800 mt-1">Histórico de Registros y Auditoría</h2>
                    <p class="text-xs text-slate-500">Consulta cronológica de lecturas de telemetría, accionamientos manuales, reglas automáticas y alertas en Invernadero Albahaca 01.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" onclick="resetAuditFilters()" class="px-3 py-2 text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-lg shadow-xs flex items-center gap-1.5 transition-colors">
                        <i data-lucide="rotate-ccw" class="w-3.5 h-3.5 text-slate-400"></i>
                        <span>Limpiar Filtros</span>
                    </button>

                    <button type="button" onclick="exportCsvData()" class="px-3 py-2 text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg shadow-sm flex items-center gap-1.5 transition-colors">
                        <i data-lucide="download" class="w-3.5 h-3.5"></i>
                        <span>Exportar CSV</span>
                    </button>
                </div>
            </div>

            <!-- Fila: 4 Tarjetas de Métricas de Auditoría (KPIs Dinámicos) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">

                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold uppercase tracking-wider text-[10px] text-slate-500">Total Eventos</span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-mono font-semibold bg-slate-100 text-slate-700">Consulta</span>
                    </div>
                    <div class="my-3">
                        <span id="kpi-total-events" class="text-3xl font-extrabold text-slate-800 font-mono tracking-tight">--</span>
                    </div>
                    <div class="text-[11px] text-slate-500 font-mono border-t border-slate-100 pt-2">
                        Registros coincidentes en BD
                    </div>
                </div>

                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold uppercase tracking-wider text-[10px] text-slate-500">Eventos en Página</span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800">Muestra</span>
                    </div>
                    <div class="my-3">
                        <span id="kpi-page-events" class="text-3xl font-extrabold text-slate-800 font-mono tracking-tight">--</span>
                    </div>
                    <div class="text-[11px] text-slate-500 font-mono border-t border-slate-100 pt-2">
                        Filas cargadas actualmente
                    </div>
                </div>

                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold uppercase tracking-wider text-[10px] text-slate-500">Filtro Severidad</span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-800">Activo</span>
                    </div>
                    <div class="my-3">
                        <span id="kpi-severity" class="text-2xl font-extrabold text-amber-600 font-mono tracking-tight uppercase">all</span>
                    </div>
                    <div class="text-[11px] text-slate-500 font-mono border-t border-slate-100 pt-2">
                        Categoría seleccionada
                    </div>
                </div>

                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold uppercase tracking-wider text-[10px] text-slate-500">Dispositivo</span>
                        <span class="text-emerald-700 font-mono font-bold text-xs">Filter</span>
                    </div>
                    <div class="my-3">
                        <span id="kpi-device" class="text-lg font-extrabold text-emerald-700 font-mono tracking-tight truncate block">Todos</span>
                    </div>
                    <div class="text-[11px] text-slate-400 font-mono border-t border-slate-100 pt-2">
                        Origen de bitácora
                    </div>
                </div>

            </div>

            <!-- Fila: Criterios de Segmentación y Filtrado -->
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2">
                        <i data-lucide="filter" class="w-4 h-4 text-emerald-600"></i>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Criterios de Segmentación y Filtrado</h3>
                    </div>
                    <span id="audit-summary-label" class="text-xs font-mono text-slate-500">Consultando registros...</span>
                </div>

                <!-- Selectores de Filtrado Primario -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-[10px] font-mono font-bold uppercase text-slate-400 mb-1" for="filter-device">Dispositivo / Sensor / Actuador</label>
                        <select id="filter-device" onchange="applyFilters()" class="w-full py-2 px-3 text-xs font-mono border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 bg-slate-50">
                            <option value="">Todos los dispositivos</option>
                            <option value="SENS-ENV-01">SENS-ENV-01 (Temperatura Aire)</option>
                            <option value="SENS-HUM-01">SENS-HUM-01 (Humedad Aire)</option>
                            <option value="SENS-LUX-01">SENS-LUX-01 (Radiación Lux)</option>
                            <option value="SENS-SOIL-01">SENS-SOIL-01 (Humedad Suelo 1)</option>
                            <option value="SENS-SOIL-02">SENS-SOIL-02 (Humedad Suelo 2)</option>
                            <option value="SENS-SOIL-03">SENS-SOIL-03 (Humedad Suelo 3)</option>
                            <option value="SENS-TANK-01">SENS-TANK-01 (Nivel Tanque)</option>
                            <option value="SENS-DIST-01">SENS-DIST-01 (Distancia)</option>
                            <option value="bomba_riego">bomba_riego (Bomba de Riego)</option>
                            <option value="invernadero_albahaca_01">invernadero_albahaca_01 (Nodo Zona)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[10px] font-mono font-bold uppercase text-slate-400 mb-1" for="filter-from">Desde (Fecha)</label>
                        <input type="date" id="filter-from" onchange="applyFilters()" class="w-full py-2 px-3 text-xs font-mono border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 bg-slate-50">
                    </div>

                    <div>
                        <label class="block text-[10px] font-mono font-bold uppercase text-slate-400 mb-1" for="filter-to">Hasta (Fecha)</label>
                        <input type="date" id="filter-to" onchange="applyFilters()" class="w-full py-2 px-3 text-xs font-mono border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 bg-slate-50">
                    </div>
                </div>

                <!-- Pestañas de Severidad -->
                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100 text-xs">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="text-[10px] font-bold text-slate-400 uppercase font-mono mr-1">SEVERIDAD:</span>
                        <div class="flex flex-wrap items-center gap-1 bg-slate-100 p-1 rounded-lg font-semibold" id="severity-tabs">
                            <button type="button" data-sev="all" onclick="setSeverityTab('all', this)" class="px-3 py-1 rounded bg-white text-emerald-800 shadow-xs">Todos</button>
                            <button type="button" data-sev="telemetry" onclick="setSeverityTab('telemetry', this)" class="px-3 py-1 rounded text-slate-600 hover:text-slate-900">Telemetría</button>
                            <button type="button" data-sev="manual" onclick="setSeverityTab('manual', this)" class="px-3 py-1 rounded text-slate-600 hover:text-slate-900">Manual</button>
                            <button type="button" data-sev="auto" onclick="setSeverityTab('auto', this)" class="px-3 py-1 rounded text-slate-600 hover:text-slate-900">Regla Automática</button>
                            <button type="button" data-sev="alert" onclick="setSeverityTab('alert', this)" class="px-3 py-1 rounded text-slate-600 hover:text-slate-900">Alerta / Umbral</button>
                        </div>
                    </div>
                    <button type="button" onclick="applyFilters()" class="px-3 py-1.5 text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg">
                        Aplicar Filtros
                    </button>
                </div>
            </div>

            <!-- Sección: Registro Cronológico de Actividad -->
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800 flex items-center gap-2">
                            <i data-lucide="list" class="w-4 h-4 text-emerald-600"></i>
                            <span>Registro Cronológico de Actividad</span>
                        </h3>
                        <p class="text-xs text-slate-500">Eventos ordenados cronológicamente desde /api/v1/audit/logs.</p>
                    </div>

                    <div class="relative w-full sm:w-64">
                        <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-2.5"></i>
                        <input type="text" id="audit-search-input" oninput="filterAuditTable(this.value)" placeholder="Filtrar en vista actual..." class="w-full pl-8 pr-3 py-1.5 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 bg-slate-50">
                    </div>
                </div>

                <!-- Tabla de Trazabilidad -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse" id="audit-table">
                        <thead>
                            <tr class="border-b border-slate-200 text-slate-400 font-mono text-[10px] uppercase">
                                <th class="py-2.5 px-3">Marca de Tiempo</th>
                                <th class="py-2.5 px-3">Origen / Dispositivo</th>
                                <th class="py-2.5 px-3">Tipo de Evento</th>
                                <th class="py-2.5 px-3">Parámetro / Valor</th>
                                <th class="py-2.5 px-3">Disparador / Usuario</th>
                                <th class="py-2.5 px-3 text-right">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-mono text-[11px]" id="audit-tbody">
                            <tr>
                                <td colspan="6" class="py-6 text-center text-slate-500">Cargando registros de auditoría...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Paginación y Contador de Registros -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-3 border-t border-slate-100 text-xs">
                    <span id="audit-pagination-info" class="text-slate-500 font-mono text-[11px]">Página 1 • Mostrando 0 registros</span>

                    <div class="flex items-center gap-2 font-mono text-xs">
                        <button type="button" id="btn-prev-page" onclick="changeAuditPage(-1)" class="px-2.5 py-1 rounded border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 disabled:opacity-50">&lt; Anterior</button>
                        <span id="audit-page-label" class="px-2 py-1 rounded bg-emerald-700 text-white font-bold">1</span>
                        <button type="button" id="btn-next-page" onclick="changeAuditPage(1)" class="px-2.5 py-1 rounded border border-slate-200 bg-white hover:bg-slate-50 text-slate-600 disabled:opacity-50">Siguiente &gt;</button>
                    </div>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- Lógica de Auditoría conectada al Backend REST -->
<script>
    let currentSeverity = 'all';
    let currentPage = 1;
    const perPage = 50;
    let currentAuditRows = [];
    let currentTotalRows = 0;

    /**
     * Formatea un timestamp ISO a fecha y hora local legible (es-MX).
     *
     * @param {string} isoStr Fecha en formato ISO 8601.
     * @returns {string} Fecha y hora legible para la tabla.
     */
    function formatAuditTimestamp(isoStr) {
        if (!isoStr) return '--';
        const d = new Date(isoStr);
        if (Number.isNaN(d.getTime())) return String(isoStr);
        return d.toLocaleString('es-MX', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
        });
    }

    /**
     * Convierte una fecha de input[type=date] (YYYY-MM-DD) a límite ISO 8601 en
     * hora local. Para el límite superior ("Hasta") suma 1 día completo (exclusivo)
     * permitiendo consultar el mismo día en "Desde" y "Hasta".
     *
     * @param {string} dateStr Fecha YYYY-MM-DD.
     * @param {boolean} endExclusive Si es true, devuelve inicio del día siguiente.
     * @returns {string|null} Fecha ISO 8601 o null si está vacía o es inválida.
     */
    function dateInputToIso(dateStr, endExclusive) {
        if (!dateStr) return null;
        const d = new Date(dateStr + 'T00:00:00');
        if (Number.isNaN(d.getTime())) return null;
        if (endExclusive) d.setDate(d.getDate() + 1);
        return d.toISOString();
    }

    function renderAuditRows(rows) {
        const api = window.AgroPulseAPI;
        const tbody = document.getElementById('audit-tbody');
        if (!tbody) return;

        // Excluir eventos del sensor DS18B20 / SENS-TEMP-S01 de la tabla de bitácora.
        const visibleRows = (rows || []).filter((r) => {
            const txt = [r.device, r.parameter_value, r.state].map((v) => String(v || '').toUpperCase()).join(' ');
            return !txt.includes('SENS-TEMP-S01') && !txt.includes('DS18B20');
        });

        const searchQuery = (document.getElementById('audit-search-input').value || '').trim().toLowerCase();
        const filtered = searchQuery
            ? visibleRows.filter((r) => {
                const text = [r.timestamp, r.device, r.event_type, r.parameter_value, r.trigger, r.state]
                    .map((v) => String(v || '').toLowerCase())
                    .join(' ');
                return text.includes(searchQuery);
            })
            : visibleRows;

        if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="py-6 text-center text-slate-500">No se encontraron eventos para los filtros seleccionados.</td></tr>';
            return;
        }

        const evtMeta = {
            telemetry: { label: 'Telemetría', cls: 'bg-cyan-50 text-cyan-800' },
            manual: { label: 'Manual', cls: 'bg-indigo-50 text-indigo-800' },
            auto: { label: 'Regla Auto', cls: 'bg-emerald-50 text-emerald-800' },
            alert: { label: 'Alerta', cls: 'bg-amber-50 text-amber-800' }
        };

        tbody.innerHTML = filtered.map((row) => {
            const ts = api.escapeHtml(formatAuditTimestamp(row.timestamp));
            const dev = api.escapeHtml(row.device || '--');
            const lowerEvt = String(row.event_type || '').toLowerCase();
            const evtInfo = evtMeta[lowerEvt] || { label: row.event_type || '--', cls: 'bg-slate-100 text-slate-700' };
            const val = api.escapeHtml(row.parameter_value || '--');
            const trig = api.escapeHtml(row.trigger || '--');
            const state = api.escapeHtml(row.state || '--');

            const lowerState = String(row.state || '').toLowerCase();
            let badgeClass = 'bg-slate-100 text-slate-700';
            if (lowerState.includes('error') || lowerState.includes('crit') || lowerState.includes('peligro') || lowerState.includes('fall')) {
                badgeClass = 'bg-rose-100 text-rose-800';
            } else if (lowerState.includes('alerta') || lowerState.includes('riego') || lowerState.includes('sombra') || lowerState.includes('sol_directo') || lowerEvt.includes('alert')) {
                badgeClass = 'bg-amber-100 text-amber-800';
            } else if (lowerState.includes('ok') || lowerState.includes('optimo') || lowerState.includes('normal') || lowerState.includes('seguro') || lowerState.includes('adecuada') || lowerState.includes('confirmado') || lowerState.includes('activo')) {
                badgeClass = 'bg-emerald-100 text-emerald-800';
            }

            return '<tr class="hover:bg-slate-50 transition-colors">' +
                '<td class="py-3 px-3 font-bold text-slate-800 whitespace-nowrap">' + ts + '</td>' +
                '<td class="py-3 px-3 font-sans font-bold text-slate-800 whitespace-nowrap">' + dev + '</td>' +
                '<td class="py-3 px-3 whitespace-nowrap"><span class="px-2 py-0.5 rounded text-[10px] font-semibold ' + evtInfo.cls + '">' + api.escapeHtml(evtInfo.label) + '</span></td>' +
                '<td class="py-3 px-3 text-slate-700">' + val + '</td>' +
                '<td class="py-3 px-3 text-slate-600">' + trig + '</td>' +
                '<td class="py-3 px-3 text-right font-sans whitespace-nowrap"><span class="px-2 py-0.5 text-[10px] font-bold rounded ' + badgeClass + '">' + state + '</span></td>' +
                '</tr>';
        }).join('');
    }

    async function fetchAuditLogs() {
        const api = window.AgroPulseAPI;
        const tbody = document.getElementById('audit-tbody');
        const device = (document.getElementById('filter-device').value || '').trim();
        const fromRaw = (document.getElementById('filter-from').value || '').trim();
        const toRaw = (document.getElementById('filter-to').value || '').trim();

        document.getElementById('kpi-severity').textContent = currentSeverity;
        document.getElementById('kpi-device').textContent = device || 'Todos';

        if (fromRaw && toRaw && fromRaw > toRaw) {
            showNotification('La fecha "Desde" no puede ser posterior a "Hasta".', 'warning');
            return;
        }

        // Modo Demo: genera muestra local filtrable para pruebas sin backend.
        if (api.getMode() === 'demo') {
            const nowIso = new Date().toISOString();
            const demoRows = [
                { timestamp: nowIso, device: 'SENS-ENV-01', event_type: 'telemetry', parameter_value: 'Temperatura del aire: 24.2 °C', trigger: 'ESP32', state: 'OK' },
                { timestamp: nowIso, device: 'SENS-HUM-01', event_type: 'telemetry', parameter_value: 'Humedad relativa del aire: 62 %', trigger: 'ESP32', state: 'OK' },
                { timestamp: nowIso, device: 'SENS-LUX-01', event_type: 'telemetry', parameter_value: 'Iluminancia: 14500 lx', trigger: 'ESP32', state: 'ILUMINACION_ADECUADA' },
                { timestamp: nowIso, device: 'SENS-SOIL-01', event_type: 'telemetry', parameter_value: 'Humedad del sustrato (Zona 1): 58.2 %', trigger: 'ESP32', state: 'OPTIMO' },
                { timestamp: nowIso, device: 'SENS-SOIL-02', event_type: 'telemetry', parameter_value: 'Humedad del sustrato (Zona 2): 54.0 %', trigger: 'ESP32', state: 'OPTIMO' },
                { timestamp: nowIso, device: 'SENS-SOIL-03', event_type: 'telemetry', parameter_value: 'Humedad del sustrato (Zona 3): 61.5 %', trigger: 'ESP32', state: 'OPTIMO' },
                { timestamp: nowIso, device: 'SENS-TANK-01', event_type: 'telemetry', parameter_value: 'Nivel de llenado del tanque (Tanque principal): 78 %', trigger: 'ESP32', state: 'NIVEL_SEGURO' },
                { timestamp: nowIso, device: 'SENS-DIST-01', event_type: 'telemetry', parameter_value: 'Distancia sensor–superficie agua (Tanque principal): 12.7 cm', trigger: 'ESP32', state: 'NIVEL_SEGURO' },
                { timestamp: nowIso, device: 'bomba_riego', event_type: 'manual', parameter_value: 'ENCENDER por 300 s · Comando desde la web', trigger: 'Operador', state: 'CONFIRMADO' }
            ].filter((r) => (!device || r.device === device) && (currentSeverity === 'all' || r.event_type === currentSeverity));

            currentAuditRows = demoRows;
            currentTotalRows = demoRows.length;
            document.getElementById('kpi-total-events').textContent = String(currentTotalRows);
            document.getElementById('kpi-page-events').textContent = String(currentAuditRows.length);
            document.getElementById('audit-summary-label').textContent = 'Modo Demo • ' + currentAuditRows.length + ' registros';
            document.getElementById('audit-pagination-info').textContent = 'Página 1 de 1 • ' + perPage + ' por página';
            document.getElementById('audit-page-label').textContent = '1';
            document.getElementById('btn-prev-page').disabled = true;
            document.getElementById('btn-next-page').disabled = true;
            renderAuditRows(currentAuditRows);
            return;
        }

        // Enviar únicamente los filtros activos (evita from="" -> 400 ISO 8601).
        const params = new URLSearchParams({
            severity: currentSeverity || 'all',
            page: String(currentPage),
            per_page: String(perPage)
        });
        if (device) params.set('device_id', device);
        const fromIso = dateInputToIso(fromRaw, false);
        const toIso = dateInputToIso(toRaw, true);
        if (fromIso) params.set('from', fromIso);
        if (toIso) params.set('to', toIso);

        try {
            const res = await api.request('/api/v1/audit/logs?' + params.toString());
            currentAuditRows = res && Array.isArray(res.data) ? res.data : [];
            currentTotalRows = res && typeof res.total === 'number' ? res.total : currentAuditRows.length;
            const pageNum = res && res.page ? Number(res.page) : currentPage;
            const totalPages = Math.max(1, Math.ceil(currentTotalRows / perPage));

            document.getElementById('kpi-total-events').textContent = String(currentTotalRows);
            document.getElementById('kpi-page-events').textContent = String(currentAuditRows.length);
            document.getElementById('audit-summary-label').textContent =
                'Mostrando ' + currentAuditRows.length + ' de ' + currentTotalRows + ' registros';
            document.getElementById('audit-pagination-info').textContent =
                'Página ' + pageNum + ' de ' + totalPages + ' • ' + perPage + ' por página';
            document.getElementById('audit-page-label').textContent = String(pageNum);

            document.getElementById('btn-prev-page').disabled = pageNum <= 1;
            document.getElementById('btn-next-page').disabled = pageNum >= totalPages;

            renderAuditRows(currentAuditRows);
        } catch (err) {
            currentAuditRows = [];
            currentTotalRows = 0;
            document.getElementById('kpi-total-events').textContent = '0';
            document.getElementById('kpi-page-events').textContent = '0';
            document.getElementById('audit-summary-label').textContent = 'Error en consulta';
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="6" class="py-6 text-center text-rose-600">' + api.escapeHtml((err && err.message) || 'Error al consultar /api/v1/audit/logs') + '</td></tr>';
            }
        }
    }

    function applyFilters() {
        currentPage = 1;
        fetchAuditLogs();
    }

    function setSeverityTab(severity, btnElement) {
        currentSeverity = severity || 'all';
        const buttons = document.querySelectorAll('#severity-tabs button');
        buttons.forEach((b) => {
            b.className = 'px-3 py-1 rounded text-slate-600 hover:text-slate-900';
        });
        if (btnElement) {
            btnElement.className = 'px-3 py-1 rounded bg-white text-emerald-800 shadow-xs';
        }
        currentPage = 1;
        fetchAuditLogs();
    }

    function filterAuditTable(_query) {
        renderAuditRows(currentAuditRows);
    }

    function resetAuditFilters() {
        document.getElementById('filter-device').value = '';
        document.getElementById('filter-from').value = '';
        document.getElementById('filter-to').value = '';
        document.getElementById('audit-search-input').value = '';
        currentSeverity = 'all';
        currentPage = 1;

        const allBtn = document.querySelector('#severity-tabs button[data-sev="all"]');
        const buttons = document.querySelectorAll('#severity-tabs button');
        buttons.forEach((b) => {
            b.className = 'px-3 py-1 rounded text-slate-600 hover:text-slate-900';
        });
        if (allBtn) allBtn.className = 'px-3 py-1 rounded bg-white text-emerald-800 shadow-xs';

        fetchAuditLogs();
        showNotification('Filtros reiniciados', 'info');
    }

    function changeAuditPage(delta) {
        const next = currentPage + delta;
        if (next < 1) return;
        currentPage = next;
        fetchAuditLogs();
    }

    function csvEscape(value) {
        const str = value === null || value === undefined ? '' : String(value);
        if (/[",\n\r]/.test(str)) {
            return '"' + str.replace(/"/g, '""') + '"';
        }
        return str;
    }

    function exportCsvData() {
        if (!currentAuditRows || currentAuditRows.length === 0) {
            showNotification('No hay filas cargadas para exportar', 'warning');
            return;
        }

        const header = ['timestamp', 'device', 'event_type', 'parameter_value', 'trigger', 'state'];
        const lines = [header.join(',')];
        currentAuditRows.forEach((r) => {
            lines.push([
                csvEscape(r.timestamp),
                csvEscape(r.device),
                csvEscape(r.event_type),
                csvEscape(r.parameter_value),
                csvEscape(r.trigger),
                csvEscape(r.state)
            ].join(','));
        });

        const blob = new Blob([lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'Auditoria_AgroPulse_' + new Date().toISOString().slice(0, 10) + '.csv';
        a.click();
        URL.revokeObjectURL(url);
        showNotification('CSV exportado con ' + currentAuditRows.length + ' registros reales', 'success');
    }

    document.addEventListener('DOMContentLoaded', () => {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('filtro') === 'alertas') {
            const alertBtn = document.querySelector('#severity-tabs button[data-sev="alert"]');
            setSeverityTab('alert', alertBtn);
        } else {
            fetchAuditLogs();
        }
    });
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>

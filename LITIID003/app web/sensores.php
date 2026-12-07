<?php
/**
 * ============================================================================
 * ARCHIVO: sensores.php
 * PROPÓSITO: Módulo de Gestión de Sensores, Calibración Analógica y Umbrales.
 *            Carga inventario real desde GET /dispositivos, guarda propuestas de
 *            calibración en BD mediante PUT /api/v1/sensors/calibration y
 *            permite editar umbrales con PUT /umbrales/:sensorId.
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT
 * ============================================================================
 */

$pageTitle = 'Gestión de Sensores y Umbrales de Cultivo';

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

        <!-- Contenido Específico del Módulo de Sensores -->
        <main class="p-3 sm:p-6 space-y-4 sm:space-y-6">

            <!-- Franja Superior de Perfil Agronómico y Acciones -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div>
                    <div class="flex items-center gap-2 text-xs font-mono font-bold text-emerald-700">
                        <span class="px-2 py-0.5 rounded bg-emerald-100 uppercase">INVENTARIO DE SENSORES</span>
                        <span>INVERNADERO ALBAHACA 01</span>
                    </div>
                    <h2 class="text-base font-bold text-slate-800 mt-1">Gestión de Sensores y Umbrales de Cultivo</h2>
                    <p class="text-xs text-slate-500">Supervisión de sensores físicos, edición de umbrales y propuesta de calibración capacitiva en base de datos.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" onclick="loadSensorsInventory()" class="px-3 py-2 text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-lg shadow-xs flex items-center gap-1.5 transition-colors">
                        <i data-lucide="rotate-cw" class="w-3.5 h-3.5 text-slate-500"></i>
                        <span>Refrescar</span>
                    </button>

                    <button type="button" onclick="exportCalibrationConfig()" class="px-3 py-2 text-xs font-semibold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg shadow-sm flex items-center gap-1.5 transition-colors">
                        <i data-lucide="download" class="w-3.5 h-3.5"></i>
                        <span>Exportar Calibración</span>
                    </button>
                </div>
            </div>

            <!-- Fila: Inventario de Sondas (2/3) + Panel de Calibración (1/3) -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                <!-- Tabla: Inventario de Sensores Activos (2/3 de ancho) -->
                <div class="lg:col-span-2 bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800 flex items-center gap-2">
                                <i data-lucide="activity" class="w-4 h-4 text-emerald-600"></i>
                                <span>Inventario de Dispositivos (GET /dispositivos)</span>
                            </h3>
                        </div>
                        <div class="flex items-center gap-2 text-[11px] font-mono">
                            <span id="sensors-connected-badge" class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">-- Conectados</span>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="border-b border-slate-200 text-slate-400 font-mono text-[10px] uppercase">
                                    <th class="py-2.5 px-3">Código y Sensor</th>
                                    <th class="py-2.5 px-3">Hardware / Ubicación</th>
                                    <th class="py-2.5 px-3">Estado</th>
                                    <th class="py-2.5 px-3">Lectura Actual</th>
                                    <th class="py-2.5 px-3">Último Reporte</th>
                                    <th class="py-2.5 px-3 text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody id="sensors-tbody" class="divide-y divide-slate-100 font-mono text-[11px]">
                                <tr>
                                    <td colspan="6" class="py-6 text-center text-slate-500">Cargando inventario de sensores...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tarjeta: Calibración Capacitiva de Suelo (1/3 de ancho) -->
                <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">Calibración Sonda Suelo</h3>
                            <p id="active-cal-name" class="text-[11px] text-slate-500 font-mono">SENS-SOIL-01</p>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-amber-100 text-amber-800">
                            Propuesta BD
                        </span>
                    </div>

                    <!-- Selector de Código Real -->
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1" for="cal-sensor-select">Código de Sensor *</label>
                        <select id="cal-sensor-select" onchange="onCalibrationSensorChange(this.value)" class="w-full py-2 px-3 text-xs font-mono border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500">
                            <option value="SENS-SOIL-01">SENS-SOIL-01</option>
                            <option value="SENS-SOIL-02">SENS-SOIL-02</option>
                            <option value="SENS-SOIL-03">SENS-SOIL-03</option>
                        </select>
                    </div>

                    <!-- Lectura Convertida Actual -->
                    <div>
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Lectura convertida estimada:</span>
                        <div class="my-1">
                            <span id="cal-converted-display" class="text-3xl font-extrabold text-emerald-800 font-mono">51.6 %</span>
                        </div>
                    </div>

                    <!-- Lectura Cruda ADC (0 - 4095) -->
                    <div class="space-y-1.5 p-3 bg-slate-50 rounded-lg border border-slate-200">
                        <div class="flex justify-between text-xs font-mono">
                            <span class="text-slate-500 text-[10px] uppercase font-bold">PRUEBA ADC RAW (12-BIT):</span>
                            <span id="cal-raw-display" class="text-slate-800 font-extrabold">2340 / 4095</span>
                        </div>
                        <input type="range" id="cal-adc-slider" min="0" max="4095" value="2340" oninput="updateCalibrationOutput(this.value)" class="w-full accent-emerald-600 cursor-pointer">
                        <div class="flex justify-between text-[9px] font-mono text-slate-400">
                            <span>0 (0V)</span>
                            <span>4095 (3.3V)</span>
                        </div>
                    </div>

                    <!-- Puntos de Calibración -->
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1" for="cal-raw-dry">Punto Seco (raw)</label>
                            <input type="number" id="cal-raw-dry" value="3140" min="0" max="4095" onchange="updateCalibrationOutput(document.getElementById('cal-adc-slider').value)" class="w-full py-1.5 px-2 text-xs font-mono border border-slate-300 rounded">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1" for="cal-raw-wet">Punto Húmedo (raw)</label>
                            <input type="number" id="cal-raw-wet" value="1280" min="0" max="4095" onchange="updateCalibrationOutput(document.getElementById('cal-adc-slider').value)" class="w-full py-1.5 px-2 text-xs font-mono border border-slate-300 rounded">
                        </div>
                    </div>

                    <!-- Offset Lineal Manual -->
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1" for="cal-offset-input">Offset Lineal Manual</label>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="adjustOffset(-0.5)" class="w-8 h-8 rounded bg-slate-100 hover:bg-slate-200 font-bold text-slate-700 flex items-center justify-center">-</button>
                            <input type="number" step="0.1" id="cal-offset-input" value="0.0" onchange="updateCalibrationOutput(document.getElementById('cal-adc-slider').value)" class="flex-1 py-1 px-3 text-xs text-center font-mono font-bold border border-slate-300 rounded focus:ring-2 focus:ring-emerald-500">
                            <button type="button" onclick="adjustOffset(0.5)" class="w-8 h-8 rounded bg-slate-100 hover:bg-slate-200 font-bold text-slate-700 flex items-center justify-center">+</button>
                        </div>
                    </div>

                    <!-- Ecuación y Botón Guardar -->
                    <div class="pt-2 border-t border-slate-100 space-y-2">
                        <div id="cal-equation-display" class="p-2 bg-slate-900 text-emerald-400 rounded font-mono text-[10px] text-center">
                            Curva: y = -0.0538x + 168.8 (offset 0.0)
                        </div>
                        <button id="save-cal-btn" type="button" onclick="saveCalibrationCurve()" class="w-full py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold rounded-lg shadow-sm flex items-center justify-center gap-1.5 transition-colors">
                            <i data-lucide="save" class="w-3.5 h-3.5"></i>
                            <span>Guardar Propuesta en BD</span>
                        </button>
                        <p class="text-[10px] text-amber-700 text-center font-medium">
                            Nota: Los parámetros se guardan como propuesta de calibración en la base de datos (no escriben directamente en EEPROM del ESP32).
                        </p>
                    </div>
                </div>

            </div>

            <!-- Sección: Cards Dinámicos de Umbrales por Sensor -->
            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800 flex items-center gap-2">
                            <i data-lucide="sliders-horizontal" class="w-4 h-4 text-emerald-600"></i>
                            <span>Umbrales por Dispositivo (PUT /umbrales/:sensorId)</span>
                        </h3>
                        <p class="text-xs text-slate-500">Haz clic en "Editar Umbral" en cualquier sensor para ajustar los límites mínimo y máximo.</p>
                    </div>
                </div>

                <div id="thresholds-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="bg-white p-4 rounded-xl border border-slate-200 text-xs text-slate-500">Cargando sensores...</div>
                </div>
            </div>

        </main>
    </div>
</div>

<!-- Modal: Editar Umbrales (PUT /umbrales/:sensorId) -->
<div id="threshold-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 class="text-sm font-bold text-slate-800">Editar Umbral de Sensor</h3>
                <p id="threshold-modal-subtitle" class="text-[11px] font-mono text-emerald-700">--</p>
            </div>
            <button type="button" onclick="closeThresholdModal()" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="threshold-form" class="space-y-3 text-xs">
            <input type="hidden" id="threshold-sensor-id">
            <div id="threshold-modal-error" class="hidden p-2.5 rounded bg-rose-50 border border-rose-200 text-rose-700"></div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="threshold-min">Mínimo *</label>
                    <input type="number" step="0.1" id="threshold-min" required class="w-full py-2 px-3 border border-slate-300 rounded-lg font-mono focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="threshold-max">Máximo *</label>
                    <input type="number" step="0.1" id="threshold-max" required class="w-full py-2 px-3 border border-slate-300 rounded-lg font-mono focus:ring-2 focus:ring-emerald-500">
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button type="button" onclick="closeThresholdModal()" class="px-3 py-2 font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg">Cancelar</button>
                <button id="threshold-submit-btn" type="submit" class="px-4 py-2 font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg">Guardar Umbral</button>
            </div>
        </form>
    </div>
</div>

<!-- Lógica de Sensores conectada al Backend REST -->
<script>
    let devicesInventory = [];

    function onCalibrationSensorChange(sensorCode) {
        const label = document.getElementById('active-cal-name');
        if (label) label.textContent = sensorCode;
    }

    function selectSensorForCalibration(sensorCode) {
        const select = document.getElementById('cal-sensor-select');
        if (select) {
            const exists = Array.from(select.options).some((o) => o.value === sensorCode);
            if (!exists) {
                const opt = document.createElement('option');
                opt.value = sensorCode;
                opt.textContent = sensorCode;
                select.appendChild(opt);
            }
            select.value = sensorCode;
        }
        onCalibrationSensorChange(sensorCode);
        showNotification('Sensor ' + sensorCode + ' seleccionado para propuesta de calibración', 'info');
    }

    function adjustOffset(delta) {
        const offsetInput = document.getElementById('cal-offset-input');
        const current = parseFloat(offsetInput.value) || 0;
        offsetInput.value = (current + delta).toFixed(1);
        updateCalibrationOutput(document.getElementById('cal-adc-slider').value);
    }

    async function saveCalibrationCurve() {
        const api = window.AgroPulseAPI;
        const sensorCode = document.getElementById('cal-sensor-select').value;
        const rawDry = parseInt(document.getElementById('cal-raw-dry').value, 10);
        const rawWet = parseInt(document.getElementById('cal-raw-wet').value, 10);
        const offset = parseFloat(document.getElementById('cal-offset-input').value) || 0;
        const btn = document.getElementById('save-cal-btn');

        if (Number.isNaN(rawDry) || Number.isNaN(rawWet)) {
            showNotification('Ingresa valores numéricos válidos para punto seco y húmedo', 'error');
            return;
        }

        if (btn) btn.disabled = true;
        try {
            await api.request('/api/v1/sensors/calibration', {
                method: 'PUT',
                body: {
                    sensor_code: sensorCode,
                    raw_dry_point: rawDry,
                    raw_wet_point: rawWet,
                    offset_linear: offset
                }
            });
            showNotification('Propuesta de calibración guardada en BD para ' + sensorCode, 'success');
        } catch (err) {
            showNotification((err && err.message) || 'Error al guardar calibración', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function openThresholdModal(sensorId, sensorName) {
        const modal = document.getElementById('threshold-modal');
        const idInput = document.getElementById('threshold-sensor-id');
        const sub = document.getElementById('threshold-modal-subtitle');
        const errBox = document.getElementById('threshold-modal-error');
        if (errBox) errBox.classList.add('hidden');
        if (idInput) idInput.value = sensorId;
        if (sub) sub.textContent = sensorId + (sensorName ? ' — ' + sensorName : '');
        if (modal) modal.classList.remove('hidden');
    }

    function closeThresholdModal() {
        const modal = document.getElementById('threshold-modal');
        if (modal) modal.classList.add('hidden');
    }

    function renderSensors(list) {
        const api = window.AgroPulseAPI;
        const tbody = document.getElementById('sensors-tbody');
        const grid = document.getElementById('thresholds-grid');
        const badge = document.getElementById('sensors-connected-badge');

        const onlineCount = list.filter((d) => d && d.online).length;
        if (badge) {
            badge.textContent = onlineCount + ' / ' + list.length + ' En línea';
        }

        if (!list.length) {
            if (tbody) tbody.innerHTML = '<tr><td colspan="6" class="py-6 text-center text-slate-500">No se encontraron dispositivos en /dispositivos.</td></tr>';
            if (grid) grid.innerHTML = '<div class="bg-white p-4 rounded-xl border border-slate-200 text-xs text-slate-500">Sin dispositivos disponibles.</div>';
            return;
        }

        if (tbody) {
            tbody.innerHTML = list.map((d) => {
                const id = String(d.id || '');
                const escId = api.escapeHtml(id);
                const escName = api.escapeHtml(d.name || id);
                const escLoc = api.escapeHtml(d.location || '--');
                const hwText = d.hardware && d.hardware.text ? api.escapeHtml(d.hardware.text) : '--';
                const statusLabel = api.escapeHtml(d.statusLabel || (d.online ? 'En línea' : 'Sin señal'));
                const statusTone = d.online
                    ? 'bg-emerald-100 text-emerald-800'
                    : 'bg-slate-100 text-slate-600';

                const valStr = (d.value !== null && d.value !== undefined && d.value !== '')
                    ? api.escapeHtml(String(d.value)) + (d.unit ? ' ' + api.escapeHtml(d.unit) : '')
                    : '--';
                const lastSeen = api.escapeHtml(d.lastSeen || '--');
                const isSoil = id.startsWith('SENS-SOIL-');

                const calBtn = isSoil
                    ? '<button type="button" data-cal-id="' + escId + '" onclick="selectSensorForCalibration(this.dataset.calId)" class="px-2 py-1 text-[10px] font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded transition-colors">Calibrar</button>'
                    : '';

                return '<tr class="hover:bg-slate-50 transition-colors">' +
                    '<td class="py-3 px-3 font-sans">' +
                    '<div class="font-bold text-slate-800">' + escName + '</div>' +
                    '<span class="text-[10px] text-emerald-700 font-mono font-semibold">' + escId + '</span>' +
                    '</td>' +
                    '<td class="py-3 px-3 text-slate-600 font-sans">' +
                    '<div class="text-slate-700">' + hwText + '</div>' +
                    '<span class="text-[10px] text-slate-400">' + escLoc + '</span>' +
                    '</td>' +
                    '<td class="py-3 px-3"><span class="px-2 py-0.5 rounded text-[10px] font-semibold ' + statusTone + '">' + statusLabel + '</span></td>' +
                    '<td class="py-3 px-3 font-bold text-slate-800 text-xs">' + valStr + '</td>' +
                    '<td class="py-3 px-3 text-slate-500 text-[10px]">' + lastSeen + '</td>' +
                    '<td class="py-3 px-3 text-right font-sans space-x-1">' +
                    calBtn +
                    '<button type="button" data-sensor-id="' + escId + '" data-sensor-name="' + escName + '" onclick="openThresholdModal(this.dataset.sensorId, this.dataset.sensorName)" class="px-2 py-1 text-[10px] font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded transition-colors">Umbral</button>' +
                    '</td>' +
                    '</tr>';
            }).join('');
        }

        if (grid) {
            grid.innerHTML = list.map((d) => {
                const id = String(d.id || '');
                const escId = api.escapeHtml(id);
                const escName = api.escapeHtml(d.name || id);
                const valStr = (d.value !== null && d.value !== undefined && d.value !== '')
                    ? api.escapeHtml(String(d.value)) + (d.unit ? ' ' + api.escapeHtml(d.unit) : '')
                    : '--';
                const alertMsg = d.alertMessage ? api.escapeHtml(d.alertMessage) : 'Sin desviaciones activas';
                const trendLabel = d.trendLabel ? api.escapeHtml(d.trendLabel) : '--';

                return '<div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs space-y-3 flex flex-col justify-between">' +
                    '<div>' +
                    '<div class="flex items-center justify-between gap-2">' +
                    '<span class="text-xs font-bold text-slate-800">' + escName + '</span>' +
                    '<span class="text-xs font-mono font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">' + valStr + '</span>' +
                    '</div>' +
                    '<p class="text-[10px] font-mono text-slate-400 mt-0.5">' + escId + ' • ' + api.escapeHtml(d.readingLabel || 'Lectura') + '</p>' +
                    '<p class="text-[11px] text-slate-600 mt-2">' + alertMsg + '</p>' +
                    '</div>' +
                    '<div class="pt-2 border-t border-slate-100 flex items-center justify-between text-[10px]">' +
                    '<span class="font-mono text-slate-500">' + trendLabel + '</span>' +
                    '<button type="button" data-sensor-id="' + escId + '" data-sensor-name="' + escName + '" onclick="openThresholdModal(this.dataset.sensorId, this.dataset.sensorName)" class="px-2.5 py-1 font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded">Editar Umbral</button>' +
                    '</div>' +
                    '</div>';
            }).join('');
        }
    }

    /**
     * Carga el inventario de sensores desde GET /dispositivos y excluye de la
     * vista frontend el sensor de temperatura del suelo (SENS-TEMP-S01),
     * manteniendo intactos los sensores de humedad del suelo (SENS-SOIL-*).
     *
     * @returns {Promise<void>}
     */
    async function loadSensorsInventory() {
        const api = window.AgroPulseAPI;
        const tbody = document.getElementById('sensors-tbody');
        // Códigos excluidos explícitamente de la presentación en frontend.
        const HIDDEN_SENSOR_IDS = new Set(['SENS-TEMP-S01']);
        try {
            const data = await api.request('/dispositivos');
            // Filtrar el sensor de temperatura del suelo sin alterar el backend.
            devicesInventory = Array.isArray(data)
                ? data.filter((d) => d && !HIDDEN_SENSOR_IDS.has(String(d.id || '')))
                : [];
            renderSensors(devicesInventory);
        } catch (err) {
            if (tbody) {
                tbody.innerHTML = '<tr><td colspan="6" class="py-6 text-center text-rose-600">' + api.escapeHtml((err && err.message) || 'Error al cargar /dispositivos') + '</td></tr>';
            }
        }
    }

    function exportCalibrationConfig() {
        const data = {
            zone: 'Invernadero Albahaca 01',
            calibration_proposal: {
                sensor_code: document.getElementById('cal-sensor-select').value,
                raw_dry_point: parseInt(document.getElementById('cal-raw-dry').value, 10) || 3140,
                raw_wet_point: parseInt(document.getElementById('cal-raw-wet').value, 10) || 1280,
                offset_linear: parseFloat(document.getElementById('cal-offset-input').value) || 0
            },
            devices: devicesInventory,
            timestamp: new Date().toISOString()
        };
        const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'Calibracion_Sensores_AgroPulse.json';
        a.click();
        URL.revokeObjectURL(url);
        showNotification('Configuración exportada en JSON', 'success');
    }

    document.addEventListener('DOMContentLoaded', () => {
        updateCalibrationOutput(document.getElementById('cal-adc-slider').value);
        loadSensorsInventory();

        const thresholdForm = document.getElementById('threshold-form');
        if (thresholdForm) {
            thresholdForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                const sensorId = document.getElementById('threshold-sensor-id').value;
                const minVal = parseFloat(document.getElementById('threshold-min').value);
                const maxVal = parseFloat(document.getElementById('threshold-max').value);
                const errBox = document.getElementById('threshold-modal-error');
                const submitBtn = document.getElementById('threshold-submit-btn');

                if (Number.isNaN(minVal) || Number.isNaN(maxVal) || minVal >= maxVal) {
                    if (errBox) {
                        errBox.textContent = 'Verifica que mínimo y máximo sean números válidos y mínimo < máximo.';
                        errBox.classList.remove('hidden');
                    }
                    return;
                }

                submitBtn.disabled = true;
                try {
                    await window.AgroPulseAPI.request('/umbrales/' + encodeURIComponent(sensorId), {
                        method: 'PUT',
                        body: { min: minVal, max: maxVal }
                    });
                    closeThresholdModal();
                    thresholdForm.reset();
                    showNotification('Umbrales actualizados para ' + sensorId, 'success');
                    await loadSensorsInventory();
                } catch (err) {
                    const msg = (err && err.message) || 'Error al actualizar umbral';
                    if (errBox) {
                        errBox.textContent = msg;
                        errBox.classList.remove('hidden');
                    }
                    showNotification(msg, 'error');
                } finally {
                    submitBtn.disabled = false;
                }
            });
        }
    });
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>

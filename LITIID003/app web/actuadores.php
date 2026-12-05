<?php
/**
 * ============================================================================
 * ARCHIVO: actuadores.php
 * PROPÓSITO: Tablero de Mando Físico de Actuadores, Riego y Reglas Automáticas.
 *            Conecta la bomba de riego (bomba_riego), el paro general y el
 *            motor de reglas con el backend REST de AgroPulse.
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT
 * ============================================================================
 */

$pageTitle = 'Control de Actuadores y Automatización de Clima';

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

        <!-- Contenido Específico de Actuadores -->
        <main class="p-6 space-y-6">

            <!-- Franja Superior de Estado y Paro de Emergencia -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div>
                    <div class="flex items-center gap-2 text-xs font-mono font-bold text-emerald-700">
                        <span class="px-2 py-0.5 rounded bg-emerald-100 uppercase">ACTUADORES • INVERNADERO 01</span>
                        <span id="actuators-linked-summary">Vinculados: --</span>
                    </div>
                    <h2 class="text-base font-bold text-slate-800 mt-1">Control de Actuadores y Automatización</h2>
                    <p id="actuators-insight-text" class="text-xs text-slate-500">Control manual directo, temporizadores y reglas automáticas sincronizadas con backend.</p>
                </div>

                <!-- Botonera de Refresco y Paro General -->
                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center gap-2 bg-slate-50 border border-slate-200 px-3 py-1.5 rounded-lg text-xs font-mono">
                        <span class="text-slate-500">Potencia Total:</span>
                        <strong id="actuators-total-power" class="text-slate-800">--</strong>
                    </div>

                    <button type="button" onclick="loadActuatorsAndRules()" class="px-3 py-2 text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-lg shadow-xs flex items-center gap-1.5 transition-colors">
                        <i data-lucide="rotate-cw" class="w-3.5 h-3.5 text-slate-500"></i>
                        <span>Actualizar</span>
                    </button>

                    <button type="button" onclick="triggerEmergencyStop()" class="px-3.5 py-2 text-xs font-extrabold bg-rose-600 hover:bg-rose-700 text-white rounded-lg shadow-md hover:shadow-lg flex items-center gap-1.5 transition-all">
                        <i data-lucide="alert-octagon" class="w-4 h-4"></i>
                        <span>* Paro General</span>
                    </button>
                </div>
            </div>

            <!-- Fila: 4 Tarjetas de Actuadores -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">

                <!-- ACTUADOR 1: BOMBA DE RIEGO (bomba_riego) - HARDWARE REAL -->
                <div class="bg-white p-5 rounded-xl border-2 border-emerald-200 shadow-xs space-y-4 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                            <div class="flex items-center gap-2">
                                <i data-lucide="droplet" class="w-4 h-4 text-emerald-600"></i>
                                <div>
                                    <span class="text-[9px] font-mono text-slate-400 uppercase font-bold block">ACTUADOR: bomba_riego</span>
                                    <h3 id="pump-name-label" class="text-xs font-bold text-slate-800">Bomba de Riego</h3>
                                </div>
                            </div>
                            <span id="valve-status-badge" class="px-2 py-0.5 text-[9px] font-mono font-bold bg-slate-100 text-slate-600 rounded">
                                --
                            </span>
                        </div>

                        <div class="py-2 grid grid-cols-2 gap-2 text-xs font-mono">
                            <div>
                                <span class="text-slate-400 text-[10px] block">Estado</span>
                                <span id="valve-flow-display" class="font-extrabold text-slate-800">--</span>
                            </div>
                            <div>
                                <span class="text-slate-400 text-[10px] block">Restante</span>
                                <span id="valve-remaining-display" class="font-extrabold text-slate-800">--</span>
                            </div>
                        </div>

                        <div class="p-2.5 bg-emerald-50/60 rounded-lg border border-emerald-100 text-[11px] text-emerald-800 leading-snug">
                            <i data-lucide="git-commit" class="w-3 h-3 inline mr-1 text-emerald-600"></i>
                            <span id="pump-rule-text">Regla vinculada: --</span>
                        </div>
                    </div>

                    <div class="space-y-3 pt-2 border-t border-slate-100">
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block mb-1">DURACIÓN MANUAL</span>
                            <div class="grid grid-cols-4 gap-1 text-xs font-semibold" id="water-duration-buttons">
                                <button type="button" onclick="selectWaterDuration(1, this)" class="py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700">1m</button>
                                <button type="button" onclick="selectWaterDuration(5, this)" class="py-1 rounded bg-emerald-700 text-white shadow-xs">5m</button>
                                <button type="button" onclick="selectWaterDuration(15, this)" class="py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700">15m</button>
                                <button type="button" onclick="selectWaterDuration('custom', this)" class="py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700">Custom</button>
                            </div>
                        </div>

                        <button id="valve-main-btn" type="button" onclick="toggleMainWaterValve()" class="w-full py-2 bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-xs rounded-lg shadow-sm flex items-center justify-center gap-1.5 transition-colors">
                            <i data-lucide="play" class="w-3.5 h-3.5"></i>
                            <span>Iniciar Riego Manual</span>
                        </button>

                        <div class="flex items-center justify-between text-[10px] text-slate-400 font-mono">
                            <span>Código: bomba_riego</span>
                            <span class="text-emerald-700 font-semibold">Hardware Activo</span>
                        </div>
                    </div>
                </div>

                <!-- ACTUADOR 2: ILUMINACIÓN LED DIMMER (Sin hardware físico) -->
                <div class="bg-slate-50/80 p-5 rounded-xl border border-dashed border-slate-300 shadow-xs space-y-4 flex flex-col justify-between opacity-75">
                    <div>
                        <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                            <div class="flex items-center gap-2">
                                <i data-lucide="sun" class="w-4 h-4 text-slate-400"></i>
                                <div>
                                    <span class="text-[9px] font-mono text-slate-400 uppercase font-bold block">CANAL PWM-03</span>
                                    <h3 class="text-xs font-bold text-slate-700">Iluminación LED</h3>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 text-[9px] font-mono font-bold bg-slate-200 text-slate-600 rounded">
                                No instalado en hardware
                            </span>
                        </div>

                        <div class="py-2 space-y-1">
                            <div class="flex items-center justify-between text-xs font-mono">
                                <span class="text-slate-500 text-[10px] uppercase font-bold">Atenuación / Dimmer</span>
                                <span class="font-extrabold text-slate-500">--</span>
                            </div>
                            <input type="range" min="0" max="100" value="0" disabled class="w-full accent-slate-400 cursor-not-allowed">
                        </div>

                        <div class="p-2.5 bg-white rounded-lg border border-slate-200 text-[11px] text-slate-500 leading-snug">
                            Módulo de maqueta sin actuador físico conectado en el invernadero actual.
                        </div>
                    </div>

                    <div class="pt-2 border-t border-slate-200 flex items-center justify-between text-xs">
                        <span class="text-[10px] font-mono text-slate-400">Control deshabilitado</span>
                        <button type="button" disabled class="px-2.5 py-1 text-[10px] font-bold bg-slate-200 text-slate-500 rounded cursor-not-allowed">
                            No instalado
                        </button>
                    </div>
                </div>

                <!-- ACTUADOR 3: EXTRACTORES & VENTILA CENITAL (Sin hardware físico) -->
                <div class="bg-slate-50/80 p-5 rounded-xl border border-dashed border-slate-300 shadow-xs space-y-4 flex flex-col justify-between opacity-75">
                    <div>
                        <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                            <div class="flex items-center gap-2">
                                <i data-lucide="fan" class="w-4 h-4 text-slate-400"></i>
                                <div>
                                    <span class="text-[9px] font-mono text-slate-400 uppercase font-bold block">EXTRACTOR M-02</span>
                                    <h3 class="text-xs font-bold text-slate-700">Extractores &amp; Techo</h3>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 text-[9px] font-mono font-bold bg-slate-200 text-slate-600 rounded">
                                No instalado en hardware
                            </span>
                        </div>

                        <div class="py-2 space-y-1">
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">VELOCIDAD DEL EXTRACTOR</span>
                            <div class="grid grid-cols-4 gap-1 text-xs font-semibold">
                                <button type="button" disabled class="py-1 rounded bg-slate-200 text-slate-400 cursor-not-allowed">OFF</button>
                                <button type="button" disabled class="py-1 rounded bg-slate-200 text-slate-400 cursor-not-allowed">Baja</button>
                                <button type="button" disabled class="py-1 rounded bg-slate-200 text-slate-400 cursor-not-allowed">Media</button>
                                <button type="button" disabled class="py-1 rounded bg-slate-200 text-slate-400 cursor-not-allowed">Alta</button>
                            </div>
                        </div>

                        <div class="p-2.5 bg-white rounded-lg border border-slate-200 text-[11px] text-slate-500 leading-snug">
                            Módulo de maqueta sin actuador físico conectado en el invernadero actual.
                        </div>
                    </div>

                    <div class="pt-2 border-t border-slate-200 text-[10px] text-slate-400 font-mono">
                        No instalado en hardware
                    </div>
                </div>

                <!-- ACTUADOR 4: NEBULIZADOR (Sin hardware físico) -->
                <div class="bg-slate-50/80 p-5 rounded-xl border border-dashed border-slate-300 shadow-xs space-y-4 flex flex-col justify-between opacity-75">
                    <div>
                        <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                            <div class="flex items-center gap-2">
                                <i data-lucide="cloud-rain" class="w-4 h-4 text-slate-400"></i>
                                <div>
                                    <span class="text-[9px] font-mono text-slate-400 uppercase font-bold block">NEBULIZADOR NB-01</span>
                                    <h3 class="text-xs font-bold text-slate-700">Humidificador</h3>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 text-[9px] font-mono font-bold bg-slate-200 text-slate-600 rounded">
                                No instalado en hardware
                            </span>
                        </div>

                        <div class="p-2.5 bg-white rounded-lg border border-slate-200 text-[11px] text-slate-500 leading-snug mt-3">
                            Módulo de maqueta sin actuador físico conectado en el invernadero actual.
                        </div>
                    </div>

                    <div class="pt-2 border-t border-slate-200 flex items-center justify-between text-xs">
                        <span class="text-[10px] font-mono text-slate-400">Control deshabilitado</span>
                        <button type="button" disabled class="px-2.5 py-1 text-[10px] font-bold bg-slate-200 text-slate-500 rounded cursor-not-allowed">
                            No instalado
                        </button>
                    </div>
                </div>

            </div>

            <!-- Sección: Tabla de Reglas de Automatización -->
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-xs space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800 flex items-center gap-2">
                            <i data-lucide="cpu" class="w-4 h-4 text-emerald-600"></i>
                            <span>Reglas de Automatización Activas</span>
                        </h3>
                        <p class="text-xs text-slate-500">Políticas configuradas en base de datos para disparo automático de actuadores.</p>
                    </div>

                    <button type="button" onclick="openAddRuleModal()" class="px-3.5 py-2 text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg shadow-sm flex items-center gap-1.5 transition-colors">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        <span>Crear Regla</span>
                    </button>
                </div>

                <!-- Tabla de Reglas -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 text-slate-400 font-mono text-[10px] uppercase">
                                <th class="py-2.5 px-3">ID</th>
                                <th class="py-2.5 px-3">Nombre</th>
                                <th class="py-2.5 px-3">Estado Disparador</th>
                                <th class="py-2.5 px-3">Actuador y Acción</th>
                                <th class="py-2.5 px-3">Duración / Espera</th>
                                <th class="py-2.5 px-3">Prioridad</th>
                                <th class="py-2.5 px-3 text-right">Estado</th>
                            </tr>
                        </thead>
                        <tbody id="rules-tbody" class="divide-y divide-slate-100 font-mono text-[11px]">
                            <tr>
                                <td colspan="7" class="py-6 text-center text-slate-500">Cargando reglas desde backend...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Fila Inferior: Watchdog -->
            <div class="p-4 bg-slate-900 text-slate-300 rounded-xl border border-slate-800 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs font-mono">
                <div class="flex items-center gap-2 text-amber-400">
                    <i data-lucide="shield-alert" class="w-4 h-4"></i>
                    <span>Watchdog HW activo: Si se pierde conectividad MQTT, los actuadores revierten a fallo seguro (Fail-Safe OFF).</span>
                </div>
                <div id="actuators-last-sync" class="text-slate-400">
                    Última sincronización: --
                </div>
            </div>

        </main>
    </div>
</div>

<!-- Modal: Crear Nueva Regla -->
<div id="add-rule-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-lg w-full p-6 space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                <i data-lucide="plus-circle" class="w-4 h-4 text-emerald-600"></i>
                <span>Crear Regla de Automatización</span>
            </h3>
            <button type="button" onclick="closeAddRuleModal()" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="add-rule-form" class="space-y-3 text-xs">
            <div id="rule-modal-error" class="hidden p-2.5 rounded bg-rose-50 border border-rose-200 text-rose-700"></div>

            <div>
                <label class="block font-bold text-slate-700 mb-1" for="rule-nombre">Nombre de la regla *</label>
                <input type="text" id="rule-nombre" required placeholder="Ej: Riego automático sustrato seco" class="w-full py-2 px-3 border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500">
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1" for="rule-estado">Estado disparador *</label>
                <select id="rule-estado" required class="w-full py-2 px-3 border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500">
                    <option value="">Cargando estados...</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="rule-actuator">Actuador *</label>
                    <select id="rule-actuator" required class="w-full py-2 px-3 border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500">
                        <option value="bomba_riego">bomba_riego (Bomba de Riego)</option>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="rule-accion">Acción *</label>
                    <select id="rule-accion" required class="w-full py-2 px-3 border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500">
                        <option value="ENCENDER">ENCENDER</option>
                        <option value="APAGAR">APAGAR</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="rule-duracion">Duración (s)</label>
                    <input type="number" id="rule-duracion" min="1" value="300" class="w-full py-2 px-3 border border-slate-300 rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="rule-espera">Espera (s)</label>
                    <input type="number" id="rule-espera" min="0" value="600" class="w-full py-2 px-3 border border-slate-300 rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="rule-prioridad">Prioridad</label>
                    <input type="number" id="rule-prioridad" min="1" max="10" value="1" class="w-full py-2 px-3 border border-slate-300 rounded-lg font-mono">
                </div>
            </div>

            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button type="button" onclick="closeAddRuleModal()" class="px-3 py-2 font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg">Cancelar</button>
                <button id="rule-submit-btn" type="submit" class="px-4 py-2 font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg">Guardar Regla</button>
            </div>
        </form>
    </div>
</div>

<!-- Lógica de Actuadores conectada al Backend REST -->
<script>
    let selectedDurationMinutes = 5;
    let pumpIsActive = false;

    function selectWaterDuration(mins, btnElement) {
        const container = document.getElementById('water-duration-buttons');
        if (container) {
            for (const b of container.children) {
                b.className = 'py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700';
            }
        }
        if (btnElement) {
            btnElement.className = 'py-1 rounded bg-emerald-700 text-white shadow-xs';
        }

        if (mins === 'custom') {
            const input = prompt('Ingresa duración manual en minutos (1 a 120):', String(selectedDurationMinutes));
            const parsed = parseInt(input, 10);
            if (!Number.isNaN(parsed) && parsed >= 1 && parsed <= 120) {
                selectedDurationMinutes = parsed;
                showNotification('Duración personalizada fijada en ' + parsed + ' min', 'info');
            }
        } else {
            selectedDurationMinutes = Number(mins) || 5;
        }
    }

    function renderPumpState(pump, meta) {
        const api = window.AgroPulseAPI;
        const btn = document.getElementById('valve-main-btn');
        const badge = document.getElementById('valve-status-badge');
        const flow = document.getElementById('valve-flow-display');
        const remainingEl = document.getElementById('valve-remaining-display');
        const ruleEl = document.getElementById('pump-rule-text');
        const nameEl = document.getElementById('pump-name-label');

        const linkedEl = document.getElementById('actuators-linked-summary');
        const powerEl = document.getElementById('actuators-total-power');
        const insightEl = document.getElementById('actuators-insight-text');

        if (meta) {
            if (linkedEl) linkedEl.textContent = 'Vinculados: ' + (meta.linked != null ? meta.linked : '--');
            if (powerEl) powerEl.textContent = meta.totalPower != null ? meta.totalPower : '--';
            if (insightEl && meta.insight && meta.insight.text) {
                insightEl.textContent = meta.insight.text;
            }
        }

        if (!pump) return;

        pumpIsActive = Boolean(pump.on);
        if (nameEl) nameEl.textContent = pump.name || 'Bomba de Riego';
        if (ruleEl) ruleEl.textContent = 'Regla vinculada: ' + (pump.rule || 'Sin regla asignada');
        if (remainingEl) remainingEl.textContent = pump.remaining || '--';

        if (pumpIsActive) {
            btn.innerHTML = '<i data-lucide="square" class="w-3.5 h-3.5"></i><span>Detener Riego</span>';
            btn.className = 'w-full py-2 bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs rounded-lg shadow-sm flex items-center justify-center gap-1.5 transition-colors';
            badge.textContent = 'ACTIVA';
            badge.className = 'px-2 py-0.5 text-[9px] font-mono font-bold bg-emerald-100 text-emerald-800 rounded';
            flow.textContent = pump.statusText || 'Encendida';
        } else {
            btn.innerHTML = '<i data-lucide="play" class="w-3.5 h-3.5"></i><span>Iniciar Riego Manual (' + selectedDurationMinutes + 'm)</span>';
            btn.className = 'w-full py-2 bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-xs rounded-lg shadow-sm flex items-center justify-center gap-1.5 transition-colors';
            badge.textContent = 'En Reposo';
            badge.className = 'px-2 py-0.5 text-[9px] font-mono font-bold bg-slate-100 text-slate-600 rounded';
            flow.textContent = pump.statusText || 'Apagada';
        }

        if (typeof lucide !== 'undefined') lucide.createIcons();
    }

    async function loadActuatorsState() {
        const api = window.AgroPulseAPI;
        try {
            const res = await api.request('/actuadores');
            const list = res && Array.isArray(res.actuators) ? res.actuators : [];
            const pump = list.find((a) => a && a.id === 'bomba_riego') || list[0] || null;
            renderPumpState(pump, res);
            const syncEl = document.getElementById('actuators-last-sync');
            if (syncEl) {
                syncEl.textContent = 'Última sincronización: ' + new Date().toLocaleTimeString('es-MX');
            }
        } catch (err) {
            showNotification((err && err.message) || 'No se pudo consultar /actuadores', 'error');
        }
    }

    async function loadRulesTable() {
        const api = window.AgroPulseAPI;
        const tbody = document.getElementById('rules-tbody');
        if (!tbody) return;

        try {
            const res = await api.request('/api/v1/rules');
            const rules = res && Array.isArray(res.data) ? res.data : [];

            if (rules.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="py-6 text-center text-slate-500">No hay reglas registradas.</td></tr>';
                return;
            }

            tbody.innerHTML = rules.map((r) => {
                const active = Boolean(r.activa);
                const statusBadge = active
                    ? '<span class="text-emerald-700 font-bold inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-emerald-500"></span>Activa</span>'
                    : '<span class="text-slate-500 font-bold inline-flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-slate-400"></span>Inactiva</span>';

                const actuatorLabel = r.actuador_codigo || r.actuador || r.actuador_id || '--';

                return '<tr class="hover:bg-slate-50 transition-colors">' +
                    '<td class="py-3 px-3 font-bold text-slate-700">#' + api.escapeHtml(r.id) + '</td>' +
                    '<td class="py-3 px-3 font-sans font-bold text-slate-800">' + api.escapeHtml(r.nombre || '--') + '</td>' +
                    '<td class="py-3 px-3"><code class="text-cyan-700 font-bold">' + api.escapeHtml(r.estado_disparador || '--') + '</code></td>' +
                    '<td class="py-3 px-3 text-slate-700">' + api.escapeHtml(actuatorLabel) + ' &rarr; <strong>' + api.escapeHtml(r.accion || '--') + '</strong></td>' +
                    '<td class="py-3 px-3 text-slate-600">' + api.escapeHtml(r.duracion_s != null ? r.duracion_s + 's' : '--') + ' / ' + api.escapeHtml(r.espera_s != null ? r.espera_s + 's' : '--') + '</td>' +
                    '<td class="py-3 px-3"><span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700">' + api.escapeHtml(r.prioridad != null ? r.prioridad : '--') + '</span></td>' +
                    '<td class="py-3 px-3 text-right">' + statusBadge + '</td>' +
                    '</tr>';
            }).join('');
        } catch (err) {
            tbody.innerHTML = '<tr><td colspan="7" class="py-6 text-center text-rose-600">' + api.escapeHtml((err && err.message) || 'Error al cargar reglas') + '</td></tr>';
        }
    }

    async function loadActuatorsAndRules() {
        await Promise.all([loadActuatorsState(), loadRulesTable()]);
    }

    async function toggleMainWaterValve() {
        const api = window.AgroPulseAPI;
        const btn = document.getElementById('valve-main-btn');
        const action = pumpIsActive ? 'STOP' : 'START';

        if (btn) btn.disabled = true;
        try {
            await api.request('/api/v1/actuators/command', {
                method: 'POST',
                body: {
                    actuator_code: 'bomba_riego',
                    action: action,
                    parameters: { duration_minutes: selectedDurationMinutes }
                }
            });
            showNotification(
                action === 'START'
                    ? 'bomba_riego activada por ' + selectedDurationMinutes + ' min'
                    : 'bomba_riego detenida',
                action === 'START' ? 'success' : 'info'
            );
            await loadActuatorsState();
        } catch (err) {
            showNotification((err && err.message) || 'Error al enviar comando a bomba_riego', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function triggerEmergencyStop() {
        if (!confirm('¿CONFIRMAR PARO GENERAL DE EMERGENCIA?\nSe detendrán todos los actuadores activos en el backend.')) {
            return;
        }
        try {
            await window.AgroPulseAPI.request('/actuadores/detener-todo', { method: 'POST' });
            showNotification('PARO GENERAL EJECUTADO en todos los actuadores', 'error');
            await loadActuatorsState();
        } catch (err) {
            showNotification((err && err.message) || 'Error al ejecutar paro general', 'error');
        }
    }

    async function openAddRuleModal() {
        const modal = document.getElementById('add-rule-modal');
        const stateSelect = document.getElementById('rule-estado');
        const errorBox = document.getElementById('rule-modal-error');
        const api = window.AgroPulseAPI;

        if (errorBox) errorBox.classList.add('hidden');
        if (modal) modal.classList.remove('hidden');

        if (stateSelect) {
            stateSelect.innerHTML = '<option value="">Cargando estados...</option>';
            try {
                const res = await api.request('/api/v1/states');
                const states = res && Array.isArray(res.data) ? res.data : [];
                if (states.length === 0) {
                    stateSelect.innerHTML = '<option value="">Sin estados disponibles</option>';
                } else {
                    stateSelect.innerHTML = states.map((s) => {
                        const code = api.escapeHtml(s.codigo);
                        const desc = api.escapeHtml(s.descripcion || s.categoria || s.codigo);
                        return '<option value="' + code + '">' + code + ' — ' + desc + '</option>';
                    }).join('');
                }
            } catch (err) {
                stateSelect.innerHTML = '<option value="">Error al cargar estados</option>';
                if (errorBox) {
                    errorBox.textContent = (err && err.message) || 'No se pudieron cargar los estados desde /api/v1/states';
                    errorBox.classList.remove('hidden');
                }
            }
        }
    }

    function closeAddRuleModal() {
        const modal = document.getElementById('add-rule-modal');
        if (modal) modal.classList.add('hidden');
    }

    document.addEventListener('DOMContentLoaded', () => {
        loadActuatorsAndRules();

        const form = document.getElementById('add-rule-form');
        if (form) {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const errorBox = document.getElementById('rule-modal-error');
                const submitBtn = document.getElementById('rule-submit-btn');
                if (errorBox) errorBox.classList.add('hidden');

                const payload = {
                    nombre: document.getElementById('rule-nombre').value.trim(),
                    estado_disparador: document.getElementById('rule-estado').value,
                    actuator_code: document.getElementById('rule-actuator').value || 'bomba_riego',
                    accion: document.getElementById('rule-accion').value,
                    duracion_s: parseInt(document.getElementById('rule-duracion').value, 10) || undefined,
                    espera_s: parseInt(document.getElementById('rule-espera').value, 10) || undefined,
                    prioridad: parseInt(document.getElementById('rule-prioridad').value, 10) || undefined
                };

                submitBtn.disabled = true;
                try {
                    await window.AgroPulseAPI.request('/api/v1/rules', {
                        method: 'POST',
                        body: payload
                    });
                    closeAddRuleModal();
                    form.reset();
                    showNotification('Regla creada exitosamente en el backend', 'success');
                    await loadRulesTable();
                } catch (err) {
                    const msg = (err && err.message) || 'Error al crear regla';
                    if (errorBox) {
                        errorBox.textContent = msg;
                        errorBox.classList.remove('hidden');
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

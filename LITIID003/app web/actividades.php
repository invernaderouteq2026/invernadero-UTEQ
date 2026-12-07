<?php
/**
 * ============================================================================
 * ARCHIVO: actividades.php
 * PROPÓSITO: Módulo de Bitácora Agronómica y Gestión de Actividades del Cultivo.
 *            Replica y sincroniza la funcionalidad de la app móvil contra los
 *            endpoints REST GET /actividades, POST /actividades y
 *            PATCH /actividades/:id (con respaldo local en Modo Demo).
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT (LITIID003)
 * ============================================================================
 */

$pageTitle = 'Actividades del Cultivo y Bitácora Agronómica';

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

        <!-- Contenido Específico del Módulo de Actividades -->
        <main class="p-3 sm:p-6 space-y-4 sm:space-y-6">

            <!-- Franja Superior de Cabecera y Acciones -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-4 rounded-xl border border-slate-200 shadow-xs">
                <div>
                    <div class="flex items-center gap-2 text-xs font-mono font-bold text-emerald-700">
                        <span class="px-2 py-0.5 rounded bg-emerald-100 uppercase">BITÁCORA AGRONÓMICA</span>
                        <span>INVERNADERO ALBAHACA 01</span>
                    </div>
                    <h2 class="text-base font-bold text-slate-800 mt-1">Actividades del Cultivo</h2>
                    <p class="text-xs text-slate-500">Registro, seguimiento y cumplimiento de labores universitarias sincronizado con la app móvil.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" onclick="loadActivities()" class="px-3 py-2 text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 rounded-lg shadow-xs flex items-center gap-1.5 transition-colors">
                        <i data-lucide="rotate-cw" class="w-3.5 h-3.5 text-slate-500"></i>
                        <span>Refrescar</span>
                    </button>

                    <button type="button" onclick="openActivityModal()" class="px-3.5 py-2 text-xs font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg shadow-sm flex items-center gap-1.5 transition-colors">
                        <i data-lucide="calendar-plus" class="w-4 h-4"></i>
                        <span>Registrar Actividad</span>
                    </button>
                </div>
            </div>

            <!-- Tarjeta Resumen: Cumplimiento Mensual (Bitácora Universitaria) -->
            <div class="bg-emerald-50/80 border border-emerald-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3.5">
                    <div class="w-11 h-11 rounded-xl bg-emerald-700 text-white flex items-center justify-center shrink-0 shadow-sm">
                        <i data-lucide="graduation-cap" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 id="summary-title" class="text-sm font-bold text-emerald-950">Bitácora Universitaria</h3>
                            <span id="summary-compliance" class="px-2.5 py-0.5 rounded-full text-[11px] font-mono font-bold bg-emerald-700 text-white">--% Cumplimiento</span>
                        </div>
                        <p id="summary-text" class="text-xs text-emerald-900 mt-0.5">Consultando tareas del mes actual...</p>
                    </div>
                </div>
                <div class="flex items-center gap-4 text-xs font-mono text-emerald-900 shrink-0">
                    <div>
                        <span class="block text-[10px] uppercase text-emerald-700">Pendientes</span>
                        <strong id="kpi-pending" class="text-base font-extrabold">--</strong>
                    </div>
                    <div>
                        <span class="block text-[10px] uppercase text-emerald-700">En Proceso</span>
                        <strong id="kpi-progress" class="text-base font-extrabold">--</strong>
                    </div>
                    <div>
                        <span class="block text-[10px] uppercase text-emerald-700">Completadas</span>
                        <strong id="kpi-done" class="text-base font-extrabold">--</strong>
                    </div>
                </div>
            </div>

            <!-- Barra de Filtros: Búsqueda, Zona y Pestañas de Estado -->
            <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div class="md:col-span-2 relative">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-2.5"></i>
                        <input type="text" id="activity-search" oninput="renderActivities()" placeholder="Buscar por tarea, zona o responsable..." class="w-full pl-9 pr-3 py-2 text-xs border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <select id="activity-zone-filter" onchange="renderActivities()" class="w-full py-2 px-3 text-xs font-medium border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                            <option value="all">Todas las zonas (Albahaca 1–3)</option>
                            <option value="1">Cantero / Zona 1</option>
                            <option value="2">Cantero / Zona 2</option>
                            <option value="3">Cantero / Zona 3</option>
                        </select>
                    </div>
                </div>

                <!-- Pestañas de Estado con Contadores -->
                <div class="flex flex-wrap items-center gap-1.5 pt-2 border-t border-slate-100 text-xs font-semibold" id="status-filter-tabs">
                    <button type="button" data-status="todas" onclick="setStatusFilter('todas', this)" class="px-3 py-1.5 rounded-lg bg-emerald-700 text-white shadow-xs">
                        Todas (<span id="tab-count-todas">0</span>)
                    </button>
                    <button type="button" data-status="pendiente" onclick="setStatusFilter('pendiente', this)" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 hover:text-slate-900">
                        Pendientes (<span id="tab-count-pendiente">0</span>)
                    </button>
                    <button type="button" data-status="enProceso" onclick="setStatusFilter('enProceso', this)" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 hover:text-slate-900">
                        En proceso (<span id="tab-count-enProceso">0</span>)
                    </button>
                    <button type="button" data-status="completada" onclick="setStatusFilter('completada', this)" class="px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 hover:text-slate-900">
                        Completadas (<span id="tab-count-completada">0</span>)
                    </button>
                </div>
            </div>

            <!-- Grilla Responsiva de Tarjetas de Actividades -->
            <div id="activities-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                <div class="md:col-span-2 xl:col-span-3 bg-white p-8 rounded-xl border border-slate-200 text-center text-xs text-slate-500">
                    Cargando bitácora de actividades...
                </div>
            </div>

        </main>
    </div>
</div>

<!-- Modal: Registrar Nueva Actividad (POST /actividades) -->
<div id="activity-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-xl w-full p-6 space-y-4 my-auto">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                    <i data-lucide="calendar-plus" class="w-4 h-4 text-emerald-600"></i>
                    <span>Registrar Nueva Actividad</span>
                </h3>
                <p class="text-[11px] text-slate-500">Se sincroniza automáticamente con la bitácora móvil y Supabase.</p>
            </div>
            <button type="button" onclick="closeActivityModal()" class="text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="activity-form" class="space-y-3.5 text-xs">
            <div id="activity-modal-error" class="hidden p-2.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 font-medium"></div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="act-type">Tipo de actividad *</label>
                    <select id="act-type" required class="w-full py-2 px-3 border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500">
                        <option value="riego">Riego (Nutritivo / H2O)</option>
                        <option value="inspeccion">Inspección (Salud y plagas)</option>
                        <option value="medicion">Medición (Tallo y biomasa)</option>
                        <option value="fertilizacion">Fertilización (Bioestimulantes)</option>
                        <option value="mantenimiento">Mantenimiento (Goteros / Bomba / Sustrato)</option>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="act-bed">Cantero / Zona *</label>
                    <select id="act-bed" required class="w-full py-2 px-3 border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500">
                        <option value="c1">Zona 1 - Albahaca (c1)</option>
                        <option value="c2" selected>Zona 2 - Albahaca (c2)</option>
                        <option value="c3">Zona 3 - Albahaca (c3)</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="act-date">Fecha de ejecución *</label>
                    <input type="date" id="act-date" required class="w-full py-2 px-3 border border-slate-300 rounded-lg font-mono bg-slate-50 focus:ring-2 focus:ring-emerald-500">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1" for="act-time">Hora de ejecución *</label>
                    <input type="time" id="act-time" value="16:00" required class="w-full py-2 px-3 border border-slate-300 rounded-lg font-mono bg-slate-50 focus:ring-2 focus:ring-emerald-500">
                </div>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1" for="act-responsible">Responsable de la tarea *</label>
                <select id="act-responsible" required class="w-full py-2 px-3 border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500"></select>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="font-bold text-slate-700" for="act-description">Descripción detallada *</label>
                    <span id="act-desc-count" class="text-[10px] font-mono text-slate-400">0 / mín. 10</span>
                </div>
                <textarea id="act-description" rows="3" minlength="10" required oninput="updateDescriptionCounter()" placeholder="Ej. Aplicación de riego localizado y verificación de drenaje en Albahaca Zona 2." class="w-full py-2 px-3 border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500"></textarea>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1" for="act-observations">Observaciones fitosanitarias (opcional)</label>
                <textarea id="act-observations" rows="2" placeholder="Ej. Sustrato con buen drenaje, sin presencia de plagas foliares." class="w-full py-2 px-3 border border-slate-300 rounded-lg bg-slate-50 focus:ring-2 focus:ring-emerald-500"></textarea>
            </div>

            <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                <button type="button" onclick="closeActivityModal()" class="px-3.5 py-2 font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg">Cancelar</button>
                <button id="activity-submit-btn" type="submit" class="px-4 py-2 font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg shadow-xs flex items-center gap-1.5">
                    <i data-lucide="save" class="w-3.5 h-3.5"></i>
                    <span>Guardar en Bitácora</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Lógica del Módulo de Actividades conectada al Backend REST -->
<script>
    /** Catálogo base de responsables compatible con la app móvil. */
    const TEAM_PEOPLE = [
        { initials: 'CM', name: 'Carlos M.', role: 'Estudiante Agronomía', color: '#047857' },
        { initials: 'ES', name: 'Dra. Elena Silva', role: 'Docente', color: '#0f766e' },
        { initials: 'SR', name: 'Sofía R.', role: 'Estudiante', color: '#4E7D2E' },
        { initials: 'MG', name: 'Mateo G.', role: 'Tesista', color: '#0369a1' }
    ];

    /** Mapeo visual de tipos de actividad a iconos Lucide y etiquetas legibles. */
    const ACTIVITY_TYPE_META = {
        riego: { icon: 'droplet', label: 'Riego', badge: 'bg-sky-50 text-sky-700' },
        inspeccion: { icon: 'search', label: 'Inspección', badge: 'bg-violet-50 text-violet-700' },
        medicion: { icon: 'ruler', label: 'Medición', badge: 'bg-teal-50 text-teal-700' },
        fertilizacion: { icon: 'flask-conical', label: 'Fertilización', badge: 'bg-amber-50 text-amber-700' },
        mantenimiento: { icon: 'wrench', label: 'Mantenimiento', badge: 'bg-slate-100 text-slate-700' }
    };

    /** Datos locales para Modo Demo (alineados con mockModules.ts de la app móvil). */
    let demoActivities = [
        {
            id: 'demo-1',
            type: 'riego',
            location: 'CANTERO 2',
            when: 'Hoy, 16:00 hrs',
            status: 'pendiente',
            title: 'Riego: Riego manual y verificación de goteo en Zona 2',
            description: 'Aplicar riego localizado y revisar presión en línea principal de Albahaca.',
            assignee: TEAM_PEOPLE[0]
        },
        {
            id: 'demo-2',
            type: 'mantenimiento',
            location: 'CANTERO 1',
            when: 'Hoy, 11:30 hrs',
            status: 'enProceso',
            title: 'Mantenimiento: Limpieza de sonda capacitiva de humedad',
            description: 'Limpieza con agua destilada y verificación de contacto con sustrato orgánico.',
            assignee: TEAM_PEOPLE[1]
        },
        {
            id: 'demo-3',
            type: 'inspeccion',
            location: 'CANTERO 3',
            when: 'Ayer, 09:15 hrs',
            status: 'completada',
            title: 'Inspección: Revisión de hojas y detección de plagas',
            description: 'Hojas en excelente estado, sin signos de mosca blanca ni mildiu.',
            assignee: TEAM_PEOPLE[2]
        }
    ];

    let allActivities = [];
    let currentStatusFilter = 'todas';

    /**
     * Construye el catálogo de responsables anteponiendo al operador con sesión activa.
     *
     * @returns {Array<{ initials: string, name: string, role: string, color: string }>}
     */
    function getAvailablePeople() {
        const api = window.AgroPulseAPI;
        const session = api ? api.getSession() : null;
        const list = TEAM_PEOPLE.slice();
        if (session && session.name) {
            const exists = list.some((p) => p.name.toLowerCase() === String(session.name).toLowerCase());
            if (!exists) {
                list.unshift({
                    initials: typeof getInitials === 'function' ? getInitials(session.name) : 'OP',
                    name: String(session.name),
                    role: String(session.role || 'Operador'),
                    color: '#059669'
                });
            }
        }
        return list;
    }

    /**
     * Pobla el selector de responsables dentro del modal de registro.
     */
    function populateResponsibleSelect() {
        const select = document.getElementById('act-responsible');
        if (!select) return;
        const api = window.AgroPulseAPI;
        const people = getAvailablePeople();
        select.innerHTML = people.map((p, idx) => (
            '<option value="' + idx + '">' + api.escapeHtml(p.name) + ' — ' + api.escapeHtml(p.role) + '</option>'
        )).join('');
    }

    /**
     * Calcula y actualiza el banner de cumplimiento y los KPIs por estado.
     *
     * @param {{ title?: string, compliance?: string, text?: string } | null} summary
     */
    function renderSummary(summary) {
        const pending = allActivities.filter((a) => a.status === 'pendiente').length;
        const progress = allActivities.filter((a) => a.status === 'enProceso').length;
        const done = allActivities.filter((a) => a.status === 'completada').length;
        const total = allActivities.length;
        const pct = total > 0 ? Math.round((done / total) * 100) : 0;

        document.getElementById('summary-title').textContent = (summary && summary.title) || 'Bitácora Universitaria';
        document.getElementById('summary-compliance').textContent = (summary && summary.compliance) || (pct + '% Cumplimiento');
        document.getElementById('summary-text').textContent =
            (summary && summary.text) || (done + ' de ' + total + ' tareas completadas');

        document.getElementById('kpi-pending').textContent = String(pending);
        document.getElementById('kpi-progress').textContent = String(progress);
        document.getElementById('kpi-done').textContent = String(done);

        document.getElementById('tab-count-todas').textContent = String(total);
        document.getElementById('tab-count-pendiente').textContent = String(pending);
        document.getElementById('tab-count-enProceso').textContent = String(progress);
        document.getElementById('tab-count-completada').textContent = String(done);
    }

    /**
     * Cambia la pestaña activa de estado y vuelve a renderizar las tarjetas.
     *
     * @param {string} status Estado seleccionado ('todas' | 'pendiente' | 'enProceso' | 'completada').
     * @param {HTMLButtonElement} btnElement Botón pulsado.
     */
    function setStatusFilter(status, btnElement) {
        currentStatusFilter = status || 'todas';
        const buttons = document.querySelectorAll('#status-filter-tabs button');
        buttons.forEach((b) => {
            b.className = 'px-3 py-1.5 rounded-lg bg-slate-100 text-slate-600 hover:text-slate-900';
        });
        if (btnElement) {
            btnElement.className = 'px-3 py-1.5 rounded-lg bg-emerald-700 text-white shadow-xs';
        }
        renderActivities();
    }

    /**
     * Filtra y renderiza la grilla de actividades aplicando saneamiento anti-XSS.
     */
    function renderActivities() {
        const api = window.AgroPulseAPI;
        const grid = document.getElementById('activities-grid');
        if (!grid) return;

        const query = (document.getElementById('activity-search').value || '').trim().toLowerCase();
        const zone = document.getElementById('activity-zone-filter').value;

        const visible = allActivities.filter((a) => {
            if (currentStatusFilter !== 'todas' && a.status !== currentStatusFilter) return false;
            if (zone !== 'all' && !String(a.location || '').includes(zone)) return false;
            if (query) {
                const hay = [a.title, a.description, a.location, a.assignee && a.assignee.name]
                    .map((v) => String(v || '').toLowerCase())
                    .join(' ');
                if (!hay.includes(query)) return false;
            }
            return true;
        });

        if (visible.length === 0) {
            grid.innerHTML =
                '<div class="md:col-span-2 xl:col-span-3 bg-white p-8 rounded-xl border border-slate-200 text-center text-xs text-slate-500">' +
                'No hay actividades que coincidan con los filtros seleccionados.' +
                '</div>';
            return;
        }

        const statusMeta = {
            pendiente: { label: 'Pendiente', cls: 'bg-amber-100 text-amber-800' },
            enProceso: { label: 'En proceso', cls: 'bg-sky-100 text-sky-800' },
            completada: { label: 'Completada', cls: 'bg-emerald-100 text-emerald-800' }
        };

        grid.innerHTML = visible.map((a) => {
            const meta = ACTIVITY_TYPE_META[a.type] || ACTIVITY_TYPE_META.inspeccion;
            const st = statusMeta[a.status] || statusMeta.pendiente;
            const person = a.assignee || { initials: 'OP', name: 'Operador', role: 'Equipo' };
            const escId = api.escapeHtml(String(a.id || ''));

            const completeBtn = a.status !== 'completada'
                ? '<button type="button" data-act-id="' + escId + '" onclick="markActivityCompleted(this.dataset.actId, this)" class="px-2.5 py-1 text-[11px] font-bold bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg transition-colors flex items-center gap-1">' +
                  '<i data-lucide="check" class="w-3 h-3"></i><span>Completar</span></button>'
                : '<span class="text-[11px] font-semibold text-emerald-700 flex items-center gap-1"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>Finalizada</span>';

            return '<article class="bg-white p-4 rounded-xl border border-slate-200 shadow-xs flex flex-col justify-between gap-3">' +
                '<div class="space-y-2.5">' +
                    '<div class="flex items-start justify-between gap-2">' +
                        '<div class="flex items-center gap-2">' +
                            '<span class="w-8 h-8 rounded-lg flex items-center justify-center ' + meta.badge + '">' +
                                '<i data-lucide="' + meta.icon + '" class="w-4 h-4"></i>' +
                            '</span>' +
                            '<div>' +
                                '<span class="text-[10px] font-mono font-bold uppercase text-slate-400 block">' + api.escapeHtml(a.location || 'INVERNADERO') + '</span>' +
                                '<span class="text-[11px] font-mono text-slate-500">' + api.escapeHtml(a.when || '--') + '</span>' +
                            '</div>' +
                        '</div>' +
                        '<span class="px-2 py-0.5 rounded text-[10px] font-bold shrink-0 ' + st.cls + '">' + st.label + '</span>' +
                    '</div>' +
                    '<h4 class="text-xs font-bold text-slate-800 leading-snug">' + api.escapeHtml(a.title || meta.label) + '</h4>' +
                    '<p class="text-xs text-slate-600 leading-relaxed">' + api.escapeHtml(a.description || '') + '</p>' +
                '</div>' +
                '<div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2">' +
                    '<div class="flex items-center gap-2 min-w-0">' +
                        '<div class="w-7 h-7 rounded-full bg-emerald-700 text-white text-[10px] font-bold flex items-center justify-center shrink-0">' +
                            api.escapeHtml(person.initials || 'OP') +
                        '</div>' +
                        '<div class="min-w-0">' +
                            '<p class="text-[11px] font-bold text-slate-800 truncate">' + api.escapeHtml(person.name || 'Operador') + '</p>' +
                            '<p class="text-[10px] text-slate-400 truncate">' + api.escapeHtml(person.role || '') + '</p>' +
                        '</div>' +
                    '</div>' +
                    completeBtn +
                '</div>' +
            '</article>';
        }).join('');

        if (typeof lucide !== 'undefined') lucide.createIcons();
    }

    /**
     * Consulta GET /actividades en Modo Real o carga el conjunto local en Modo Demo.
     *
     * @returns {Promise<void>}
     */
    async function loadActivities() {
        const api = window.AgroPulseAPI;
        const grid = document.getElementById('activities-grid');

        if (api.getMode() === 'demo') {
            allActivities = demoActivities.slice();
            renderSummary(null);
            renderActivities();
            return;
        }

        try {
            const res = await api.request('/actividades');
            allActivities = res && Array.isArray(res.items) ? res.items : [];
            renderSummary(res && res.summary ? res.summary : null);
            renderActivities();
        } catch (err) {
            allActivities = [];
            renderSummary(null);
            if (grid) {
                grid.innerHTML =
                    '<div class="md:col-span-2 xl:col-span-3 bg-white p-6 rounded-xl border border-rose-200 text-center text-xs text-rose-600">' +
                    api.escapeHtml((err && err.message) || 'Error al cargar /actividades') +
                    '</div>';
            }
        }
    }

    /**
     * Marca una actividad como completada enviando PATCH /actividades/:id al backend.
     *
     * @param {string} id Identificador de la actividad.
     * @param {HTMLButtonElement} btn Botón accionado.
     * @returns {Promise<void>}
     */
    async function markActivityCompleted(id, btn) {
        const api = window.AgroPulseAPI;
        if (!id) return;

        if (api.getMode() === 'demo') {
            demoActivities = demoActivities.map((a) => (String(a.id) === String(id) ? Object.assign({}, a, { status: 'completada' }) : a));
            showNotification('Actividad marcada como completada (Modo Demo)', 'success');
            await loadActivities();
            return;
        }

        if (btn) btn.disabled = true;
        try {
            await api.request('/actividades/' + encodeURIComponent(id), {
                method: 'PATCH',
                body: { status: 'completada' }
            });
            showNotification('Actividad marcada como completada en BD', 'success');
            await loadActivities();
        } catch (err) {
            showNotification((err && err.message) || 'No se pudo actualizar la actividad', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    /**
     * Abre el modal de registro inicializando fecha local actual y responsables.
     */
    function openActivityModal() {
        const modal = document.getElementById('activity-modal');
        const errBox = document.getElementById('activity-modal-error');
        const dateInput = document.getElementById('act-date');
        if (errBox) errBox.classList.add('hidden');
        populateResponsibleSelect();

        // Fijar fecha local (evita desfase UTC en América/México).
        if (dateInput && !dateInput.value) {
            const now = new Date();
            const yyyy = now.getFullYear();
            const mm = String(now.getMonth() + 1).padStart(2, '0');
            const dd = String(now.getDate()).padStart(2, '0');
            dateInput.value = yyyy + '-' + mm + '-' + dd;
        }

        updateDescriptionCounter();
        if (modal) modal.classList.remove('hidden');
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }

    /** Cierra el modal de registro de actividad. */
    function closeActivityModal() {
        const modal = document.getElementById('activity-modal');
        if (modal) modal.classList.add('hidden');
    }

    /** Actualiza el contador de caracteres de la descripción obligatoria. */
    function updateDescriptionCounter() {
        const desc = document.getElementById('act-description');
        const counter = document.getElementById('act-desc-count');
        if (!desc || !counter) return;
        const len = desc.value.trim().length;
        counter.textContent = len + ' / mín. 10';
        counter.className = len >= 10
            ? 'text-[10px] font-mono font-bold text-emerald-700'
            : 'text-[10px] font-mono text-amber-600';
    }

    document.addEventListener('DOMContentLoaded', () => {
        loadActivities();

        const form = document.getElementById('activity-form');
        if (form) {
            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const api = window.AgroPulseAPI;
                const errBox = document.getElementById('activity-modal-error');
                const submitBtn = document.getElementById('activity-submit-btn');
                if (errBox) errBox.classList.add('hidden');

                const type = document.getElementById('act-type').value;
                const bedId = document.getElementById('act-bed').value;
                const dateStr = document.getElementById('act-date').value;
                const timeStr = document.getElementById('act-time').value || '16:00';
                const respIdx = parseInt(document.getElementById('act-responsible').value, 10) || 0;
                const description = document.getElementById('act-description').value.trim();
                const observations = document.getElementById('act-observations').value.trim();

                if (description.length < 10) {
                    if (errBox) {
                        errBox.textContent = 'La descripción debe tener al menos 10 caracteres.';
                        errBox.classList.remove('hidden');
                    }
                    return;
                }

                const localDate = new Date(dateStr + 'T' + timeStr + ':00');
                if (Number.isNaN(localDate.getTime())) {
                    if (errBox) {
                        errBox.textContent = 'Selecciona una fecha y hora válidas.';
                        errBox.classList.remove('hidden');
                    }
                    return;
                }

                const people = getAvailablePeople();
                const responsible = people[respIdx] || people[0];

                const draft = {
                    type: type,
                    bedId: bedId,
                    date: localDate.toISOString(),
                    responsible: {
                        initials: responsible.initials,
                        name: responsible.name,
                        role: responsible.role,
                        color: responsible.color
                    },
                    description: description,
                    observations: observations,
                    photos: []
                };

                if (api.getMode() === 'demo') {
                    const meta = ACTIVITY_TYPE_META[type] || ACTIVITY_TYPE_META.inspeccion;
                    demoActivities.unshift({
                        id: 'demo-' + Date.now(),
                        type: type,
                        location: 'CANTERO ' + bedId.replace(/\D+/g, ''),
                        when: localDate.toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }),
                        status: 'pendiente',
                        title: meta.label + ': ' + description.slice(0, 60),
                        description: observations || description,
                        assignee: responsible
                    });
                    closeActivityModal();
                    form.reset();
                    showNotification('Actividad registrada en Modo Demo', 'success');
                    await loadActivities();
                    return;
                }

                submitBtn.disabled = true;
                try {
                    await api.request('/actividades', {
                        method: 'POST',
                        body: draft
                    });
                    closeActivityModal();
                    form.reset();
                    showNotification('Actividad registrada en la bitácora', 'success');
                    await loadActivities();
                } catch (err) {
                    const msg = (err && err.message) || 'No se pudo guardar la actividad';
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

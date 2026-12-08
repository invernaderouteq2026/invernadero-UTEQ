<?php
/**
 * ============================================================================
 * ARCHIVO: index.php / login.php
 * PROPÓSITO: Portal de Autenticación y Diagnóstico Perimetral.
 *            Permite el inicio de sesión contra el backend REST de AgroPulse
 *            y visualiza el estado real del servicio y broker MQTT.
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT
 * ============================================================================
 */

$pageTitle = 'Acceso | AgroPulse Precision Agronomy';

require_once __DIR__ . '/includes/header.php';
?>

<!-- Contenedor Maestro de la Pantalla de Acceso (Layout Dividido en 2 Columnas) -->
<main class="min-h-screen flex flex-col justify-between bg-slate-900 text-slate-100">

    <!-- Barra Superior de Acceso Rápido -->
    <header class="w-full px-4 sm:px-8 py-3 sm:py-4 border-b border-emerald-900/40 flex flex-wrap items-center justify-between gap-3 bg-[#0a120e]">
        <div class="flex items-center gap-2.5 sm:gap-3">
            <div class="w-9 h-9 rounded-lg bg-emerald-600 flex items-center justify-center text-white shadow-lg shadow-emerald-600/30 shrink-0">
                <i data-lucide="sprout" class="w-5 h-5"></i>
            </div>
            <div>
                <span class="text-sm font-extrabold tracking-wider text-white">AgroPulse</span>
                <span class="block text-[9px] font-mono tracking-widest text-emerald-400 font-semibold uppercase">Precision Agronomy IoT</span>
            </div>
        </div>

        <nav class="flex items-center gap-3 sm:gap-6 text-xs font-medium text-slate-300">
            <a href="#login" onclick="switchAuthTab('login')" class="hidden sm:inline text-emerald-400 font-semibold hover:underline">Iniciar Sesión</a>
            <a href="#register" onclick="switchAuthTab('register')" class="hidden md:inline hover:text-emerald-400 transition-colors">Registro</a>
            <a href="conectividad.php" class="hover:text-emerald-400 transition-colors">Conectividad</a>
            <div id="login-top-status" class="flex items-center gap-1.5 bg-slate-900 px-2.5 py-1 rounded-full border border-slate-700 text-slate-300 text-[11px]">
                <span id="login-top-dot" class="w-2 h-2 rounded-full bg-slate-400 shrink-0"></span>
                <span id="login-top-text" class="truncate max-w-[110px] sm:max-w-none">Verificando API...</span>
            </div>
            <div class="hidden sm:flex w-7 h-7 rounded-full bg-slate-800 border border-slate-700 items-center justify-center text-slate-300">
                <i data-lucide="user" class="w-4 h-4"></i>
            </div>
        </nav>
    </header>

    <!-- Cuerpo Central: 2 Paneles (Formulario arriba en móvil, 2 columnas en escritorio) -->
    <div class="flex-1 flex flex-col-reverse lg:flex-row max-w-7xl w-full mx-auto p-4 sm:p-6 md:p-12 items-center justify-center gap-8 lg:gap-12">

        <!-- Panel Izquierdo: Resumen Operativo -->
        <div class="w-full lg:w-1/2 space-y-8">

            <!-- Badge de Estado del Broker MQTT / Backend -->
            <div id="login-mqtt-badge" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-slate-800/80 border border-slate-700 text-slate-300 text-xs font-mono">
                <span id="login-mqtt-dot" class="w-2 h-2 rounded-full bg-slate-400"></span>
                <span id="login-mqtt-text">BROKER MQTT • VERIFICANDO ESTADO...</span>
            </div>

            <!-- Título y Subtítulo Agronómico -->
            <div class="space-y-3">
                <p class="text-xs font-mono font-bold tracking-widest text-emerald-400 uppercase">Telemetría de Misión Crítica</p>
                <h1 class="text-3xl md:text-5xl font-black tracking-tight text-white leading-tight">
                    Control Agronómico de <span class="text-emerald-400">Precisión</span>
                </h1>
                <p class="text-sm md:text-base text-slate-300 font-normal leading-relaxed">
                    Monitoreo continuo de déficit de presión de vapor (VPD), radiación lumínica, humedad de sustrato y automatización de riego para módulos de invernadero.
                </p>
            </div>

            <!-- Métricas Clave del Servicio -->
            <div class="grid grid-cols-2 gap-4">
                <div class="p-4 rounded-xl bg-slate-800/60 border border-slate-700/60 backdrop-blur-sm">
                    <p id="login-db-status" class="text-2xl md:text-3xl font-extrabold text-white">--</p>
                    <p class="text-xs text-slate-400 mt-1">Estado Base de Datos</p>
                </div>
                <div class="p-4 rounded-xl bg-slate-800/60 border border-slate-700/60 backdrop-blur-sm">
                    <p id="login-uptime" class="text-2xl md:text-3xl font-extrabold text-white">--</p>
                    <p class="text-xs text-slate-400 mt-1">Uptime del Backend</p>
                </div>
            </div>

            <!-- Ficha del Nodo Gateway -->
            <div class="p-4 rounded-xl bg-emerald-950/40 border border-emerald-500/30 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="p-2.5 rounded-lg bg-emerald-500/20 text-emerald-300">
                        <i data-lucide="radio" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <p class="text-xs font-mono font-bold text-white">Invernadero Albahaca 01 • ESP32</p>
                        <p id="login-esp32-detail" class="text-[11px] font-mono text-emerald-400">Esperando verificación de enlace...</p>
                    </div>
                </div>
                <span id="login-esp32-badge" class="px-2.5 py-1 text-[10px] font-mono font-bold bg-slate-800 text-slate-300 rounded border border-slate-600">
                    --
                </span>
            </div>

            <!-- Pie Técnico -->
            <div class="flex items-center justify-between text-[11px] font-mono text-slate-400 pt-2 border-t border-slate-800">
                <div class="flex items-center gap-1.5">
                    <i data-lucide="shield-check" class="w-3.5 h-3.5 text-emerald-400"></i>
                    <span>Autenticación Bearer JWT • API REST</span>
                </div>
                <span id="login-api-url-label" class="truncate max-w-[220px]">--</span>
            </div>
        </div>

        <!-- Panel Derecho: Formulario Interactivo de Login / Aviso de Registro -->
        <div class="w-full lg:w-1/2 max-w-md bg-white text-slate-800 p-5 sm:p-8 rounded-2xl shadow-2xl border border-slate-200">

            <!-- Selector de Pestañas -->
            <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-6">
                <div class="flex gap-4">
                    <button id="tab-login-btn" type="button" onclick="switchAuthTab('login')" class="text-sm font-bold text-emerald-700 border-b-2 border-emerald-600 pb-2 transition-all">
                        Iniciar Sesión
                    </button>
                    <button id="tab-register-btn" type="button" onclick="switchAuthTab('register')" class="text-sm font-semibold text-slate-400 hover:text-slate-600 pb-2 transition-all">
                        Crear Cuenta
                    </button>
                </div>
                <div class="flex items-center gap-1.5 text-[11px] font-semibold text-slate-500 bg-slate-100 px-2 py-1 rounded">
                    <i data-lucide="building" class="w-3 h-3 text-emerald-600"></i>
                    <span>Portal LITIID003</span>
                </div>
            </div>

            <!-- FORMULARIO: INICIAR SESIÓN (Por defecto) -->
            <form id="auth-login-form" class="space-y-4">
                <div id="login-error-box" class="hidden p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium"></div>

                <!-- Campo: Correo Electrónico -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1" for="login-email">Correo Electrónico *</label>
                    <div class="relative">
                        <i data-lucide="mail" class="w-4 h-4 text-slate-400 absolute left-3 top-3"></i>
                        <input type="email" id="login-email" name="email" required autocomplete="email" placeholder="operador@uteq.edu.mx" class="w-full pl-9 pr-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                </div>

                <!-- Campo: Contraseña -->
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1" for="login-pass">Contraseña *</label>
                    <div class="relative">
                        <i data-lucide="lock" class="w-4 h-4 text-slate-400 absolute left-3 top-3"></i>
                        <input type="password" id="login-pass" name="password" required autocomplete="current-password" placeholder="••••••••" class="w-full pl-9 pr-3 py-2 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                </div>

                <button id="login-submit-btn" type="submit" class="w-full py-2.5 px-4 bg-emerald-700 hover:bg-emerald-800 disabled:opacity-60 text-white font-bold text-xs rounded-lg shadow-md hover:shadow-lg transition-all flex items-center justify-center gap-2">
                    <i data-lucide="log-in" class="w-4 h-4"></i>
                    <span>Iniciar Sesión en AgroPulse</span>
                </button>
            </form>

            <!-- PANEL: REGISTRO CERRADO -->
            <div id="auth-register-panel" class="space-y-4 hidden">
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 space-y-2">
                    <div class="flex items-center gap-2 font-bold text-xs">
                        <i data-lucide="shield-alert" class="w-4 h-4 text-amber-600 shrink-0"></i>
                        <span>Registro público cerrado</span>
                    </div>
                    <p class="text-xs leading-relaxed text-amber-800">
                        El registro público está cerrado por políticas de seguridad del invernadero. Las cuentas de operadores y agrónomos las asigna directamente el administrador del sistema.
                    </p>
                </div>

                <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-[11px] text-slate-600 space-y-1">
                    <p class="font-semibold text-slate-700">¿Necesitas acceso al sistema?</p>
                    <p>Solicita tus credenciales institucionales al administrador del proyecto LITIID003 para ingresar mediante el formulario de inicio de sesión.</p>
                </div>

                <button type="button" onclick="switchAuthTab('login')" class="w-full py-2.5 px-4 bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-xs rounded-lg shadow-md transition-all flex items-center justify-center gap-2">
                    <i data-lucide="log-in" class="w-4 h-4"></i>
                    <span>Ir a Iniciar Sesión</span>
                </button>
            </div>

            <!-- Pie de Formulario con Enlace Rápido -->
            <div class="mt-6 pt-4 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-500">
                <span id="auth-switch-text">¿Necesitas credenciales de acceso?</span>
                <button type="button" id="auth-switch-btn" onclick="toggleAuthMode()" class="text-emerald-700 font-bold hover:underline">
                    Ver política de registro
                </button>
            </div>

            <div class="mt-3 flex items-center justify-center gap-1.5 text-[10px] font-mono text-slate-400">
                <i data-lucide="server" class="w-3 h-3 text-emerald-600"></i>
                <span id="login-footer-endpoint">API REST Desacoplada</span>
            </div>
        </div>
    </div>

    <!-- Pie de Página Institucional -->
    <footer class="w-full px-8 py-4 border-t border-slate-800 text-slate-400 text-xs flex flex-col md:flex-row items-center justify-between gap-2 bg-[#0a120e]">
        <div>
            <span>AgroPulse IoT • UTEQ LITIID003</span>
            <span class="mx-2">•</span>
            <span>Telemetría &amp; Control de Invernadero</span>
        </div>
        <div class="flex items-center gap-6">
            <a href="conectividad.php" class="hover:text-emerald-400 transition-colors">Estado del Sistema</a>
            <a href="dashboard.php" class="hover:text-emerald-400 transition-colors">Panel de Monitoreo</a>
        </div>
    </footer>
</main>

<!-- Lógica de Autenticación y Estado Real -->
<script>
    function switchAuthTab(mode) {
        const regPanel = document.getElementById('auth-register-panel');
        const loginForm = document.getElementById('auth-login-form');
        const regBtn = document.getElementById('tab-register-btn');
        const loginBtn = document.getElementById('tab-login-btn');
        const switchText = document.getElementById('auth-switch-text');
        const switchBtn = document.getElementById('auth-switch-btn');

        if (mode === 'register') {
            loginForm.classList.add('hidden');
            regPanel.classList.remove('hidden');

            regBtn.className = 'text-sm font-bold text-emerald-700 border-b-2 border-emerald-600 pb-2 transition-all';
            loginBtn.className = 'text-sm font-semibold text-slate-400 hover:text-slate-600 pb-2 transition-all';

            switchText.textContent = '¿Ya tienes una cuenta asignada?';
            switchBtn.textContent = 'Inicia sesión aquí';
        } else {
            regPanel.classList.add('hidden');
            loginForm.classList.remove('hidden');

            loginBtn.className = 'text-sm font-bold text-emerald-700 border-b-2 border-emerald-600 pb-2 transition-all';
            regBtn.className = 'text-sm font-semibold text-slate-400 hover:text-slate-600 pb-2 transition-all';

            switchText.textContent = '¿Necesitas credenciales de acceso?';
            switchBtn.textContent = 'Ver política de registro';
        }
    }

    function toggleAuthMode() {
        const isLoginVisible = !document.getElementById('auth-login-form').classList.contains('hidden');
        switchAuthTab(isLoginVisible ? 'register' : 'login');
    }

    async function loadLoginHealthStatus() {
        const api = window.AgroPulseAPI;
        if (!api) return;

        const apiLabel = document.getElementById('login-api-url-label');
        const footerEndpoint = document.getElementById('login-footer-endpoint');
        if (apiLabel) apiLabel.textContent = api.getBaseUrl();
        if (footerEndpoint) footerEndpoint.textContent = 'Backend: ' + api.getBaseUrl();

        try {
            const health = await api.request('/health');
            const topDot = document.getElementById('login-top-dot');
            const topText = document.getElementById('login-top-text');
            const mqttDot = document.getElementById('login-mqtt-dot');
            const mqttText = document.getElementById('login-mqtt-text');
            const dbStatus = document.getElementById('login-db-status');
            const uptimeEl = document.getElementById('login-uptime');
            const espDetail = document.getElementById('login-esp32-detail');
            const espBadge = document.getElementById('login-esp32-badge');

            if (topDot) topDot.className = 'w-2 h-2 rounded-full bg-emerald-400 beacon-active';
            if (topText) topText.textContent = 'API En Línea';

            const mqtt = health && health.mqtt ? health.mqtt : {};
            const db = health && health.db ? health.db : {};

            if (mqttDot) {
                mqttDot.className = mqtt.conectado
                    ? 'w-2 h-2 rounded-full bg-emerald-400 beacon-active'
                    : 'w-2 h-2 rounded-full bg-amber-400';
            }
            if (mqttText) {
                mqttText.textContent = mqtt.conectado
                    ? 'BROKER MQTT CONECTADO'
                    : (mqtt.habilitado ? 'BROKER MQTT DESCONECTADO' : 'MQTT DESHABILITADO');
            }

            if (dbStatus) {
                dbStatus.textContent = db.ok ? (db.latencyMs != null ? db.latencyMs + 'ms' : 'OK') : 'Error';
            }
            if (uptimeEl) {
                const secs = Number(health && health.uptime_s);
                if (!Number.isNaN(secs)) {
                    const mins = Math.floor(secs / 60);
                    uptimeEl.textContent = mins >= 60 ? Math.floor(mins / 60) + 'h ' + (mins % 60) + 'm' : mins + 'm ' + Math.floor(secs % 60) + 's';
                }
            }
            if (espDetail) {
                espDetail.textContent = 'ESP32: ' + (mqtt.esp32Estado || 'sin estado') + (mqtt.topicTelemetria ? ' • ' + mqtt.topicTelemetria : '');
            }
            if (espBadge) {
                const online = String(mqtt.esp32Estado || '').toLowerCase() === 'online';
                espBadge.textContent = (mqtt.esp32Estado || 'N/A').toUpperCase();
                espBadge.className = online
                    ? 'px-2.5 py-1 text-[10px] font-mono font-bold bg-emerald-500/20 text-emerald-300 rounded border border-emerald-500/40'
                    : 'px-2.5 py-1 text-[10px] font-mono font-bold bg-amber-500/20 text-amber-300 rounded border border-amber-500/40';
            }
        } catch (_err) {
            const topDot = document.getElementById('login-top-dot');
            const topText = document.getElementById('login-top-text');
            const mqttText = document.getElementById('login-mqtt-text');
            if (topDot) topDot.className = 'w-2 h-2 rounded-full bg-rose-500';
            if (topText) topText.textContent = 'API Sin Conexión';
            if (mqttText) mqttText.textContent = 'BACKEND NO DISPONIBLE';
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (window.location.hash === '#register') {
            switchAuthTab('register');
        }

        loadLoginHealthStatus();

        const loginForm = document.getElementById('auth-login-form');
        const errorBox = document.getElementById('login-error-box');
        const submitBtn = document.getElementById('login-submit-btn');

        // Mostrar aviso claro si el usuario fue redirigido por expiración de token JWT.
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('expired') === '1' && errorBox) {
            errorBox.textContent = 'Tu sesión expiró por seguridad. Inicia sesión nuevamente.';
            errorBox.classList.remove('hidden');
            if (window.history && typeof window.history.replaceState === 'function') {
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        }

        if (loginForm) {
            loginForm.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (errorBox) {
                    errorBox.classList.add('hidden');
                    errorBox.textContent = '';
                }

                const email = (document.getElementById('login-email').value || '').trim();
                const password = document.getElementById('login-pass').value || '';

                if (!email || !password) {
                    if (errorBox) {
                        errorBox.textContent = 'Ingresa correo electrónico y contraseña.';
                        errorBox.classList.remove('hidden');
                    }
                    return;
                }

                submitBtn.disabled = true;
                try {
                    const data = await window.AgroPulseAPI.request('/auth/login', {
                        method: 'POST',
                        body: { email: email, password: password }
                    });

                    window.AgroPulseAPI.setSession({
                        id: data.id || null,
                        token: data.token,
                        name: data.name || email,
                        role: data.role || 'Operador',
                        email: email,
                        faculty: data.faculty || null
                    });

                    window.location.href = 'dashboard.php';
                } catch (err) {
                    const msg = (err && err.message) ? err.message : 'No se pudo iniciar sesión. Verifica tus credenciales.';
                    if (errorBox) {
                        errorBox.textContent = msg;
                        errorBox.classList.remove('hidden');
                    }
                    if (typeof showNotification === 'function') {
                        showNotification(msg, 'error');
                    }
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

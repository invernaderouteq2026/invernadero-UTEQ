<?php
/**
 * ============================================================================
 * ARCHIVO: includes/topbar.php
 * PROPÓSITO: Barra superior horizontal compartida en todas las vistas de gestión.
 *            Exhibe la zona agronómica seleccionada, los indicadores de enlace
 *            en tiempo real (Latencia, Broker MQTT) y el perfil del usuario activo.
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT
 * ============================================================================
 */
?>
<!-- Barra Superior de Diagnóstico y Estado en Vivo (Responsive móvil + escritorio) -->
<header class="bg-white border-b border-slate-200 px-3 sm:px-6 py-2.5 sm:py-3 flex items-center justify-between gap-2 sm:gap-4 shrink-0 shadow-xs sticky top-0 z-30">
    
    <!-- Menú Móvil + Zona de Monitoreo Activa y Beacon de Red -->
    <div class="flex items-center gap-2 sm:gap-4 lg:gap-6 min-w-0">
        <!-- Botón Hamburguesa (solo móvil y tablet < lg) -->
        <button type="button" onclick="toggleMobileSidebar()" aria-label="Abrir menú de navegación" class="lg:hidden p-2 -ml-1 rounded-lg text-slate-600 hover:text-slate-900 hover:bg-slate-100 border border-slate-200 shrink-0 transition-colors">
            <i data-lucide="menu" class="w-4 h-4"></i>
        </button>

        <!-- Identificador de la Zona Agrícola -->
        <div class="flex items-center gap-1.5 sm:gap-2 text-slate-800 font-semibold text-xs bg-slate-100 px-2.5 sm:px-3 py-1.5 rounded-lg border border-slate-200 min-w-0">
            <i data-lucide="map-pin" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
            <span id="topbar-zone-label" class="truncate max-w-[130px] sm:max-w-[200px] md:max-w-none">Invernadero Albahaca 01</span>
        </div>

        <!-- Indicadores de Enlace Telemétrico (colapsables según ancho de pantalla) -->
        <div class="flex items-center gap-2 sm:gap-4 text-xs font-medium text-slate-600 shrink-0">
            <!-- Estado General del Enlace -->
            <div class="flex items-center gap-1.5" id="topbar-health-badge">
                <span id="topbar-link-dot" class="w-2 h-2 rounded-full bg-slate-400 shrink-0"></span>
                <span id="topbar-link-text" class="hidden sm:inline font-semibold text-slate-700">Verificando...</span>
            </div>
            
            <span class="hidden md:inline text-slate-300">|</span>

            <!-- Latencia del API / BD -->
            <div class="hidden md:flex items-center gap-1.5 font-mono text-[11px] text-slate-500">
                <i data-lucide="zap" class="w-3 h-3 text-amber-500"></i>
                <span>Latencia: <strong id="topbar-latency-text" class="text-slate-700">--</strong></span>
            </div>

            <span class="hidden xl:inline text-slate-300">|</span>

            <!-- Estado del Broker MQTT -->
            <div class="hidden xl:flex items-center gap-1.5 text-[11px]">
                <i data-lucide="radio" class="w-3 h-3 text-slate-400" id="topbar-mqtt-icon"></i>
                <span>MQTT: <strong id="topbar-mqtt-text" class="text-slate-700">--</strong></span>
            </div>
        </div>
    </div>

    <!-- Perfil del Operador y Alertas del Sistema -->
    <div class="flex items-center gap-2 sm:gap-4 shrink-0">
        <!-- Campana de Notificaciones con Badge de Alertas Pendientes -->
        <div class="relative cursor-pointer hover:opacity-80 transition-opacity" onclick="window.location.href='historico.php?filtro=alertas';">
            <button type="button" aria-label="Notificaciones" class="p-1.5 text-slate-500 hover:text-slate-700 rounded-full hover:bg-slate-100 relative">
                <i data-lucide="bell" class="w-4 h-4"></i>
                <!-- Badge de alerta -->
                <span id="topbar-alert-badge" class="hidden absolute top-0.5 right-0.5 w-4 h-4 bg-rose-500 text-white text-[9px] font-bold rounded-full flex items-center justify-center border-2 border-white">
                    0
                </span>
            </button>
        </div>

        <span class="hidden sm:inline-block h-5 w-px bg-slate-200"></span>

        <!-- Ficha de Usuario -->
        <div class="flex items-center gap-2 sm:gap-3">
            <div class="hidden sm:block text-right">
                <p id="topbar-user-name" class="text-xs font-bold text-slate-800 leading-tight">Operador</p>
                <p id="topbar-user-role" class="text-[10px] text-emerald-600 font-semibold tracking-wide">Sesión Equipo</p>
            </div>
            <!-- Avatar con Iniciales y Borde Temático -->
            <div id="topbar-user-avatar" class="w-8 h-8 rounded-full bg-emerald-100 border-2 border-emerald-500 flex items-center justify-center text-emerald-800 font-bold text-xs shadow-xs shrink-0">
                OP
            </div>
            <!-- Botón de Cerrar Sesión -->
            <button type="button" id="topbar-logout-btn" onclick="window.logoutAgroPulse && window.logoutAgroPulse()" title="Cerrar Sesión" class="px-2 sm:px-2.5 py-1.5 text-[11px] font-semibold text-rose-600 hover:text-rose-700 hover:bg-rose-50 rounded-lg border border-rose-200 flex items-center gap-1 transition-colors">
                <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                <span class="hidden sm:inline">Salir</span>
            </button>
        </div>
    </div>
</header>

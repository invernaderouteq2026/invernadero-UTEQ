/**
 * ============================================================================
 * ARCHIVO: assets/js/api-client.js
 * PROPÓSITO: Cliente HTTP centralizado, gestión de sesión JWT, modo Real/Demo,
 *            formateo seguro de lecturas y saneamiento anti-XSS para AgroPulse.
 * PROYECTO: AgroPulse - Telemetría Agronómica de Precisión IoT
 * ============================================================================
 */

(function (global) {
    'use strict';

    const STORAGE_KEYS = {
        API_URL: 'agropulse_api_url',
        SESSION: 'agropulse_session',
        MODE: 'agropulse_mode'
    };

    const EXPIRY_SKEW_MS = 10000;
    const MAX_TIMEOUT_MS = 2147483647;
    let expiryTimerId = null;
    let isHandlingExpiry = false;

    /**
     * Indica si la ruta actual corresponde a la pantalla de inicio de sesión.
     *
     * @returns {boolean}
     */
    function isLoginPage() {
        try {
            const path = (global.location && global.location.pathname) ? global.location.pathname.toLowerCase() : '';
            return path === '' || path === '/' || path.endsWith('/index.php') || path.endsWith('/login.php') || path === 'index.php' || path === 'login.php';
        } catch (_err) {
            return false;
        }
    }

    /**
     * Decodifica el claim `exp` de un JWT (Base64URL) y devuelve su marca de
     * tiempo en milisegundos, o null si el token no es un JWT con `exp`.
     *
     * @param {string|null|undefined} token Token JWT.
     * @returns {number|null} Timestamp de expiración en milisegundos.
     */
    function getTokenExpMs(token) {
        if (!token || typeof token !== 'string') return null;
        const parts = token.split('.');
        if (parts.length !== 3) return null;
        try {
            let base64 = parts[1].replace(/-/g, '+').replace(/_/g, '/');
            while (base64.length % 4 !== 0) base64 += '=';
            const decoded = global.atob ? global.atob(base64) : null;
            if (!decoded) return null;
            const payload = JSON.parse(decoded);
            if (!payload || typeof payload.exp !== 'number' || !Number.isFinite(payload.exp)) return null;
            return payload.exp * 1000;
        } catch (_err) {
            return null;
        }
    }

    /**
     * Determina si un token JWT ya caducó (aplicando un margen preventivo).
     *
     * @param {string|null|undefined} token Token JWT.
     * @param {number} [skewMs=10000] Margen de seguridad en milisegundos.
     * @returns {boolean}
     */
    function isTokenExpired(token, skewMs) {
        const expMs = getTokenExpMs(token);
        if (expMs === null) return false;
        const margin = typeof skewMs === 'number' ? skewMs : EXPIRY_SKEW_MS;
        return Date.now() >= (expMs - margin);
    }

    /**
     * Limpia el temporizador de expiración programado en memoria.
     */
    function clearExpiryTimer() {
        if (expiryTimerId !== null) {
            global.clearTimeout(expiryTimerId);
            expiryTimerId = null;
        }
    }

    /**
     * Cierra la sesión al detectarse un token caducado o HTTP 401 y redirige
     * una única vez a la pantalla de login con el indicador `?expired=1`.
     */
    function handleSessionExpired() {
        clearSession();
        if (isLoginPage() || isHandlingExpiry) return;
        isHandlingExpiry = true;
        try {
            global.location.href = 'index.php?expired=1';
        } catch (_err) {
            isHandlingExpiry = false;
        }
    }

    /**
     * Verifica la vigencia de la sesión actual y programa un cierre automático
     * exacto en cuanto el JWT llegue a su fecha `exp`.
     */
    function scheduleSessionExpiryCheck() {
        clearExpiryTimer();
        const session = getSession();
        if (!session || !session.token) return;

        const expMs = getTokenExpMs(session.token);
        if (expMs === null) return;

        const remainingMs = expMs - Date.now() - EXPIRY_SKEW_MS;
        if (remainingMs <= 0) {
            handleSessionExpired();
            return;
        }

        // Acotar el delay al límite de 32 bits de setTimeout y re-evaluar al vencer.
        const delay = Math.min(remainingMs, MAX_TIMEOUT_MS);
        expiryTimerId = global.setTimeout(() => {
            if (isTokenExpired(session.token)) {
                handleSessionExpired();
            } else {
                scheduleSessionExpiryCheck();
            }
        }, delay);
    }

    function normalizeUrl(url) {
        if (!url || typeof url !== 'string') return '';
        return url.trim().replace(/\/+$/, '');
    }

    function getDefaultBaseUrl() {
        const cfgUrl = global.AGROPULSE_CONFIG && global.AGROPULSE_CONFIG.apiUrl;
        return normalizeUrl(cfgUrl) || 'http://localhost:3000';
    }

    function getBaseUrl() {
        try {
            const stored = normalizeUrl(global.localStorage.getItem(STORAGE_KEYS.API_URL));
            return stored || getDefaultBaseUrl();
        } catch (_err) {
            return getDefaultBaseUrl();
        }
    }

    function setBaseUrl(url) {
        const clean = normalizeUrl(url);
        try {
            if (clean) {
                global.localStorage.setItem(STORAGE_KEYS.API_URL, clean);
            } else {
                global.localStorage.removeItem(STORAGE_KEYS.API_URL);
            }
        } catch (_err) {
            // Ignorar errores de almacenamiento restringido
        }
        return getBaseUrl();
    }

    function getSession() {
        try {
            const raw = global.localStorage.getItem(STORAGE_KEYS.SESSION);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            return parsed && typeof parsed === 'object' ? parsed : null;
        } catch (_err) {
            return null;
        }
    }

    function setSession(user) {
        try {
            if (!user || typeof user !== 'object') {
                global.localStorage.removeItem(STORAGE_KEYS.SESSION);
                clearExpiryTimer();
                return null;
            }
            global.localStorage.setItem(STORAGE_KEYS.SESSION, JSON.stringify(user));
            isHandlingExpiry = false;
            scheduleSessionExpiryCheck();
            return user;
        } catch (_err) {
            return null;
        }
    }

    function clearSession() {
        clearExpiryTimer();
        try {
            global.localStorage.removeItem(STORAGE_KEYS.SESSION);
        } catch (_err) {
            // Ignorar errores de almacenamiento
        }
    }

    function getMode() {
        try {
            const mode = global.localStorage.getItem(STORAGE_KEYS.MODE);
            return mode === 'demo' ? 'demo' : 'real';
        } catch (_err) {
            return 'real';
        }
    }

    function setMode(mode) {
        const normalized = mode === 'demo' ? 'demo' : 'real';
        try {
            global.localStorage.setItem(STORAGE_KEYS.MODE, normalized);
        } catch (_err) {
            // Ignorar errores de almacenamiento
        }
        return normalized;
    }

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fmt(value, decimals) {
        if (value === null || value === undefined || value === '') return '--';
        const num = Number(value);
        if (Number.isNaN(num) || !Number.isFinite(num)) return '--';
        const places = typeof decimals === 'number' && Number.isInteger(decimals) && decimals >= 0
            ? decimals
            : 1;
        return num.toFixed(places);
    }

    async function request(path, options) {
        const opts = Object.assign({}, options || {});
        const baseUrl = getBaseUrl();
        const normalizedPath = path && path.startsWith('/') ? path : '/' + (path || '');
        const url = baseUrl + normalizedPath;

        const headers = Object.assign({}, opts.headers || {});
        const isAuthLogin = normalizedPath === '/auth/login' || normalizedPath.startsWith('/auth/login?');
        const session = getSession();

        // Si el usuario tenía sesión con JWT vencido, cerrar sesión antes de enviar la petición.
        if (!isAuthLogin && session && session.token) {
            if (isTokenExpired(session.token)) {
                handleSessionExpired();
                const expErr = new Error('Sesión expirada. Inicia sesión nuevamente.');
                expErr.status = 401;
                throw expErr;
            }
            if (!headers.Authorization && !headers.authorization) {
                headers.Authorization = 'Bearer ' + session.token;
            }
        }

        if (opts.body !== undefined && opts.body !== null && !(opts.body instanceof FormData)) {
            if (!headers['Content-Type'] && !headers['content-type']) {
                headers['Content-Type'] = 'application/json';
            }
            if (typeof opts.body !== 'string') {
                opts.body = JSON.stringify(opts.body);
            }
        }

        opts.headers = headers;

        const response = await global.fetch(url, opts);

        // Si el servidor rechaza el token con HTTP 401 fuera del login, cerrar sesión automáticamente.
        if (response.status === 401 && !isAuthLogin && session && session.token) {
            handleSessionExpired();
            const unauthErr = new Error('Sesión expirada. Inicia sesión nuevamente.');
            unauthErr.status = 401;
            throw unauthErr;
        }

        if (response.status === 204) {
            return null;
        }

        const contentType = response.headers.get('content-type') || '';
        let payload = null;

        if (contentType.includes('application/json')) {
            try {
                payload = await response.json();
            } catch (_err) {
                payload = null;
            }
        } else {
            const text = await response.text();
            if (text) {
                try {
                    payload = JSON.parse(text);
                } catch (_err) {
                    payload = { message: text };
                }
            }
        }

        if (!response.ok) {
            const errorMessage =
                (payload && (payload.message || payload.error)) ||
                ('Error HTTP ' + response.status + ' al consultar ' + normalizedPath);
            const error = new Error(errorMessage);
            error.status = response.status;
            error.payload = payload;
            throw error;
        }

        if (payload && payload.status === 'error') {
            const error = new Error(payload.message || 'Error en la respuesta del servidor');
            error.status = response.status;
            error.payload = payload;
            throw error;
        }

        return payload;
    }

    // Verificar vigencia del token al cargar el script y al regresar a la pestaña.
    scheduleSessionExpiryCheck();
    if (typeof global.addEventListener === 'function') {
        global.addEventListener('focus', scheduleSessionExpiryCheck);
    }
    if (global.document && typeof global.document.addEventListener === 'function') {
        global.document.addEventListener('visibilitychange', () => {
            if (!global.document.hidden) {
                scheduleSessionExpiryCheck();
            }
        });
    }

    global.AgroPulseAPI = {
        getBaseUrl: getBaseUrl,
        setBaseUrl: setBaseUrl,
        getSession: getSession,
        setSession: setSession,
        clearSession: clearSession,
        getTokenExpMs: getTokenExpMs,
        isTokenExpired: isTokenExpired,
        handleSessionExpired: handleSessionExpired,
        getMode: getMode,
        setMode: setMode,
        escapeHtml: escapeHtml,
        fmt: fmt,
        request: request
    };
})(window);

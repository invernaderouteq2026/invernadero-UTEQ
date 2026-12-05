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
                return null;
            }
            global.localStorage.setItem(STORAGE_KEYS.SESSION, JSON.stringify(user));
            return user;
        } catch (_err) {
            return null;
        }
    }

    function clearSession() {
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
        const session = getSession();
        if (session && session.token && !headers.Authorization && !headers.authorization) {
            headers.Authorization = 'Bearer ' + session.token;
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

    global.AgroPulseAPI = {
        getBaseUrl: getBaseUrl,
        setBaseUrl: setBaseUrl,
        getSession: getSession,
        setSession: setSession,
        clearSession: clearSession,
        getMode: getMode,
        setMode: setMode,
        escapeHtml: escapeHtml,
        fmt: fmt,
        request: request
    };
})(window);

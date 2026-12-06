// Cliente HTTP opcional para comunicarse con la API Backend en Railway (sin credenciales hardcodeadas).
// Toma API_BASE_URL, API_EMAIL y API_PASSWORD desde variables de entorno (ver .env.example).
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { cargarConfig } from './config.js';

export function crearClienteApi({
  baseUrl = process.env.API_BASE_URL || 'https://invernadero-uteq-production.up.railway.app',
  email = process.env.API_EMAIL,
  password = process.env.API_PASSWORD,
} = {}) {
  const apiUrl = baseUrl.replace(/\/+$/, '');
  let token = null;

  async function health() {
    const res = await fetch(`${apiUrl}/health`, { signal: AbortSignal.timeout(10_000) });
    if (!res.ok) throw new Error(`GET /health respondió HTTP ${res.status}`);
    return res.json();
  }

  async function autenticar() {
    if (!email || !password) {
      throw new Error('Faltan API_EMAIL y/o API_PASSWORD en las variables de entorno.');
    }
    const res = await fetch(`${apiUrl}/auth/login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password }),
      signal: AbortSignal.timeout(10_000),
    });
    if (!res.ok) throw new Error(`POST /auth/login respondió HTTP ${res.status}`);
    const data = await res.json();
    if (!data?.token) throw new Error('La respuesta de /auth/login no incluyó token JWT.');
    token = data.token;
    return data;
  }

  async function obtenerTelemetriaViva() {
    if (!token) await autenticar();
    const res = await fetch(`${apiUrl}/api/v1/telemetry/live`, {
      headers: { Authorization: `Bearer ${token}` },
      signal: AbortSignal.timeout(10_000),
    });
    if (!res.ok) throw new Error(`GET /api/v1/telemetry/live respondió HTTP ${res.status}`);
    return res.json();
  }

  return { apiUrl, health, autenticar, obtenerTelemetriaViva };
}

const esPrincipal =
  process.argv[1] &&
  resolve(fileURLToPath(import.meta.url)).toLowerCase() === resolve(process.argv[1]).toLowerCase();

if (esPrincipal) {
  const cfg = cargarConfig({ skipDotEnv: false });
  const api = crearClienteApi({
    baseUrl: cfg.apiBaseUrl,
    email: cfg.apiEmail,
    password: cfg.apiPassword,
  });
  const salud = await api.health();
  console.log(`[api-cliente] /health OK (${api.apiUrl}) -> db.ok=${salud?.db?.ok}, mqtt.conectado=${salud?.mqtt?.conectado}`);
  if (cfg.apiEmail && cfg.apiPassword) {
    await api.autenticar();
    const live = await api.obtenerTelemetriaViva();
    console.log(`[api-cliente] /auth/login + /api/v1/telemetry/live OK (status=${live?.status ?? 'ok'})`);
  } else {
    console.log('[api-cliente] API_EMAIL/API_PASSWORD no definidas; solo se verificó /health.');
  }
}

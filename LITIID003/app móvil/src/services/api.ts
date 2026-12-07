/**
 * Capa de datos de todos los módulos.
 *
 * - Sin EXPO_PUBLIC_API_URL → devuelve datos simulados (útil con Expo Go y en clase).
 * - Con EXPO_PUBLIC_API_URL → llama al backend NestJS/Supabase.
 *   Las rutas marcadas con TODO son propuestas: ajústalas a las que defina el equipo.
 */
import { buildDetailFromSensor, mockSensorDetail, mockSensors } from '../data/mockSensors';
import {
  activitySummary,
  beds,
  greenhouseInfo,
  mockActivities,
  mockActuators,
  mockNetwork,
  mockNotifications,
  mockUser,
} from '../data/mockModules';
import type { Sensor, SensorDetail } from '../types/sensors';
import type { ChartRange } from '../types/home';
import type { ActuatorsOverview, FanLevel } from '../types/actuators';
import type { Activity, ActivitySummary, NewActivityDraft } from '../types/activities';
import type { AppNotification } from '../types/notifications';
import type { GreenhouseInfo, UserProfile } from '../types/profile';
import type { NetworkStatus } from '../types/network';

export const API_URL = process.env.EXPO_PUBLIC_API_URL;
export const isDemo = !API_URL;

const delay = (ms = 250) => new Promise((r) => setTimeout(r, ms));

let authToken: string | null = null;

export const setAuthToken = (token: string | null) => {
  authToken = token;
};

export const getAuthToken = () => authToken;

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const res = await fetch(`${API_URL}${path}`, {
    ...init,
    headers: {
      'Content-Type': 'application/json',
      ...(authToken ? { Authorization: `Bearer ${authToken}` } : {}),
      ...(init?.headers ?? {}),
    },
  });
  if (!res.ok) throw new Error(`HTTP ${res.status} en ${path}`);
  return (res.status === 204 ? undefined : await res.json()) as T;
}

/** Devuelve el mock en modo demo o ejecuta la petición real. */
async function demoOr<T>(mock: T | (() => T), real: () => Promise<T>): Promise<T> {
  if (isDemo) {
    await delay();
    return typeof mock === 'function' ? (mock as () => T)() : mock;
  }
  return real();
}

/* ── Auth ── */
export const login = (email: string, password: string) =>
  demoOr<UserProfile>(mockUser, () =>
    request('/auth/login', { method: 'POST', body: JSON.stringify({ email, password }) }), // TODO
  );

/* ── Sensores ── */
export const getSensors = () => demoOr<Sensor[]>(mockSensors, () => request('/dispositivos'));

export const getSensorDetail = (id: string, range: ChartRange = '24h') =>
  demoOr<SensorDetail>(
    () => {
      const known = mockSensorDetail[id];
      const base = known ?? buildDetailFromSensor(mockSensors.find((x) => x.id === id) ?? mockSensors[0]);
      const xLabelsByRange: Record<ChartRange, string[]> = {
        '1h': ['11:00', '11:20', '11:40', 'Ahora'],
        '6h': ['06:00', '08:00', '10:00', 'Ahora'],
        '24h': ['00:00', '06:00', '12:00', '18:00', 'Ahora'],
        '7d': ['Lun', 'Mié', 'Vie', 'Ahora'],
      };
      return {
        ...base,
        stats: base.stats.map((st, idx) => (idx === 1 ? { ...st, caption: `Periodo ${range}` } : st)),
        history: { ...base.history, xLabels: xLabelsByRange[range] },
      };
    },
    () => request(`/dispositivos/${encodeURIComponent(id)}/detalle?rango=${encodeURIComponent(range)}`),
  );

export const saveThresholds = (sensorId: string, min: number, max: number) =>
  demoOr<void>(undefined, () =>
    request(`/umbrales/${sensorId}`, { method: 'PUT', body: JSON.stringify({ min, max }) }), // TODO
  );

export const calibrateSensor = (sensorId: string) =>
  demoOr<void>(undefined, () => request(`/dispositivos/${sensorId}/calibrar`, { method: 'POST' })); // TODO

/**
 * Escapa un valor de celda CSV según RFC 4180 y previene inyección de fórmulas
 * en cadenas no numéricas.
 *
 * @param {string | number | null | undefined} value Valor a serializar.
 * @returns {string} Celda escapada para archivo CSV.
 */
function escapeCsvCell(value: string | number | null | undefined): string {
  if (value === null || value === undefined) return '';
  let str = String(value);
  if (typeof value !== 'number' && /^[=+\-@]/.test(str) && Number.isNaN(Number(str))) {
    str = `'${str}`;
  }
  return /[",\r\n]/.test(str) ? `"${str.replace(/"/g, '""')}"` : str;
}

/**
 * Construye un CSV localmente a partir del detalle ya cargado en pantalla.
 * Se usa en Modo Demo o como respaldo si el backend desplegado aún no expone
 * el endpoint GET /mediciones/export.
 *
 * @param {SensorDetail} detail Ficha de detalle del sensor con su histórico.
 * @returns {string} Contenido CSV en formato UTF-8.
 */
function buildCsvFromDetail(detail: SensorDetail): string {
  const header = ['sensor_id', 'titulo', 'unidad', 'etiqueta_tiempo', 'valor'];
  const rows = [header.join(',')];
  for (const pt of detail.history.points) {
    rows.push(
      [
        escapeCsvCell(detail.id),
        escapeCsvCell(detail.title),
        escapeCsvCell(detail.history.unit || detail.unit),
        escapeCsvCell(pt.label),
        escapeCsvCell(pt.value),
      ].join(','),
    );
  }
  return rows.join('\n');
}

/**
 * Descarga el reporte CSV de mediciones históricas de un sensor.
 * En Modo Real consulta GET /mediciones/export?sensor=<id>&rango=<range>; si
 * el servidor devuelve 404 (versión anterior sin endpoint) o en Modo Demo,
 * genera el CSV localmente con la serie cargada.
 *
 * @param {string} sensorId Código del sensor (ej. SENS-ENV-01).
 * @param {ChartRange} range Ventana temporal seleccionada (1h | 6h | 24h | 7d).
 * @param {SensorDetail} [fallbackDetail] Ficha local de respaldo.
 * @returns {Promise<{ filename: string; csv: string; source: 'api' | 'local' }>}
 */
export async function exportSensorCsv(
  sensorId: string,
  range: ChartRange,
  fallbackDetail?: SensorDetail,
): Promise<{ filename: string; csv: string; source: 'api' | 'local' }> {
  const safeId = sensorId.replace(/[^A-Za-z0-9_-]/g, '_');
  const filename = `mediciones_${safeId}_${range}.csv`;

  if (isDemo) {
    await delay();
    if (!fallbackDetail) throw new Error('No hay datos cargados del sensor para exportar.');
    return { filename, csv: buildCsvFromDetail(fallbackDetail), source: 'local' };
  }

  const path = `/mediciones/export?sensor=${encodeURIComponent(sensorId)}&rango=${encodeURIComponent(range)}`;
  const res = await fetch(`${API_URL}${path}`, {
    headers: {
      Accept: 'text/csv, text/plain',
      ...(authToken ? { Authorization: `Bearer ${authToken}` } : {}),
    },
  });

  if (res.ok) {
    const csv = await res.text();
    if (!csv.trim()) throw new Error('El servidor devolvió un CSV vacío para el rango seleccionado.');
    return { filename, csv, source: 'api' };
  }

  // Respaldo compatible si el servidor en producción aún no tiene desplegado /mediciones/export.
  if (res.status === 404 && fallbackDetail) {
    return { filename, csv: buildCsvFromDetail(fallbackDetail), source: 'local' };
  }

  throw new Error(`HTTP ${res.status} al exportar CSV en ${path}`);
}

/* ── Actuadores ── */
export const getActuators = () =>
  demoOr<ActuatorsOverview>(mockActuators, () => request('/actuadores'));

export const setActuatorPower = (id: string, on: boolean) =>
  demoOr<void>(undefined, () =>
    request(`/actuadores/${id}`, { method: 'PATCH', body: JSON.stringify({ encendido: on }) }),
  );

export const setLightPwm = (id: string, pwm: number) =>
  demoOr<void>(undefined, () =>
    request(`/actuadores/${id}`, { method: 'PATCH', body: JSON.stringify({ pwm }) }),
  );

export const setFanLevel = (id: string, level: FanLevel) =>
  demoOr<void>(undefined, () =>
    request(`/actuadores/${id}`, { method: 'PATCH', body: JSON.stringify({ nivel: level }) }),
  );

export const killSwitch = () =>
  demoOr<void>(undefined, () => request('/actuadores/detener-todo', { method: 'POST' })); // TODO

/* ── Actividades ── */
export const getActivities = () =>
  demoOr<{ summary: ActivitySummary; items: Activity[] }>(
    () => ({ summary: activitySummary, items: [...mockActivities] }),
    () => request('/actividades'), // TODO
  );

const TYPE_META: Record<NewActivityDraft['type'], { icon: Activity['icon']; title: string }> = {
  riego: { icon: 'water-outline', title: 'Riego' },
  inspeccion: { icon: 'magnify', title: 'Inspección' },
  medicion: { icon: 'ruler', title: 'Medición' },
  fertilizacion: { icon: 'flask-outline', title: 'Fertilización' },
  mantenimiento: { icon: 'wrench-outline', title: 'Mantenimiento' },
};

export const createActivity = (draft: NewActivityDraft) =>
  demoOr<void>(
    () => {
      // En modo demo la agregamos al inicio de la lista simulada.
      const bed = beds.find((b) => b.id === draft.bedId)?.label ?? '';
      const meta = TYPE_META[draft.type];
      mockActivities.unshift({
        id: `local-${Date.now()}`,
        type: draft.type,
        icon: meta.icon,
        location: bed.toUpperCase(),
        when: draft.date.toLocaleString('es-MX', { dateStyle: 'medium', timeStyle: 'short' }),
        status: 'pendiente',
        title: `${meta.title}: ${draft.description.slice(0, 60)}`,
        description: draft.observations || draft.description,
        assignee: draft.responsible,
      });
    },
    () => request('/actividades', { method: 'POST', body: JSON.stringify(draft) }),
  );

/**
 * Marca una actividad como completada tanto en Modo Demo como contra
 * PATCH /actividades/:id en el backend.
 *
 * @param {string} id Identificador de la actividad.
 * @returns {Promise<void>}
 */
export const completeActivity = (id: string) =>
  demoOr<void>(
    () => {
      const idx = mockActivities.findIndex((a) => a.id === id);
      if (idx >= 0) mockActivities[idx] = { ...mockActivities[idx], status: 'completada' };
    },
    () => request(`/actividades/${encodeURIComponent(id)}`, { method: 'PATCH', body: JSON.stringify({ status: 'completada' }) }),
  );

/* ── Notificaciones ── */
/** Determina si una notificación corresponde al sensor oculto DS18B20 / SENS-TEMP-S01. */
const isHiddenSoilTempAlert = (n: AppNotification): boolean => {
  const txt = [n.sensorId, n.title, n.body, n.footer].map((v) => String(v ?? '').toUpperCase()).join(' ');
  return txt.includes('SENS-TEMP-S01') || txt.includes('DS18B20');
};

export const getNotifications = () =>
  demoOr<AppNotification[]>(mockNotifications, async () => {
    const list = await request<AppNotification[]>('/alertas');
    return Array.isArray(list) ? list.filter((n) => !isHiddenSoilTempAlert(n)) : [];
  });

/* ── Perfil ── */
export const getGreenhouseInfo = () =>
  demoOr<GreenhouseInfo>(greenhouseInfo, () => request('/invernaderos/actual')); // TODO

/* ── Red ESP32 ── */
export const getNetworkStatus = () =>
  demoOr<NetworkStatus>(mockNetwork, () => request('/red/estado')); // TODO

/** Mide el tiempo de ida y vuelta al gateway. */
export async function pingGateway(url: string): Promise<number> {
  if (isDemo) {
    await delay(400);
    return 12 + Math.round(Math.random() * 20);
  }
  const t0 = Date.now();
  await fetch(url, { method: 'HEAD' });
  return Date.now() - t0;
}

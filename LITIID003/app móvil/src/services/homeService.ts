import { mockHome, mockSeries } from '../data/mockHome';
import { getAuthToken, isTokenExpired, notifyUnauthorized } from './api';
import type { Actuator, ActuatorsOverview } from '../types/actuators';
import type { ChartRange, ChartSeries, ChartVariable, HomeData } from '../types/home';
import type { NetworkStatus } from '../types/network';
import type { AppNotification } from '../types/notifications';
import type { GreenhouseInfo } from '../types/profile';
import type { Sensor } from '../types/sensors';

/**
 * URL del backend (NestJS + Supabase). Define EXPO_PUBLIC_API_URL en tu .env,
 * p. ej. EXPO_PUBLIC_API_URL=https://litiid003-backend.up.railway.app
 * Si no está definida, la pantalla funciona con datos simulados.
 */
const API_URL = process.env.EXPO_PUBLIC_API_URL;

async function get<T>(path: string): Promise<T> {
  const token = getAuthToken();
  if (token && isTokenExpired(token)) {
    notifyUnauthorized();
    throw new Error('Sesión expirada. Inicia sesión nuevamente.');
  }
  const res = await fetch(`${API_URL}${path}`, {
    headers: token ? { Authorization: `Bearer ${token}` } : undefined,
  });
  if (res.status === 401) {
    notifyUnauthorized();
    throw new Error('Sesión expirada. Inicia sesión nuevamente.');
  }
  if (!res.ok) throw new Error(`HTTP ${res.status} en ${path}`);
  return res.json() as Promise<T>;
}

export async function fetchHome(): Promise<HomeData> {
  if (!API_URL) return mockHome;

  const [actualRes, devicesRes, actuatorsRes, alertsRes, networkRes, greenhouseRes] = await Promise.allSettled([
    get<Record<string, number | string | null | undefined>>('/mediciones/actual'),
    get<Sensor[]>('/dispositivos'),
    get<ActuatorsOverview | Actuator[]>('/actuadores'),
    get<AppNotification[]>('/alertas'),
    get<NetworkStatus>('/red/estado'),
    get<GreenhouseInfo>('/invernaderos/actual'),
  ]);

  const actual = actualRes.status === 'fulfilled' && actualRes.value ? actualRes.value : {};
  const devices = devicesRes.status === 'fulfilled' && Array.isArray(devicesRes.value) ? devicesRes.value : [];
  const actuatorList =
    actuatorsRes.status === 'fulfilled' && actuatorsRes.value
      ? Array.isArray(actuatorsRes.value)
        ? actuatorsRes.value
        : (actuatorsRes.value.actuators ?? [])
      : [];
  const rawAlerts = alertsRes.status === 'fulfilled' && Array.isArray(alertsRes.value) ? alertsRes.value : [];
  // Ocultar alertas del sensor DS18B20 / SENS-TEMP-S01 de los contadores de Inicio.
  const alerts = rawAlerts.filter((a) => {
    const txt = [a.sensorId, a.title, a.body, a.footer].map((v) => String(v ?? '').toUpperCase()).join(' ');
    return !txt.includes('SENS-TEMP-S01') && !txt.includes('DS18B20');
  });
  const red = networkRes.status === 'fulfilled' ? networkRes.value : undefined;
  const gh = greenhouseRes.status === 'fulfilled' ? greenhouseRes.value : undefined;

  // Excluir temperatura del suelo (SENS-TEMP-S01) de los contadores visibles en Inicio.
  const visibleDevices = devices.filter((s) => s.id !== 'SENS-TEMP-S01');
  const tankSensor = visibleDevices.find((s) => s.id === 'SENS-TANK-01');
  const rawTank = tankSensor?.value;
  const hasValidTank = rawTank != null && String(rawTank).trim() !== '' && String(rawTank).trim() !== '--';
  const tankNumeric = hasValidTank ? Number(String(rawTank).replace(/,/g, '')) : NaN;
  const tankStatus =
    tankSensor?.status ??
    (!Number.isNaN(tankNumeric)
      ? tankNumeric <= 15
        ? 'critical'
        : tankNumeric <= 30
          ? 'warning'
          : 'normal'
      : mockHome.tank.status);

  const sensorsTotal = devicesRes.status === 'fulfilled' ? visibleDevices.length : 0;
  const sensorsOnline = devicesRes.status === 'fulfilled' ? visibleDevices.filter((s) => s.online).length : 0;
  const unreadCount = alerts.filter((a) => !a.read).length;
  const deviceAlertCount = visibleDevices.filter((s) => s.status !== 'normal').length;
  const preventiveAlerts = alertsRes.status === 'fulfilled' ? unreadCount : deviceAlertCount;

  const bomba = actuatorList.find((a) => a.id === 'bomba_riego' || a.kind === 'pump');
  const connected = Boolean(red?.synced ?? red?.cloudSync);
  const speciesNames = gh?.species?.map((s) => s.common).filter(Boolean).join(', ');

  return {
    ...mockHome,
    greenhouseName: gh?.project || mockHome.greenhouseName,
    subtitle: speciesNames ? `UTEQ • ${speciesNames}` : mockHome.subtitle,
    connected,
    unreadNotifications: alertsRes.status === 'fulfilled' ? unreadCount : 0,
    hero: {
      ...mockHome.hero,
      description: speciesNames ? `Monitoreo de ${speciesNames}` : mockHome.hero.description,
      device: gh?.network || mockHome.hero.device,
    },
    status: {
      ...mockHome.status,
      sensorsOnline,
      sensorsTotal,
      preventiveAlerts,
    },
    metrics: mockHome.metrics.map((m) => {
      const raw = actual[m.id];
      return {
        ...m,
        value: raw == null ? '--' : String(raw),
      };
    }),
    tank: {
      ...mockHome.tank,
      value: hasValidTank ? String(rawTank) : '--',
      unit: tankSensor?.unit || mockHome.tank.unit,
      status: tankStatus,
    },
    manualIrrigation: {
      ...mockHome.manualIrrigation,
      active: Boolean(bomba?.on),
    },
  };
}

export async function fetchSeries(variable: ChartVariable, range: ChartRange): Promise<ChartSeries> {
  if (!API_URL) return mockSeries(variable, range);
  return get<ChartSeries>(`/mediciones/historico?variable=${variable}&rango=${range}`);
}

export async function toggleManualIrrigation(active: boolean): Promise<void> {
  if (!API_URL) return;
  const token = getAuthToken();
  if (token && isTokenExpired(token)) {
    notifyUnauthorized();
    throw new Error('Sesión expirada. Inicia sesión nuevamente.');
  }
  const res = await fetch(`${API_URL}/actuadores/riego-manual`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
    },
    body: JSON.stringify({ activo: active }),
  });
  if (res.status === 401) {
    notifyUnauthorized();
    throw new Error('Sesión expirada. Inicia sesión nuevamente.');
  }
  if (!res.ok) throw new Error(`HTTP ${res.status} en /actuadores/riego-manual`);
}

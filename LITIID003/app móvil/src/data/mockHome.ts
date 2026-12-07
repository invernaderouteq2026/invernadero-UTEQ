import type { ChartRange, ChartSeries, ChartVariable, HomeData } from '../types/home';

export const mockHome: HomeData = {
  greenhouseName: 'Invernadero Inteligente',
  subtitle: 'UTEQ • Albahaca (Zonas 1–3)',
  connected: true,
  unreadNotifications: 2,
  avatarUrl: undefined, // URL de la foto del usuario
  hero: {
    lot: 'Lote Experimental A-1',
    updatedAt: 'Hoy 10:42 AM',
    title: '¡Hola! Bienvenido al invernadero',
    description: 'Monitoreo de cultivo de Albahaca • Zonas 1, 2 y 3',
    device: 'Prototipo activo • ESP32 Gateway (Telemetría en vivo)',
  },
  status: {
    condition: 'Condición Óptima',
    cycle: 'Ciclo fotosintético diurno',
    sensorsOnline: 5,
    sensorsTotal: 5,
    preventiveAlerts: 1,
    lastReadingMinutes: 2,
    message: {
      text: 'Microclima estable para desarrollo foliar. Próximo ciclo de riego programado para las ',
      highlight: '16:00 hrs',
      suffix: ' en Zona 2 (Albahaca).',
    },
  },
  zoneLabel: 'Zonas 1 - 3',
  metrics: [
    {
      id: 'temp',
      label: 'Temp. Ambiente',
      value: '24.2',
      unit: '°C',
      icon: 'thermometer',
      status: 'normal',
      footnote: { icon: 'trending-up', text: '+0.4°C vs 1h' },
    },
    {
      id: 'hum-aire',
      label: 'Humedad Aire',
      value: '62',
      unit: '%',
      icon: 'water-outline',
      status: 'normal',
      footnote: { icon: 'trending-down', text: '-2% vs 1h' },
    },
    {
      id: 'hum-suelo',
      label: 'Humedad Suelo',
      value: '68',
      unit: '%',
      icon: 'cup-outline',
      status: 'warning',
      footnote: { icon: 'alert-outline', text: 'Min: 65% Albahaca', tone: 'danger' },
    },
    {
      id: 'luz',
      label: 'Intensidad Luz',
      value: '18.5k',
      unit: 'lx',
      icon: 'white-balance-sunny',
      status: 'normal',
      footnote: { icon: 'weather-sunset-up', text: 'PAR 450 µmol' },
    },
  ],
  tank: {
    label: 'Nivel del Tanque',
    sensor: 'Ultrasónico HC-SR04 • Tanque principal',
    value: '78',
    unit: '%',
    status: 'normal',
  },
  manualIrrigation: {
    title: 'Riego Manual Auxiliar',
    valve: 'Válvula solenoide 2 • Zona 2 (Albahaca)',
    active: false,
  },
};

const temp6h = [17.6, 18.4, 19.3, 20.3, 21.0, 21.4, 21.3, 21.0, 21.1, 21.9, 23.2, 24.2, 23.8, 23.4];

const META: Record<ChartVariable, { unit: string; min: number; max: number; sensor: string; base: number[] }> = {
  temperatura: { unit: '°C', min: 18, max: 25, sensor: 'Aire (DHT22)', base: temp6h },
  humedad: { unit: '%', min: 50, max: 70, sensor: 'Humedad Aire (DHT22)', base: temp6h.map((t) => 90 - t * 1.2) },
  suelo: { unit: '%', min: 35, max: 75, sensor: 'Suelo (Promedio Zonas 1–3)', base: [62, 61.5, 61, 60.4, 59.8, 59.1, 58.6, 58.2, 57.9, 58.4, 59.0, 58.6, 58.2, 58.0] },
  luz: { unit: 'klx', min: 2, max: 15, sensor: 'Iluminancia (BH1750)', base: temp6h.map((t) => Math.max(0.5, (t - 16) * 1.8)) },
  tanque: { unit: '%', min: 15, max: 100, sensor: 'Tanque (HC-SR04)', base: [82, 82, 81.5, 81, 81, 80.5, 80, 79.5, 79, 79, 78.5, 78.5, 78, 78] },
};

const LABELS: Record<ChartRange, string[]> = {
  '1h': ['11:00', '11:20', '11:40', '12:00'],
  '6h': ['06:00', '08:00', '10:00', '12:00'],
  '24h': ['00:00', '08:00', '16:00', 'Ahora'],
  '7d': ['Lun', 'Mié', 'Vie', 'Dom'],
};

/** Genera series de ejemplo. Sustitúyelo por la respuesta de tu API. */
export function mockSeries(variable: ChartVariable, range: ChartRange): ChartSeries {
  const m = META[variable];
  return {
    variable,
    unit: m.unit,
    comfortMin: m.min,
    comfortMax: m.max,
    xLabels: LABELS[range],
    sensorName: m.sensor,
    points: m.base.map((v, i) => ({
      label: `${String(6 + Math.floor(i / 2)).padStart(2, '0')}:${i % 2 ? '30' : '00'}`,
      value: Number(v.toFixed(1)),
    })),
  };
}

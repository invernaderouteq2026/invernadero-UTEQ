// Suscriptor MQTT → Supabase. Arranca al importarse (index.js lo importa).
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import mqtt from 'mqtt';
import { clienteServicio, env } from './supabase.js';
import { crearBuffer } from './buffer.js';
import { crearProcesador, hora } from './ingesta.js';
import { actualizarEstadoMqtt, obtenerEstadoMqtt } from './mqtt_estado.js';

const RAIZ = fileURLToPath(new URL('..', import.meta.url));
const aviso = (t) => console.log(`[${hora()}] ${t}`);

export const estadoMqtt = obtenerEstadoMqtt;

const topicTelemetria = process.env.MQTT_TOPIC_TELEMETRIA || 'invernadero/albahaca/invernadero_albahaca_01/telemetria';
const topicEstado = process.env.MQTT_TOPIC_ESTADO || 'invernadero/albahaca/invernadero_albahaca_01/estado';

let cliente = null;
try {
  cliente = clienteServicio();
} catch (e) {
  aviso(`AVISO suscriptor deshabilitado: ${e.message}`);
}

if (cliente) {
  async function ingestar({ payload, topic, recibido_en }) {
    const { data, error } = await cliente
      .rpc('fn_ingestar_paquete', { p_payload: payload, p_topic: topic, p_recibido_en: recibido_en })
      .abortSignal(AbortSignal.timeout(10_000));
    if (error) throw new Error(error.message);
    return data;
  }

  const buffer = crearBuffer(resolve(RAIZ, env('BUFFER_PATH', './buffer/pendientes.jsonl')));
  const pendientesIniciales = await buffer.iniciar();
  actualizarEstadoMqtt({
    habilitado: true,
    topicTelemetria,
    topicEstado,
    pendientesBuffer: buffer.pendientes,
  });
  if (pendientesIniciales) aviso(`búfer con ${pendientesIniciales} pendientes de una sesión anterior`);

  const proc = crearProcesador({ ingestar, buffer });
  const reenviar = () => proc.reenviar()
    .then(() => actualizarEstadoMqtt({ pendientesBuffer: buffer.pendientes }))
    .catch((e) => aviso(`ERROR reenvío: ${e.message}`));

  const mq = mqtt.connect(env('MQTT_URL', 'mqtt://localhost:1883'), {
    clientId: `suscriptor_bd_${process.pid}_${Math.random().toString(16).slice(2, 8)}`,
    clean: true,
    reconnectPeriod: 2000,
    username: process.env.MQTT_USERNAME || undefined,
    password: process.env.MQTT_PASSWORD || undefined,
  });

  mq.on('connect', () => {
    actualizarEstadoMqtt({ conectado: true, ultimoError: null });
    aviso(`MQTT conectado, suscrito a ${topicTelemetria}`);
    mq.subscribe([topicTelemetria, topicEstado], { qos: 1 }, (e) => {
      if (e) {
        actualizarEstadoMqtt({ ultimoError: e.message });
        aviso(`ERROR suscripción: ${e.message}`);
      }
    });
    reenviar(); // "conexión de vuelta": intenta vaciar el búfer sin esperar al reloj
  });
  mq.on('close', () => actualizarEstadoMqtt({ conectado: false }));
  mq.on('offline', () => actualizarEstadoMqtt({ conectado: false }));
  mq.on('reconnect', () => aviso('MQTT reconectando...'));
  mq.on('error', (e) => {
    actualizarEstadoMqtt({ ultimoError: e.message });
    aviso(`ERROR MQTT: ${e.message}`);
  });
  mq.on('message', (topic, mensaje) => {
    if (topic === topicEstado) {
      actualizarEstadoMqtt({
        esp32Estado: mensaje.toString('utf8').trim() || 'DESCONOCIDO',
        ultimoMensajeEn: new Date().toISOString(),
      });
      return;
    }
    actualizarEstadoMqtt({ ultimoMensajeEn: new Date().toISOString() });
    proc.procesar(topic, mensaje)
      .then(() => actualizarEstadoMqtt({ pendientesBuffer: buffer.pendientes, ultimoError: null }))
      .catch((e) => {
        actualizarEstadoMqtt({ ultimoError: e.message, pendientesBuffer: buffer.pendientes });
        aviso(`ERROR procesando mensaje: ${e.message}`);
      });
  });

  const temporizador = setInterval(reenviar, 15_000);

  let cerrando = false;
  async function cerrar() {
    if (cerrando) return;
    cerrando = true;
    clearInterval(temporizador);
    aviso('Cerrando suscriptor...');
    await mq.endAsync();
    process.exit(0);
  }
  process.on('SIGINT', cerrar);
  process.on('SIGTERM', cerrar);
}

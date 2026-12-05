import assert from 'node:assert/strict';
import net from 'node:net';
import { after, before, describe, it } from 'node:test';
import { Aedes } from 'aedes';
import mqtt from 'mqtt';
import { cargarConfig } from '../src/config.js';
import { crearPuente } from '../src/puente.js';

async function obtenerPuertoCerrado() {
  const srv = net.createServer();
  await new Promise((res) => srv.listen(0, '127.0.0.1', res));
  const { port } = srv.address();
  await new Promise((res) => srv.close(res));
  return port;
}

async function esperarHasta(fn, { timeoutMs = 4000, intervaloMs = 25 } = {}) {
  const limite = Date.now() + timeoutMs;
  while (Date.now() < limite) {
    const val = await fn();
    if (val) return val;
    await new Promise((r) => setTimeout(r, intervaloMs));
  }
  throw new Error(`Timeout (${timeoutMs} ms) esperando condición en test`);
}

describe('puente MQTT sin ingesta de telemetría (stub pool + Aedes)', () => {
  let broker;
  let servidorMqtt;
  let mqttUrl;
  let puertoCerradoPg;

  before(async () => {
    broker = await Aedes.createBroker();
    servidorMqtt = net.createServer(broker.handle);
    await new Promise((res) => servidorMqtt.listen(0, '127.0.0.1', res));
    const { port } = servidorMqtt.address();
    mqttUrl = `mqtt://127.0.0.1:${port}`;
    puertoCerradoPg = await obtenerPuertoCerrado();
  });

  after(async () => {
    if (servidorMqtt) await new Promise((r) => servidorMqtt.close(r));
    if (broker) await new Promise((r) => broker.close(r));
  });

  it('no se suscribe a telemetría ni llama fn_ingestar_paquete cuando puenteIngestarTelemetria=false, tolera fallo de LISTEN y conserva pool externo', async () => {
    const cfg = cargarConfig({
      skipDotEnv: true,
      env: {
        DATABASE_URL: `postgresql://postgres:x@127.0.0.1:${puertoCerradoPg}/sin_pg`,
        MQTT_URL: mqttUrl,
        EVAL_INTERVAL_MS: '500',
        PUENTE_INGESTAR_TELEMETRIA: 'false',
      },
    });

    const queries = [];
    let poolEndLlamado = false;
    const comandoPendiente = {
      id: 42,
      accion: 'ENCENDER',
      duracion_s: 10,
      valor: null,
      actuador_codigo: 'bomba_riego',
      estado: 'NONE',
    };

    const stubPool = {
      async query(sql, params = []) {
        queries.push({ sql, params });
        if (sql.includes('FROM inv.comando_actuador')) {
          return {
            rows: comandoPendiente.estado === 'PENDIENTE' ? [comandoPendiente] : [],
          };
        }
        if (sql.includes("SET estado = 'ENVIADO'")) {
          if (comandoPendiente.id === params[0]) comandoPendiente.estado = 'ENVIADO';
          return { rowCount: 1, rows: [] };
        }
        if (sql.includes("SET estado = 'CONFIRMADO'")) {
          if (comandoPendiente.id === params[0]) comandoPendiente.estado = 'CONFIRMADO';
          return { rowCount: 1, rows: [] };
        }
        return { rowCount: 0, rows: [] };
      },
      async end() {
        poolEndLlamado = true;
      },
    };

    const suscripciones = new Set();
    const onSubscribe = (subs) => {
      for (const s of subs) suscripciones.add(s.topic);
    };
    broker.on('subscribe', onSubscribe);

    const logs = [];
    const puente = await crearPuente(cfg, {
      pool: stubPool,
      log: (msg) => logs.push(msg),
    });

    const cliente = mqtt.connect(mqttUrl);
    const comandosRecibidos = [];
    await new Promise((res, rej) => {
      cliente.once('connect', () => {
        cliente.subscribe(cfg.mqtt.topics.comandos, { qos: 1 }, (err) => {
          if (err) rej(err);
          else res();
        });
      });
      cliente.once('error', rej);
    });
    cliente.on('message', (topic, buf) => {
      if (topic === cfg.mqtt.topics.comandos) {
        comandosRecibidos.push(JSON.parse(buf.toString('utf8')));
      }
    });

    try {
      // 1. Toleró fallo de LISTEN y dejó advertencia
      assert.ok(logs.some((l) => l.includes('ADVERTENCIA LISTEN no disponible')));

      // 2. No se suscribió al topic de telemetría, sí a estado y confirmación
      assert.equal(suscripciones.has(cfg.mqtt.topics.telemetria), false);
      assert.equal(suscripciones.has(cfg.mqtt.topics.estado), true);
      assert.equal(suscripciones.has(cfg.mqtt.topics.confirmacion), true);

      // 3. Publicar telemetría no dispara fn_ingestar_paquete
      await new Promise((res, rej) => {
        cliente.publish(
          cfg.mqtt.topics.telemetria,
          JSON.stringify({ nodo: cfg.nodoCodigo, temp_aire: 24 }),
          { qos: 1 },
          (err) => (err ? rej(err) : res()),
        );
      });
      await new Promise((r) => setTimeout(r, 150));
      assert.equal(
        queries.some((q) => q.sql.includes('fn_ingestar_paquete')),
        false,
      );

      // 4. Despacho de comando PENDIENTE -> TOPIC_COMANDOS -> ENVIADO
      comandoPendiente.estado = 'PENDIENTE';
      await puente.despacharPendientes();
      const cmdPublicado = await esperarHasta(() => comandosRecibidos.find((c) => c.id === 42));
      assert.equal(cmdPublicado.accion, 'ENCENDER');
      assert.equal(cmdPublicado.actuador, 'bomba_riego');
      assert.equal(comandoPendiente.estado, 'ENVIADO');

      // 5. Procesar confirmación -> CONFIRMADO
      await new Promise((res, rej) => {
        cliente.publish(
          cfg.mqtt.topics.confirmacion,
          JSON.stringify({ id: 42, estado: 'CONFIRMADO' }),
          { qos: 1 },
          (err) => (err ? rej(err) : res()),
        );
      });
      await esperarHasta(() => comandoPendiente.estado === 'CONFIRMADO');
      assert.equal(comandoPendiente.estado, 'CONFIRMADO');
    } finally {
      broker.removeListener('subscribe', onSubscribe);
      await cliente.endAsync().catch(() => {});
      await puente.cerrar();
    }

    // 6. Pool externo NO debe cerrarse al cerrar el puente
    assert.equal(poolEndLlamado, false);
  });
});

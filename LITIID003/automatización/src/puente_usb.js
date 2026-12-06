// Puente bidireccional USB Serial (COMx) <-> Broker MQTT local.
// Permite recibir telemetría real del ESP32 físico y enviarle comandos/heartbeats por USB
// cuando la red Wi-Fi (p. ej. portal cautivo universitario) bloquea el puerto 8883 hacia internet.
import { spawn } from 'node:child_process';
import { existsSync } from 'node:fs';
import { createInterface } from 'node:readline';
import mqtt from 'mqtt';
import { hora } from './puente.js';

const PY_CANDIDATOS = [
  'C:\\Users\\Charl\\.gemini\\antigravity\\brain\\e3e8b8ea-4c99-4f91-bf07-81a2c9981867\\scratch\\pio-venv\\Scripts\\python.exe',
  'python',
];

function resolverPython() {
  for (const p of PY_CANDIDATOS) {
    if (p === 'python' || existsSync(p)) return p;
  }
  return 'python';
}

const PY_SCRIPT = `
import sys, serial, threading

port = sys.argv[1]
baud = int(sys.argv[2])

s = serial.Serial()
s.port = port
s.baudrate = baud
s.timeout = 0.5
s.dtr = False
s.rts = False
s.open()

stop = False

def writer():
    global stop
    for line in sys.stdin:
        if stop:
            break
        s.write(line.encode('utf-8'))
        s.flush()

t = threading.Thread(target=writer, daemon=True)
t.start()

print("SERIAL_OPEN_OK", flush=True)
try:
    while True:
        raw = s.readline()
        if raw:
            sys.stdout.write(raw.decode('utf-8', errors='replace'))
            sys.stdout.flush()
except KeyboardInterrupt:
    pass
finally:
    stop = True
    s.close()
`;

export async function crearPuenteUsb(config, { port = 'COM5', baud = 115200, log = console.log } = {}) {
  const aviso = (t) => log(`[${hora()}][usb-${port}] ${t}`);
  const mq = mqtt.connect(config.mqtt.url, {
    clientId: `usb_bridge_${process.pid}_${Math.random().toString(16).slice(2, 8)}`,
    clean: true,
    reconnectPeriod: 2000,
    username: config.mqtt.username,
    password: config.mqtt.password,
  });

  await new Promise((res, rej) => {
    mq.once('connect', () => {
      mq.subscribe(config.mqtt.topics.comandos, { qos: 1 }, (err) => (err ? rej(err) : res()));
    });
    mq.once('error', rej);
  });

  const py = spawn(resolverPython(), ['-u', '-c', PY_SCRIPT, port, String(baud)], {
    stdio: ['pipe', 'pipe', 'pipe'],
  });

  let cerrando = false;

  const rl = createInterface({ input: py.stdout });
  rl.on('line', (raw) => {
    const linea = raw.trim();
    if (!linea) return;

    if (linea === 'SERIAL_OPEN_OK') {
      aviso('puerto serie conectado; publicando estado ONLINE');
      mq.publish(config.mqtt.topics.estado, 'ONLINE', { qos: 1, retain: true });
      return;
    }

    if (linea.startsWith('[USB_TELEMETRIA]')) {
      const json = linea.slice('[USB_TELEMETRIA]'.length).trim();
      mq.publish(config.mqtt.topics.telemetria, json, { qos: 1 });
      return;
    }

    if (linea.startsWith('[USB_ACK]')) {
      const json = linea.slice('[USB_ACK]'.length).trim();
      mq.publish(config.mqtt.topics.confirmacion, json, { qos: 1 });
      return;
    }

    if (linea.startsWith('[USB_DIAG]')) {
      const json = linea.slice('[USB_DIAG]'.length).trim();
      aviso(`DIAGNÓSTICO: ${json}`);
      mq.publish(`${config.mqtt.topics.confirmacion}/diag`, json, { qos: 1, retain: true });
      return;
    }

    if (linea.startsWith('[CONTROL]') || linea.startsWith('[SEGURIDAD]') || linea.startsWith('[RIEGO]') || linea.startsWith('[WATCHDOG]')) {
      aviso(linea);
    }
  });

  py.stderr.on('data', (chunk) => {
    if (!cerrando) aviso(`WARN serial: ${chunk.toString('utf8').trim()}`);
  });

  mq.on('message', (topic, msg) => {
    if (topic === config.mqtt.topics.comandos && py.stdin.writable) {
      py.stdin.write(`[USB_CMD]${msg.toString('utf8').trim()}\n`);
    }
  });

  return {
    async cerrar() {
      if (cerrando) return;
      cerrando = true;
      mq.publish(config.mqtt.topics.estado, 'OFFLINE', { qos: 1, retain: true });
      rl.close();
      py.kill();
      await mq.endAsync().catch(() => {});
    },
  };
}

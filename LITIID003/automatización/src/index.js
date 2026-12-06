// Punto de entrada de producción (npm start): arranca únicamente el pool compartido de PostgreSQL,
// el puente MQTT-PostgreSQL, el motor de reglas agronómicas y el asesor IA periódico.
// Las herramientas locales (tablero_local.js, puente_usb.js, simulador_esp32.js) se ejecutan
// por separado mediante sus propios scripts opcionales en package.json.
import { ejecutarAsesorIa } from './asesor_ia.js';
import { cargarConfig } from './config.js';
import { crearPool } from './db.js';
import { crearMotor } from './motor.js';
import { crearPuente } from './puente.js';

const cfg = cargarConfig();
const pool = crearPool(cfg.databaseUrl, { ssl: cfg.dbSsl, max: cfg.dbPoolMax });
const puente = await crearPuente(cfg, { pool });
const motor = await crearMotor(cfg, { pool });
const timerIa = cfg.iaIntervalMs > 0
  ? setInterval(() => {
      void ejecutarAsesorIa(pool, cfg).catch((e) => console.error(`[ia-asesor] ERROR: ${e.message}`));
    }, cfg.iaIntervalMs)
  : null;

let cerrando = false;
async function apagar() {
  if (cerrando) return;
  cerrando = true;
  if (timerIa) clearInterval(timerIa);
  await motor.cerrar();
  await puente.cerrar();
  await pool.end().catch(() => {});
  process.exit(0);
}

process.on('SIGINT', () => void apagar());
process.on('SIGTERM', () => void apagar());
